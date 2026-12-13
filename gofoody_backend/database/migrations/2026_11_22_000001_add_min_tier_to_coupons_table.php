<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Hạng VIP tối thiểu để dùng mã. NULL = mọi hạng (mã cũ giữ nguyên hành vi); giá trị theo App\Enums\VipTier.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('min_tier', 20)->nullable()->after('is_public');
        });
    }

    public function down(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->dropColumn('min_tier');
        });
    }
};
