<?php

namespace App\Services\Account;

use App\Models\User;
use App\Services\Media\CloudinaryService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\File\File;
use Throwable;

// Hồ sơ, mật khẩu, ảnh đại diện của người đang đăng nhập.
class AccountService
{
    public const AVATAR_MAX_MB = 2;

    public function __construct(private CloudinaryService $cloudinary, private AccountSecuritySync $security) {}

    /** @param  array{name?: string, phone?: string, customer_type?: string, locale?: string, birth_date?: ?string, personal_address?: ?string}  $data */
    public function updateProfile(User $user, array $data): User
    {
        try {
            $user->update($data);
        } catch (UniqueConstraintViolationException) {
            // Hai request cùng lấy một SĐT lọt qua rule unique: UK của CSDL chặn, báo 422 như validation.
            throw ValidationException::withMessages(['phone' => __('validation.unique', ['attribute' => __('validation.attributes.phone')])]);
        }

        return $user;
    }

    // Upload ảnh mới (ngoài transaction) → lưu DB (khóa dòng user) → xóa ảnh cũ. Xóa ảnh cũ lỗi chỉ ghi log, avatar mới vẫn lưu.
    public function updateAvatar(User $user, File $file): string
    {
        try {
            $uploaded = $this->cloudinary->upload($file, 'avatars/'.$user->id, self::AVATAR_MAX_MB);
        } catch (ValidationException $e) {
            // CloudinaryService báo lỗi theo khóa 'image'; endpoint này dùng khóa 'avatar'.
            throw ValidationException::withMessages(['avatar' => Arr::flatten($e->errors())]);
        }

        try {
            $oldPublicId = DB::transaction(function () use ($user, $uploaded) {
                $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $old = $locked->avatar_public_id;
                $locked->update(['avatar_url' => $uploaded['url'], 'avatar_public_id' => $uploaded['public_id']]);

                return $old;
            });
        } catch (Throwable $e) {
            $this->cloudinary->discard($uploaded['public_id']);
            throw $e;
        }

        if ($oldPublicId) {
            $this->cloudinary->discard($oldPublicId);
        }

        return $uploaded['url'];
    }

    // Giữ token đang dùng, thu hồi token trên các thiết bị khác; không có token thật (TransientToken) thì thu hồi hết như reset.
    public function changePassword(User $user, string $password): void
    {
        DB::transaction(function () use ($user, $password) {
            $user->update(['password' => $password]);
            $current = $user->currentAccessToken();
            $tokens = $user->tokens();
            if ($current instanceof PersonalAccessToken) {
                $tokens->whereKeyNot($current->getKey());
            }
            $tokens->delete();
            // Như phiên Sanctum – phiên Firebase của các thiết bị khác mất quyền (authz mới + thu hồi refresh theo uid).
            // Thiết bị đang dùng cũng phải đăng nhập Firebase lại: app xin custom token mới bằng token Sanctum còn hiệu lực.
            $this->security->record($user, revoke: true);
        });
    }

    // Mỗi khách 1 token (thiết bị đăng ký sau thay thế). Cùng token đang gắn với khách khác (đổi tài khoản
    // trên cùng máy) thì gỡ khỏi khách đó để push không tới nhầm người.
    // App gửi installation_id (UUID sinh cho mỗi bản cài, giữ trên máy) + seq tăng đơn điệu theo bản cài → lệnh đến muộn
    // (seq <= lệnh đã áp dụng) bị bỏ qua, kể cả khi là tài khoản khác trên cùng máy (A→B rồi PUT cũ của A tới sau). Quyền vẫn lấy từ
    // user Sanctum; installation_id chỉ là khóa thứ tự. Trả false = bỏ qua; controller vẫn trả cùng một câu (không lộ trạng thái).
    public function updateFcmToken(User $user, string $token, ?string $installation = null, ?int $seq = null, ?string $secret = null): bool
    {
        return $this->applyFcm($user, $token, $installation, $seq, true, $secret);
    }

    // Gỡ chỉ token của chính thiết bị đó: so khớp, không xóa token của thiết bị đăng ký sau.
    public function revokeFcmToken(User $user, string $token, ?string $installation = null, ?int $seq = null, ?string $secret = null): bool
    {
        return $this->applyFcm($user, $token, $installation, $seq, false, $secret);
    }

