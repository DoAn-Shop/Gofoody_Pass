<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// MariaDB 10.4 (explicit_defaults_for_timestamp=0) tự gắn ON UPDATE CURRENT_TIMESTAMP cho cột TIMESTAMP NOT NULL
// đầu tiên của bảng: mỗi lần lưu attempts++ hạn mã bị đặt về "bây giờ". Default tường minh thì không còn ON UPDATE.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('password_reset_codes', function (Blueprint $table) {
            $table->timestamp('expires_at')->useCurrent()->change();
        });
    }

    public function down(): void
    {
        Schema::table('password_reset_codes', function (Blueprint $table) {
            $table->timestamp('expires_at')->change();
        });
    }
};
