<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Kreait\Firebase\Exception\Auth\ApiConnectionFailed;
use Kreait\Firebase\Exception\Auth\AuthError;
use Kreait\Laravel\Firebase\Facades\Firebase;
use Throwable;

class FirebaseCheck extends Command
{
    protected $signature = 'firebase:check';

    protected $description = 'Kiểm tra Firebase: [1] ký custom token, [2] gọi Google Auth API (không in khóa, token, dữ liệu user)';

    public function handle(): int
    {
        // [1] Ký token tại máy: chứng minh đọc được service account và private key hợp lệ.
        try {
            $token = Firebase::auth()->createCustomToken('gofoody-firebase-check');
        } catch (Throwable $e) {
            $this->error('[1] Không tạo được custom token: '.$e::class.' – '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('[1] OK – tạo được custom token ('.strlen($token->toString()).' ký tự).');

        // [2] Gọi mạng: chứng minh key còn hiệu lực, có quyền và project đã bật Authentication.
        try {
            foreach (Firebase::auth()->listUsers(1, 1) as $user) {
                break; // Chỉ cần gọi được API, không đọc dữ liệu user.
            }
        } catch (ApiConnectionFailed $e) {
            // Lỗi SSL (thiếu curl.cainfo) cũng rơi vào đây nên phải in nguyên nhân.
            $this->error('[2] Không kết nối được Google: '.$e->getMessage());
            $this->line('    Kiểm tra Internet/proxy/tường lửa; nếu là "SSL certificate" thì cấu hình curl.cainfo trong php.ini (README.md mục "Chứng chỉ SSL cho PHP").');

            return self::FAILURE;
        } catch (AuthError $e) {
            $this->error('[2] '.$this->explain($e->getMessage()));

            return self::FAILURE;
        } catch (Throwable $e) {
            $this->error('[2] Lỗi khác: '.$e::class.' – '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('[2] OK – gọi được Google, project trong service account đã bật Authentication.');

        return self::SUCCESS;
    }

    private function explain(string $reason): string
    {
        $upper = strtoupper($reason);

        return match (true) {
            str_contains($upper, 'CONFIGURATION_NOT_FOUND') => 'Project chưa bật Firebase Authentication (Console → Authentication → Get started). Không cần bật provider nào (D27).',
            str_contains($upper, 'INVALID_GRANT'),
            str_contains($upper, 'INVALID_CLIENT'),
            str_contains($upper, 'UNAUTHORIZED_CLIENT') => 'Service account bị thu hồi/xóa key hoặc đồng hồ máy lệch giờ. Tạo key mới trên Console rồi chép lại.',
            str_contains($upper, 'PERMISSION_DENIED'),
            str_contains($upper, 'INSUFFICIENT_PERMISSION') => 'Service account không đủ quyền trên project này (sai project hoặc thiếu vai trò Firebase Admin).',
            default => 'Google trả lỗi: '.$reason,
        };
    }
}
