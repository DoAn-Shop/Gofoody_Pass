<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Trung tâm Minigame. Hai trò đầu tiên được tạo sẵn ở trạng thái TẮT; không tạo ngân sách,
// phần thưởng hay câu hỏi (MinigameSeeder riêng, chỉ chạy khi được phê duyệt).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('minigame_games', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 30)->unique();
            $table->string('name', 100);
            $table->boolean('is_enabled')->default(false);
            $table->unsignedTinyInteger('win_threshold')->nullable(); // quiz: số câu đúng tối thiểu để trúng
            $table->timestamps();
        });

        Schema::create('minigame_prizes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained('minigame_games')->restrictOnDelete();
            $table->string('name', 100);
            $table->string('coupon_type', 20)->nullable(); // NULL = ô "không trúng"
            $table->unsignedInteger('value')->default(0);
            $table->unsignedInteger('max_discount_amount')->nullable();
            $table->unsignedInteger('min_order_amount')->default(0);
            $table->unsignedSmallInteger('valid_days')->default(7);
            $table->unsignedInteger('weight')->default(0);
            $table->unsignedInteger('stock')->nullable(); // NULL = không giới hạn
            $table->unsignedInteger('awarded_count')->default(0);
            $table->unsignedInteger('reserved_count')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('minigame_quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->string('question', 255);
            $table->json('options'); // đúng 4 phương án
            $table->unsignedTinyInteger('correct_index'); // 0..3
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('minigame_budgets', function (Blueprint $table) {
            $table->id();
            $table->string('scope', 30); // 'global' hoặc slug trò chơi
            $table->char('period', 7); // YYYY-MM theo Asia/Ho_Chi_Minh
            $table->unsignedBigInteger('cap_amount');
            $table->unsignedBigInteger('issued_amount')->default(0);
            $table->unsignedBigInteger('reserved_amount')->default(0);
            $table->timestamps();
            $table->unique(['scope', 'period']);
        });

        Schema::create('minigame_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('game_id')->constrained('minigame_games')->restrictOnDelete();
            $table->date('play_date');
            $table->string('status', 20); // in_progress | won | lost | expired
            $table->foreignId('prize_id')->nullable()->constrained('minigame_prizes')->restrictOnDelete();
            $table->string('prize_name', 100)->nullable();
            $table->json('reward')->nullable(); // ảnh chụp cấu hình phần thưởng tại lúc chơi/giữ chỗ
            $table->unsignedInteger('reserved_amount')->default(0); // còn giữ chỗ (chỉ quiz đang làm)
            $table->char('budget_period', 7)->nullable();
            $table->foreignId('coupon_id')->nullable()->unique()->constrained('coupons')->restrictOnDelete();
            $table->unsignedTinyInteger('score')->nullable();
            $table->json('questions')->nullable(); // ảnh chụp câu hỏi + đáp án đúng, không bao giờ trả cho client
            $table->json('answers')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'game_id', 'play_date']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('minigame_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 50);
            $table->string('subject_type', 30);
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index('created_at');
        });

        $now = now();
        DB::table('minigame_games')->insert([
            ['slug' => 'lucky_spin', 'name' => 'Vòng quay may mắn', 'is_enabled' => false, 'win_threshold' => null, 'created_at' => $now, 'updated_at' => $now],
            ['slug' => 'ingredient_quiz', 'name' => 'Thử tài đầu bếp', 'is_enabled' => false, 'win_threshold' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('minigame_audit_logs');
        Schema::dropIfExists('minigame_attempts');
        Schema::dropIfExists('minigame_budgets');
        Schema::dropIfExists('minigame_quiz_questions');
        Schema::dropIfExists('minigame_prizes');
        Schema::dropIfExists('minigame_games');
    }
};
