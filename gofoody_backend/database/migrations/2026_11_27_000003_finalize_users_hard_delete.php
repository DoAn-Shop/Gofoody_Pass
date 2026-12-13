<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Migration riêng vì 000002 có thể đã chạy và down() của nó không lùi được khi đã có dòng NULL.
// (1) Tọa độ giao hàng của khách đã xóa không còn mục đích nghiệp vụ → AdminUserService gán NULL (distance_km giữ cho thống kê).
// (2) auto_attempts: số lần thử TỰ ĐỘNG (lịch mỗi giờ, tối đa AccountCleanupTask::MAX_AUTO_ATTEMPTS); Admin thử tay không tính vào đây.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $t) {
            $t->decimal('shipping_lat', 10, 7)->nullable()->change();
            $t->decimal('shipping_lng', 10, 7)->nullable()->change();
        });
        Schema::table('account_cleanup_tasks', function (Blueprint $t) {
            $t->unsignedSmallInteger('auto_attempts')->default(0)->after('attempts');
        });
    }

    // Rollback chỉ dành cho CSDL thử nghiệm: thất bại nếu đã có đơn mang tọa độ NULL (không bịa lại tọa độ).
    public function down(): void
    {
        Schema::table('account_cleanup_tasks', function (Blueprint $t) {
            $t->dropColumn('auto_attempts');
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->decimal('shipping_lat', 10, 7)->nullable(false)->change();
            $t->decimal('shipping_lng', 10, 7)->nullable(false)->change();
        });
    }
};
