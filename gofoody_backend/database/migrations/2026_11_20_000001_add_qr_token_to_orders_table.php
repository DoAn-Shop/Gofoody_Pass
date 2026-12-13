<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Mã ngẫu nhiên 128 bit (32 hex) cho QR đơn, không suy ra từ id/code.
// Nullable để đơn cũ vẫn hợp lệ; cấp cho đơn cũ bằng `php artisan orders:backfill-qr-tokens` (chạy riêng, có --dry-run).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->char('qr_token', 32)->nullable()->unique()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }
};
