<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cộng đồng công thức: chỉ thêm bảng mới, không đụng bảng nghiệp vụ cũ.
// Xóa bài là xóa thật: ảnh/nguyên liệu/thích/bình luận/báo cáo xóa theo (cascade); ảnh Cloudinary do PostService dọn sau commit.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained(); // users xóa mềm nên không cascade
            $table->string('title', 150);
            $table->text('description');
            $table->unsignedSmallInteger('cook_minutes');
            $table->unsignedTinyInteger('servings');
            $table->json('steps'); // mảng chuỗi, 1–20 bước, thứ tự theo chỉ số
            $table->string('status', 20); // PostStatus: pending|published|rejected|hidden
            $table->string('reject_reason', 500)->nullable();
            $table->foreignId('moderated_by')->nullable()->constrained('users');
            $table->dateTime('moderated_at')->nullable();
            $table->dateTime('published_at')->nullable(); // lần duyệt gần nhất, dùng sắp xếp bảng tin
            $table->timestamps();

            $table->index(['status', 'published_at']);
            $table->index(['user_id', 'id']);
        });

        Schema::create('post_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('url');
            $table->string('public_id')->unique(); // mỗi ảnh thuộc đúng một bài, không dùng chung
            $table->unsignedTinyInteger('sort_order');
            $table->timestamps();

            $table->index(['post_id', 'sort_order']);
        });

        Schema::create('post_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('amount', 50);
            $table->foreignId('product_id')->nullable()->constrained(); // products xóa mềm; liên kết tùy chọn
            $table->unsignedTinyInteger('sort_order');
            $table->timestamps();

            $table->index(['post_id', 'sort_order']);
        });

        Schema::create('post_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->timestamp('created_at')->nullable();

            $table->unique(['post_id', 'user_id']); // chống thích trùng
        });

        Schema::create('post_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('content', 500);
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->index(['post_id', 'is_hidden', 'id']);
            $table->unique(['id', 'post_id']); // đích của FK ghép từ post_reports
        });

        Schema::create('post_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('comment_id')->nullable(); // NULL = báo cáo bài; có giá trị = bình luận thuộc chính bài đó
            $table->unsignedBigInteger('comment_key')->default(0); // = comment_id ?? 0 (PostInteractionService gán) để UNIQUE chặn trùng cả khi comment_id NULL
            $table->foreignId('reporter_id')->constrained('users');
            $table->string('reason', 50);
            $table->string('detail', 500)->nullable();
            $table->string('status', 20); // PostReportStatus
            $table->foreignId('handled_by')->nullable()->constrained('users');
            $table->dateTime('handled_at')->nullable();
            $table->timestamps();

            $table->unique(['post_id', 'comment_key', 'reporter_id']);
            $table->index(['status', 'id']);
            // FK ghép: bình luận bị báo cáo phải thuộc đúng post_id của báo cáo.
            $table->foreign(['comment_id', 'post_id'])->references(['id', 'post_id'])->on('post_comments')->cascadeOnDelete();
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('post_reports');
        Schema::dropIfExists('post_comments');
        Schema::dropIfExists('post_likes');
        Schema::dropIfExists('post_ingredients');
        Schema::dropIfExists('post_images');
        Schema::dropIfExists('posts');
    }
};
