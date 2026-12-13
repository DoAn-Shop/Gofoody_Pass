<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\BusinessException;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// Đăng ký, đăng nhập app và web quản trị. Token Sanctum hết hạn 30 ngày (config/sanctum.php).
class AuthService
{
    // Hash bcrypt (cost 12 = BCRYPT_ROUNDS mặc định) của một chuỗi vô nghĩa; chỉ để tốn thời gian như khi sai mật khẩu.
    private const DUMMY_HASH = '$2y$12$v7/i.9aWknAVSjDtroI9WuouYSYjdZcx3rhkShslUlEBFOrcI/K06';

    public function __construct(private readonly GoogleIdTokenVerifier $google) {}

    /**
     * @param  array{name: string, email: string, phone: string, password: string, customer_type: string}  $data
     * @return array{token: string, user: User}
     */
    public function register(array $data, string $deviceName): array
    {
        try {
            return DB::transaction(function () use ($data, $deviceName) {
                $user = new User($data + ['locale' => app()->getLocale()]);
                $user->role = UserRole::Customer;
                $user->status = UserStatus::Active;
                $user->last_login_at = now();
                $user->save();

                return $this->issueToken($user, $deviceName);
            });
        } catch (UniqueConstraintViolationException) {
            // Hai request đăng ký trùng cùng lọt qua rule unique: UK của CSDL chặn, báo 422 như validation.
            $field = User::withTrashed()->where('email', $data['email'])->exists() ? 'email' : 'phone';
            throw ValidationException::withMessages([$field => __('validation.unique', ['attribute' => __('validation.attributes.'.$field)])]);
        }
    }

    /** @return array{token: string, user: User} */
    public function login(string $login, string $password, string $deviceName): array
    {
        $user = $this->verifyCredentials($login, $password, [UserRole::Customer, UserRole::Shipper]);
        $user->update(['last_login_at' => now()]);

        return $this->issueToken($user, $deviceName);
    }

    /**
     * Tìm theo google_id trước, rồi mới theo email. Email trùng tài khoản chưa liên kết → chỉ liên kết khi
     * đúng mật khẩu GoFoody (chống tài khoản bị đăng ký trước bằng email người khác). Chỉ Customer.
     *
     * @return array{token: string, user: User}
     */
    public function loginWithGoogle(string $idToken, ?string $password, string $deviceName): array
    {
        $google = $this->google->verify($idToken);

        try {
            return $this->googleSignIn($google, $password, $deviceName);
        } catch (UniqueConstraintViolationException) {
            // Hai request cùng tạo/liên kết một Google hoặc một email: chạy lại sẽ thấy bản ghi của request thắng.
            return $this->googleSignIn($google, $password, $deviceName);
        }
    }

    /** @param array{sub: string, email: string, name: ?string} $google */
    private function googleSignIn(array $google, ?string $password, string $deviceName): array
    {
        return DB::transaction(function () use ($google, $password, $deviceName) {
            $user = User::withTrashed()->where('google_id', $google['sub'])->lockForUpdate()->first();

            if ($user) {
                $this->ensureGoogleCustomer($user);
                if ($user->status === UserStatus::Locked) {
                    throw new BusinessException('ACCOUNT_LOCKED', 403);
                }
            } elseif ($user = User::withTrashed()->where('email', $google['email'])->lockForUpdate()->first()) {
                $this->linkGoogle($user, $google['sub'], $password);
            } else {
                $user = new User([
                    'name' => mb_substr($google['name'] ?? strstr($google['email'], '@', true), 0, 100),
                    'email' => $google['email'],
                    // Mật khẩu ngẫu nhiên không ai biết; muốn có mật khẩu thì dùng "Quên mật khẩu" (OTP qua email).
                    'password' => bin2hex(random_bytes(32)),
                    'locale' => app()->getLocale(),
                ]);
                $user->google_id = $google['sub'];
                $user->role = UserRole::Customer;
                $user->status = UserStatus::Active;
            }

            $user->last_login_at = now();
            $user->save();

            return $this->issueToken($user, $deviceName);
        }, 3);
    }

    private function linkGoogle(User $user, string $sub, ?string $password): void
    {
        $this->ensureGoogleCustomer($user);
        // Email đã gắn một Google khác (sub khác): không ghi đè, không tự đổi email.
        if ($user->google_id !== null) {
            throw new BusinessException('GOOGLE_ACCOUNT_CONFLICT', 409);
        }
        if ($password === null || $password === '') {
            throw new BusinessException('GOOGLE_LINK_REQUIRED', 409);
        }
        // Mật khẩu trước, khóa sau – cùng thứ tự với đăng nhập thường.
        if (! Hash::check($password, $user->password)) {
            throw new BusinessException('INVALID_CREDENTIALS', 401);
        }
        if ($user->status === UserStatus::Locked) {
            throw new BusinessException('ACCOUNT_LOCKED', 403);
        }

        $user->google_id = $sub;
    }

    private function ensureGoogleCustomer(User $user): void
    {
        if ($user->trashed() || $user->role !== UserRole::Customer) {
            throw new BusinessException('GOOGLE_NOT_ALLOWED', 403);
        }
    }

    // Web quản trị đăng nhập bằng session; controller gọi Auth::login + regenerate.
    public function loginAdmin(string $login, string $password): User
    {
        $user = $this->verifyCredentials($login, $password, [UserRole::Staff, UserRole::Admin]);
        $user->update(['last_login_at' => now()]);

        return $user;
    }

    /**
     * Kiểm mật khẩu trước khóa. Sai kênh (staff/admin trên app, customer/shipper trên web) trả y như sai
     * mật khẩu và được kiểm TRƯỚC khóa, để câu trả lời không xác nhận mật khẩu đúng, vai trò hay trạng thái khóa.
     *
     * @param  list<UserRole>  $roles  vai trò được đăng nhập ở kênh này
     */
    private function verifyCredentials(string $login, string $password, array $roles): User
    {
        $user = User::where(str_contains($login, '@') ? 'email' : 'phone', $login)->first();

        // Không có user vẫn chạy bcrypt với hash giả để thời gian phản hồi không lộ email/SĐT nào tồn tại.
        if (! $user) {
            Hash::check($password, self::DUMMY_HASH);
            throw new BusinessException('INVALID_CREDENTIALS', 401);
        }
        // Tài khoản chờ lời mời chưa kích hoạt thì không đăng nhập web/app được (lớp chặn thứ hai sau mật khẩu ngẫu nhiên).
        if (! Hash::check($password, $user->password) || $user->invitation_pending_at !== null
            || ! in_array($user->role, $roles, true)) {
            throw new BusinessException('INVALID_CREDENTIALS', 401);
        }
        if ($user->status === UserStatus::Locked) {
            throw new BusinessException('ACCOUNT_LOCKED', 403);
        }

        return $user;
    }

    private function issueToken(User $user, string $deviceName): array
    {
        return ['token' => $user->createToken($deviceName)->plainTextToken, 'user' => $user];
    }
}
