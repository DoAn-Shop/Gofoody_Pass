<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bảo mật phiên và đồng bộ ủy quyền:
// - users.authz_version: phiên bản ủy quyền, chỉ tăng (khóa, mở khóa, đổi role, đặt lại/đổi mật khẩu, xóa). Claim `av` của custom token và
//   tài liệu Firestore authz/u_{id} phải trùng giá trị này thì Rules mới cho vào chat → token cũ (kể cả role/status quay lại như cũ) bị từ chối.
// - account_security_sync_tasks: outbox ghi CÙNG transaction với sự kiện bảo mật; worker đồng bộ authz lên Firestore rồi thu hồi refresh token.
//   Không có FK tới users: việc của tài khoản đã xóa cứng vẫn phải chạy (ghi active=false). Không lưu token/mật khẩu.
// - push_installations: thứ tự đăng ký/gỡ FCM theo bản cài app (seq tăng đơn điệu). users.fcm_token vẫn là đích gửi (một token/khách).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('authz_version')->default(1)->after('status');
        });

        Schema::create('account_security_sync_tasks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('authz_version');
            $table->boolean('revoke'); // có thu hồi refresh token Firebase hay không (mở khóa thì không)
            $table->string('status', 16)->default('pending'); // pending | done | superseded | failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->useCurrent();
            $table->string('last_error', 100)->nullable(); // chỉ tên lớp lỗi
            $table->timestamps();
            $table->unique(['user_id', 'authz_version']);
            $table->index(['status', 'next_attempt_at']);
        });

        Schema::create('push_installations', function (Blueprint $table) {
            $table->id();
            $table->char('installation_id', 36)->unique(); // UUID app sinh cho mỗi bản cài; chỉ là khóa thứ tự, không phải danh tính
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('fcm_token', 255)->nullable()->unique();
            $table->unsignedBigInteger('seq')->default(0);
            // sha256 của bí mật bản cài (app sinh cùng installation_id, không rời máy). Mọi lệnh đổi dòng phải
            // khớp bí mật → biết installation_id của máy khác không đủ để đổi seq/gắn token của máy đó.
            $table->char('secret_hash', 64);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_installations');
        Schema::dropIfExists('account_security_sync_tasks');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('authz_version');
        });
    }
};
