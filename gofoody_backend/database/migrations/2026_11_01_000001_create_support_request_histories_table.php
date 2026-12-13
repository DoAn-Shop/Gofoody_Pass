<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lịch sử yêu cầu hỗ trợ + sổ xác nhận hoàn tiền thủ công.
     * payment_id UNIQUE: mỗi lần thanh toán chỉ được xác nhận hoàn đúng một lần, kể cả khi hai nhân viên bấm cùng lúc.
     */
    public function up(): void
    {
        Schema::create('support_request_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_request_id')->constrained();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->foreignId('changed_by')->nullable()->constrained('users');
            $table->text('note')->nullable();
            $table->foreignId('payment_id')->nullable()->unique()->constrained();
            $table->decimal('refund_amount', 12, 0)->nullable();
            $table->string('refund_method', 30)->nullable();
            $table->string('refund_reference', 100)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_request_histories');
    }
};
