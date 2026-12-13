<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Hồ sơ cá nhân: ngày sinh đầy đủ dùng chung 4 vai trò; địa chỉ cá nhân tách hẳn bảng addresses (địa chỉ giao hàng).
// Chỉ thêm cột nullable, không backfill: tài khoản cũ để NULL = chưa khai báo.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->date('birth_date')->nullable()->after('avatar_public_id');
            $table->string('personal_address', 255)->nullable()->after('birth_date');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['birth_date', 'personal_address']);
        });
    }
};