    // Xác nhận có giới hạn cho chính người gọi – sau lệnh, token này còn gắn với TÀI KHOẢN NÀY không
    // (users.fcm_token hoặc dòng bản cài của chính họ). Không nói token thuộc ai khác hay bản cài nào khác giữ nó.
    public function fcmAttached(User $user, string $token): bool
    {
        return User::whereKey($user->id)->where('fcm_token', $token)->exists()
            || DB::table('push_installations')->where('user_id', $user->id)->where('fcm_token', $token)->exists();
    }

    private function applyFcm(User $user, string $token, ?string $installation, ?int $seq, bool $attach, ?string $secret = null): bool
    {
        if ($installation !== null && $secret === null) {
            return false; // mục D: không có bí mật bản cài thì không được đổi thứ tự/gắn token của bản cài đó
        }
        try {
            return DB::transaction(function () use ($user, $token, $installation, $seq, $attach, $secret) {
                $now = now();
                if ($installation !== null) {
                    $hash = hash('sha256', $secret);
                    DB::table('push_installations')->insertOrIgnore(['installation_id' => $installation, 'seq' => 0, 'secret_hash' => $hash, 'created_at' => $now, 'updated_at' => $now]);
                    $row = DB::table('push_installations')->where('installation_id', $installation)->lockForUpdate()->first();
                    // Biết installation_id không phải quyền: sai bí mật → không đổi seq, không đổi gắn kết (phản hồi vẫn trung tính).
                    if (! hash_equals((string) $row->secret_hash, $hash)) {
                        return false;
                    }
                    if ((int) $seq <= (int) $row->seq) {
                        return false; // lệnh cũ hơn lệnh đã áp dụng (hoặc gửi lặp sau khi đã áp dụng – mất phản hồi)
                    }
                    $owner = $row->user_id === null ? null : (int) $row->user_id;
                    if ($attach) {
                        // Token cũ của bản cài (xoay token / đổi tài khoản trên máy) thôi nhận push.
                        if ($owner !== null && $row->fcm_token !== null && ($owner !== $user->id || $row->fcm_token !== $token)) {
                            User::whereKey($owner)->where('fcm_token', $row->fcm_token)->update(['fcm_token' => null]);
                        }
                        // Một token chỉ thuộc một bản cài (cài lại app có thể giữ token cũ).
                        DB::table('push_installations')->where('fcm_token', $token)->where('id', '!=', $row->id)
                            ->update(['fcm_token' => null, 'user_id' => null, 'updated_at' => $now]);
                        DB::table('push_installations')->where('id', $row->id)->update(['user_id' => $user->id, 'fcm_token' => $token, 'seq' => $seq, 'updated_at' => $now]);
                    } else {
                        // Giữ fcm_token trên dòng (user_id = null) để PUT kiểu cũ đến muộn không giành lại được.
                        $unbind = $owner === $user->id && $row->fcm_token === $token ? ['user_id' => null] : [];
                        DB::table('push_installations')->where('id', $row->id)->update($unbind + ['seq' => $seq, 'updated_at' => $now]);
                    }
                } elseif ($attach) {
                    // App cũ (không có bản cài) không được giành token đang do một bản cài quản lý cho người khác / đã gỡ.
                    $held = DB::table('push_installations')->where('fcm_token', $token)->lockForUpdate()->first();
                    if ($held !== null && ($held->user_id === null || (int) $held->user_id !== $user->id)) {
                        return false;
                    }
                } else {
                    DB::table('push_installations')->where('user_id', $user->id)->where('fcm_token', $token)->update(['user_id' => null, 'updated_at' => $now]);
                }

                // users.fcm_token là đích gửi, mỗi khách một token; token đang gắn với khách khác thì gỡ khỏi khách đó.
                // Ghi bằng query (không qua model trong bộ nhớ có thể đã cũ).
                if ($attach) {
                    User::where('fcm_token', $token)->whereKeyNot($user->id)->update(['fcm_token' => null]);
                    User::whereKey($user->id)->update(['fcm_token' => $token]);
                } else {
                    User::whereKey($user->id)->where('fcm_token', $token)->update(['fcm_token' => null]);
                }

                return true;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return false; // hai bản cài cùng giành một token đồng thời: bản kia thắng, lệnh này coi như cũ
        }
    }
}
