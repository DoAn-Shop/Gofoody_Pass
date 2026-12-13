<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->string('method', 20);
            $table->decimal('amount', 12, 0);
            $table->string('status', 20);
            $table->string('transaction_ref', 50)->unique();
            $table->string('gateway_transaction_no', 50)->nullable();
            $table->string('bank_code', 20)->nullable();
            $table->string('response_code', 10)->nullable();
            $table->json('raw_response')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->string('refund_note', 500)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
