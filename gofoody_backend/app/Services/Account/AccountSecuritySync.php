<?php

namespace App\Services\Account;

use App\Models\User;
use App\Services\Firebase\FirebaseAuthzPublisher;
use App\Services\Firebase\FirebaseTokenService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

// Outbox sự kiện bảo mật của tài khoản (khóa, mở khóa, đổi role, đặt lại/đổi mật khẩu, xóa) → tăng users.authz_version
// và ghi việc vào account_security_sync_tasks TRONG CÙNG transaction (rollback = không có gì; commit = chắc chắn có việc, kể cả tiến trình
// chết ngay sau commit). Sau commit chạy ngay một lần; lỗi thì `accounts:security-sync` (mỗi phút) thử lại với backoff.
// Laravel chặn ngay khi commit (Sanctum + account.active), không phụ thuộc Firebase. Phía Firestore chỉ coi là đã chặn khi việc ở `done`;
// `pending`/`failed` = CHƯA xác nhận (token cũ còn vào chat được tới khi đồng bộ xong hoặc ID token hết hạn ≤ ~1 giờ).
class AccountSecuritySync
{
    public const MAX_ATTEMPTS = 10;

    private const TABLE = 'account_security_sync_tasks';

    public function __construct(private readonly FirebaseAuthzPublisher $authz, private readonly FirebaseTokenService $firebase) {}

    // $revoke: thu hồi refresh token Firebase (khóa, đổi role, đặt lại/đổi mật khẩu); mở khóa/xóa chỉ cần cập nhật authz.
    public function record(User $user, bool $revoke): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('AccountSecuritySync::record phải chạy trong transaction của sự kiện');
        }
        DB::table('users')->where('id', $user->id)->increment('authz_version');
        $version = (int) DB::table('users')->where('id', $user->id)->value('authz_version');
        $user->forceFill(['authz_version' => $version])->syncOriginalAttribute('authz_version');

        $now = now();
        $id = DB::table(self::TABLE)->insertGetId([
            'user_id' => $user->id, 'authz_version' => $version, 'revoke' => $revoke, 'status' => 'pending',
            'attempts' => 0, 'next_attempt_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::afterCommit(fn () => $this->run([$id]));
    }

    /**
     * @param  list<int>|null  $ids  null = mọi việc đến hạn (lệnh định kỳ)
     * @return array{done: int, pending: int, failed: int}
     */
    public function run(?array $ids = null): array
    {
        $result = ['done' => 0, 'pending' => 0, 'failed' => 0];
        $tasks = DB::table(self::TABLE)->where('status', 'pending')->where('next_attempt_at', '<=', now())
            ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))
            ->orderBy('id')->limit(200)->get();

        foreach ($tasks as $task) {
            if ($this->claim($task)) {
                $result[$this->process($task)]++;
            }
        }

        return $result;
    }

    // Nhận việc bằng một UPDATE có điều kiện, không giữ khóa dòng khi gọi Google: hai worker không cùng chạy một lượt;
    // next_attempt_at được đẩy trước nên tiến trình chết giữa chừng thì việc tự đến hạn lại (backoff 1, 2, 4… tối đa 60 phút).
    private function claim(object $task): bool
    {
        $attempt = (int) $task->attempts + 1;

        return DB::table(self::TABLE)->where('id', $task->id)->where('status', 'pending')->where('attempts', $task->attempts)
            ->update(['attempts' => $attempt, 'next_attempt_at' => now()->addSeconds(min(3600, 60 * 2 ** ($attempt - 1))), 'updated_at' => now()]) === 1;
    }

    private function process(object $task): string
    {
        $status = 'done';
        try {
            // Ghi trạng thái HIỆN TẠI của CSDL, đơn điệu theo phiên bản: việc cũ đến muộn không lùi quyền / không hồi sinh tài khoản đã xóa.
            $this->authz->publish((int) $task->user_id);

            if ($task->revoke) {
                $user = User::find($task->user_id);
                if ($user !== null && $user->authz_version !== (int) $task->authz_version) {
                    // Đã có sự kiện mới hơn (vd. mở khóa rồi đăng nhập lại): không thu hồi phiên mới; claim `av` cũ đã bị authz chặn.
                    // Kiểm rồi mới gọi Google không nguyên tử: sự kiện mới chen vào ngay sau lần kiểm chỉ làm phiên mới phải xin token lại.
                    $status = 'superseded';
                } elseif ($user !== null && ! $this->firebase->revokeFor($user)) {
                    throw new RuntimeException('firebase revoke refresh token thất bại');
                }
                // $user === null: tài khoản đã xóa cứng – AccountCleanupService xóa user Firebase.
            }
        } catch (Throwable $e) {
            $failed = (int) $task->attempts + 1 >= self::MAX_ATTEMPTS;
            DB::table(self::TABLE)->where('id', $task->id)->update(['status' => $failed ? 'failed' : 'pending', 'last_error' => class_basename($e), 'updated_at' => now()]);
            Log::channel('integrations')->error('đồng bộ bảo mật Firebase lỗi', [
                'task_id' => $task->id, 'user_id' => $task->user_id, 'attempt' => (int) $task->attempts + 1, 'error' => $e::class,
            ]);

            return $failed ? 'failed' : 'pending';
        }

        DB::table(self::TABLE)->where('id', $task->id)->update(['status' => $status, 'last_error' => null, 'updated_at' => now()]);

        return 'done';
    }
}
