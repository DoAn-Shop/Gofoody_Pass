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
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->string('batch_code', 50);
            $table->date('mfg_date')->nullable();
            $table->date('exp_date');
            $table->unsignedInteger('quantity_imported');
            $table->unsignedInteger('quantity_available');
            $table->unsignedInteger('quantity_reserved')->default(0);
            $table->unsignedInteger('quantity_sold')->default(0);
            $table->integer('quantity_adjusted')->default(0);
            $table->decimal('import_price', 12, 0)->nullable();
            $table->date('imported_at');
            $table->string('status', 20);
            $table->string('note')->nullable();
            $table->foreignId('imported_by')->constrained('users');
            $table->timestamps();

            $table->unique(['product_id', 'batch_code']);
            $table->index(['product_id', 'status', 'exp_date']); // truy vấn FEFO
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
