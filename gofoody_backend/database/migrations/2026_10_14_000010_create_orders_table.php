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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 30)->index();
            $table->string('payment_method', 20);
            $table->string('payment_status', 20)->index();
            $table->decimal('subtotal', 12, 0);
            $table->decimal('shipping_fee', 12, 0);
            $table->decimal('discount_amount', 12, 0)->default(0);
            $table->decimal('total', 12, 0);
            $table->foreignId('coupon_id')->nullable()->constrained();
            $table->string('coupon_code', 30)->nullable();
            $table->decimal('distance_km', 5, 1);
            $table->string('receiver_name', 100);
            $table->string('receiver_phone', 15);
            $table->string('shipping_address', 500);
            $table->decimal('shipping_lat', 10, 7);
            $table->decimal('shipping_lng', 10, 7);
            $table->string('address_note')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('idempotency_key', 64);
            $table->dateTime('reserved_until')->nullable()->index();
            $table->dateTime('confirmed_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
