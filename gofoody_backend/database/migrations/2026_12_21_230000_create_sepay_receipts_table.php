<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sepay_receipts', function (Blueprint $table) {
            $table->string('event_id', 24)->primary();
            $table->string('reference', 32)->nullable()->index();
            $table->unsignedBigInteger('amount');
            $table->string('outcome', 32)->index();
            $table->char('fingerprint', 64);
            $table->boolean('conflict')->default(false);
            $table->foreignId('payment_id')->nullable()->constrained('payments');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sepay_receipts');
    }
};
