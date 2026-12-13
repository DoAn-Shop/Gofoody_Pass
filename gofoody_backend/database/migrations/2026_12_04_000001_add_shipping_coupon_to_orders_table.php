<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Mỗi đơn tối đa 1 voucher giảm món (coupon_id) + 1 voucher giảm phí giao (shipping_coupon_id).
// discount_amount vẫn là TỔNG giảm; shipping_discount_amount là phần giảm phí giao. Không backfill: đơn cũ dùng mã ship
// vẫn nằm ở coupon_id (đọc qua loại mã). coupon_usages: UNIQUE(order_id) → UNIQUE(order_id, coupon_id).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('shipping_coupon_id')->nullable()->after('coupon_code')->constrained('coupons');
            $table->string('shipping_coupon_code', 30)->nullable()->after('shipping_coupon_id');
            $table->decimal('shipping_discount_amount', 12, 0)->default(0)->after('discount_amount');
        });

        // Thêm UNIQUE mới trước (order_id đứng đầu nên vẫn phục vụ FK order_id), rồi mới bỏ UNIQUE cũ: FK không mất index.
        Schema::table('coupon_usages', function (Blueprint $table) {
            $table->unique(['order_id', 'coupon_id']);
        });
        Schema::table('coupon_usages', function (Blueprint $table) {
            $table->dropUnique('coupon_usages_order_id_unique');
        });
    }

    public function down(): void
    {
        // Lược đồ cũ không chứa được đơn có ô voucher giao hàng / nhiều lượt dùng mã: dừng rõ ràng thay vì mất dữ liệu.
        // Kiểm cả snapshot (mã, số tiền) chứ không chỉ FK: đơn đã hủy/hoàn lượt vẫn giữ lịch sử ở các cột này. Chạy trước mọi DDL.
        $dual = DB::table('orders')->whereNotNull('shipping_coupon_id')->orWhereNotNull('shipping_coupon_code')
            ->orWhere('shipping_discount_amount', '>', 0)->count();
        $multi = DB::table('coupon_usages')->select('order_id')->groupBy('order_id')->havingRaw('COUNT(*) > 1')->get()->count();
        if ($dual > 0 || $multi > 0) {
            throw new RuntimeException("D205 down bị từ chối: {$dual} đơn có voucher giao hàng, {$multi} đơn có nhiều lượt dùng mã.");
        }

        Schema::table('coupon_usages', function (Blueprint $table) {
            $table->unique('order_id');
        });
        Schema::table('coupon_usages', function (Blueprint $table) {
            $table->dropUnique('coupon_usages_order_id_coupon_id_unique');
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('shipping_coupon_id');
            $table->dropColumn(['shipping_coupon_code', 'shipping_discount_amount']);
        });
    }
};
