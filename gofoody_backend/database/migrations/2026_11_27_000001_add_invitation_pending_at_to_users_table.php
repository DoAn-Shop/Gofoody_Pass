<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Trạng thái lời mời riêng. NOT NULL = tài khoản Staff/Shipper đang chờ nhận lời mời (thời điểm gửi gần nhất):
// không đăng nhập, không quên mật khẩu (web/OTP) được cho tới khi đặt mật khẩu qua liên kết mời. NULL = tài khoản thường, hành vi giữ nguyên.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('invitation_pending_at')->nullable()->after('last_login_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('invitation_pending_at');
        });
    }
};
