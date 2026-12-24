<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Đối soát giao dịch SePay: chỉ thêm cột nullable, không sửa dữ liệu đã nhận.
     * Người xử lý và từng lần ghi chú nằm trong admin_activity_logs, không lặp lại ở đây.
     */
    public function up(): void
    {
        Schema::table('sepay_receipts', function (Blueprint $table) {
            $table->string('bank_reference', 64)->nullable()->index();
            $table->timestamp('transacted_at')->nullable();
            // Đơn do nhân viên tra ra khi giao dịch không khớp tự động; chỉ để tra cứu, không đổi trạng thái đơn.
            $table->foreignId('order_id')->nullable()->constrained('orders');
            $table->string('resolution', 20)->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->timestamp('resolved_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('sepay_receipts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn(['bank_reference', 'transacted_at', 'resolution', 'refund_reference', 'resolved_at']);
        });
    }
};
