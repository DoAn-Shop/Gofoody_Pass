<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Xóa vật lý users nhưng giữ lịch sử nghiệp vụ.
// (1) Các cột tham chiếu users ở bảng lịch sử thành NULLABLE; FK vẫn RESTRICT (không SET NULL/CASCADE):
//     AdminUserService::delete tự gán NULL theo ma trận, FK là lưới an toàn nếu sau này thêm bảng mà quên xử lý.
// (2) account_cleanup_tasks: hàng đợi dọn dữ liệu ngoài MariaDB (Cloudinary, Firebase Auth, Firestore) ghi cùng transaction xóa,
//     chạy sau commit, có trạng thái + số lần thử để thử lại. Không lưu PII: chỉ id cũ, loại việc, khóa tài nguyên (uid/public_id/folder).
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const COLUMNS = [
        'orders' => ['user_id'],
        'coupon_usages' => ['user_id'],
        'delivery_assignments' => ['shipper_id', 'assigned_by'],
        'reviews' => ['user_id'],
        'review_reports' => ['reporter_id'],
        'posts' => ['user_id'],
        'post_comments' => ['user_id'],
        'post_reports' => ['reporter_id'],
        'support_requests' => ['user_id'],
        'batches' => ['imported_by'],
        'minigame_attempts' => ['user_id'],
        'minigame_audit_logs' => ['actor_id'],
        'admin_activity_logs' => ['actor_id'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) {
                    $t->unsignedBigInteger($column)->nullable()->change();
                }
            });
        }

        Schema::create('account_cleanup_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('deleted_user_id'); // id tài khoản đã xóa, không FK (users không còn dòng này)
            $table->string('task', 40);                    // cloudinary_image | cloudinary_folder | firebase_auth_user | firestore_support_room
            $table->string('target', 255);                 // public_id / thư mục / uid – không phải PII
            $table->string('status', 20)->default('pending')->index(); // pending | done | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 255)->nullable(); // chỉ tên lớp lỗi, không nội dung
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });
    }

    // Rollback chỉ dành cho CSDL thử nghiệm: down() thất bại nếu đã có dòng NULL (đúng ý: không ép dữ liệu lịch sử về tài khoản giả).
    public function down(): void
    {
        Schema::dropIfExists('account_cleanup_tasks');
        foreach (self::COLUMNS as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                foreach ($columns as $column) {
                    $t->unsignedBigInteger($column)->nullable(false)->change();
                }
            });
        }
    }
};
