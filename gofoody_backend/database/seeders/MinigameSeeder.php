<?php

namespace Database\Seeders;

use App\Enums\CouponType;
use App\Enums\MinigameGame as GameSlug;
use App\Models\MinigameGame;
use App\Models\MinigamePrize;
use App\Models\MinigameQuizQuestion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dữ liệu mẫu Minigame. KHÔNG nằm trong DatabaseSeeder; chỉ chạy tay khi cần:
 *   php artisan db:seed --class=MinigameSeeder
 *
 * - Phần thưởng minh họa (vòng quay 50% trượt / 35% voucher 5k / 15% voucher 10k; quiz voucher 5k, 7 ngày).
 * - Hơn 30 câu hỏi tiếng Việt về nguyên liệu, rau củ, nấu ăn.
 * - KHÔNG bật trò nào và KHÔNG tạo dòng ngân sách: không có ngân sách = không phát thưởng.
 *   Preset gợi ý (Admin tự nhập trên web khi quyết định chạy thật): tổng 500.000đ/tháng,
 *   Vòng quay 300.000đ, Thử tài đầu bếp 200.000đ.
 * - Chạy lại an toàn: trò đã có phần thưởng thì bỏ qua; câu hỏi trùng nội dung thì bỏ qua.
 */
class MinigameSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $spin = MinigameGame::where('slug', GameSlug::LuckySpin->value)->firstOrFail();
            $quiz = MinigameGame::where('slug', GameSlug::IngredientQuiz->value)->firstOrFail();

            if (! $spin->prizes()->exists()) {
                $spin->prizes()->createMany([
                    ['name' => 'Chúc bạn may mắn lần sau', 'coupon_type' => null, 'value' => 0, 'min_order_amount' => 0, 'valid_days' => 7, 'weight' => 50, 'sort_order' => 1, 'is_active' => true],
                    ['name' => 'Voucher 5.000đ', 'coupon_type' => CouponType::Fixed, 'value' => 5000, 'min_order_amount' => 50000, 'valid_days' => 7, 'weight' => 35, 'stock' => 100, 'sort_order' => 2, 'is_active' => true],
                    ['name' => 'Voucher 10.000đ', 'coupon_type' => CouponType::Fixed, 'value' => 10000, 'min_order_amount' => 100000, 'valid_days' => 7, 'weight' => 15, 'stock' => 30, 'sort_order' => 3, 'is_active' => true],
                ]);
            }
            if (! $quiz->prizes()->exists()) {
                $quiz->prizes()->create(['name' => 'Voucher đầu bếp 5.000đ', 'coupon_type' => CouponType::Fixed, 'value' => 5000, 'min_order_amount' => 50000, 'valid_days' => 7, 'weight' => 0, 'stock' => 100, 'sort_order' => 1, 'is_active' => true]);
            }

            foreach (self::questions() as [$question, $options, $correct]) {
                MinigameQuizQuestion::firstOrCreate(['question' => $question], ['options' => $options, 'correct_index' => $correct, 'is_active' => true]);
            }
        });
    }

    /** @return list<array{0:string,1:list<string>,2:int}> [câu hỏi, 4 phương án, chỉ số đáp án đúng] */
    public static function questions(): array
    {
        return [
            ['Món phở bò truyền thống thường dùng loại bánh nào?', ['Bánh phở', 'Bún tươi', 'Miến dong', 'Mì trứng'], 0],
            ['Nguyên liệu chính để làm nước mắm truyền thống là gì?', ['Cá cơm và muối', 'Tôm và đường', 'Đậu nành', 'Mực khô'], 0],
            ['Loại rau nào thường ăn kèm bánh xèo miền Tây?', ['Cải xoong', 'Rau cải con và lá xoài non', 'Bắp cải tím', 'Súp lơ'], 1],
            ['Gừng thường được dùng để làm gì khi nấu cá?', ['Tạo màu', 'Khử mùi tanh', 'Làm đặc nước', 'Tăng vị chua'], 1],
            ['Củ nào có màu cam và giàu vitamin A?', ['Khoai tây', 'Cà rốt', 'Củ cải trắng', 'Củ sắn'], 1],
            ['Món canh chua miền Nam thường tạo vị chua từ nguyên liệu nào?', ['Me chua', 'Giấm táo', 'Chanh dây', 'Sữa chua'], 0],
            ['Lá nào thường dùng để gói bánh chưng?', ['Lá chuối', 'Lá dong', 'Lá sen', 'Lá tre'], 1],
            ['Thịt nào thường dùng để làm chả lụa?', ['Thịt bò', 'Thịt heo nạc', 'Thịt gà', 'Thịt vịt'], 1],
            ['Sả thường được dùng ở phần nào để nấu ăn?', ['Lá non', 'Phần gốc trắng', 'Rễ', 'Hoa'], 1],
            ['Rau muống xào thường được phi thơm cùng nguyên liệu nào?', ['Tỏi', 'Quế', 'Hồi', 'Đinh hương'], 0],
            ['Nước cốt dừa được làm từ nguyên liệu nào?', ['Hạt điều', 'Cơm dừa nạo', 'Hạt sen', 'Đậu phộng'], 1],
            ['Món bún chả nổi tiếng của vùng nào?', ['Hà Nội', 'Huế', 'Cần Thơ', 'Đà Lạt'], 0],
            ['Nên bảo quản rau lá xanh ở đâu để giữ tươi lâu?', ['Ngăn đá tủ lạnh', 'Ngăn mát tủ lạnh', 'Dưới ánh nắng', 'Trong hũ kín ngâm nước muối'], 1],
            ['Quả nào thường được gọi là "vua của các loại trái cây"?', ['Xoài', 'Sầu riêng', 'Chuối', 'Ổi'], 1],
            ['Đậu hũ được làm chủ yếu từ nguyên liệu nào?', ['Đậu xanh', 'Đậu nành', 'Đậu đen', 'Đậu đỏ'], 1],
            ['Gia vị nào tạo màu vàng cho món cà ri?', ['Ớt bột', 'Nghệ', 'Tiêu đen', 'Quế'], 1],
            ['Món gỏi cuốn thường dùng loại bánh nào để cuốn?', ['Bánh tráng', 'Bánh mì', 'Bánh bao', 'Bánh đa nem chiên'], 0],
            ['Hành lá thường được cho vào món canh lúc nào để giữ màu xanh?', ['Ngay từ đầu', 'Khi sắp tắt bếp', 'Trước khi rửa nồi', 'Ngâm qua đêm'], 1],
            ['Loại nấm nào thường có tên gọi "nấm đông cô"?', ['Nấm rơm', 'Nấm hương', 'Nấm kim châm', 'Nấm mỡ'], 1],
            ['Muốn luộc rau xanh giữ màu đẹp nên làm gì?', ['Luộc với nước lạnh', 'Cho chút muối vào nước sôi', 'Đậy vung thật lâu', 'Thêm đường'], 1],
            ['Nguyên liệu nào thường dùng để nấu nước sâm giải nhiệt?', ['Mía lau', 'Sầu riêng', 'Mít', 'Bơ'], 0],
            ['Thịt bò nên cắt thế nào để mềm khi xào?', ['Cắt dọc thớ', 'Cắt ngang thớ', 'Băm nhuyễn', 'Để nguyên miếng'], 1],
            ['Món "cá kho tộ" thường dùng loại nồi nào?', ['Nồi đất', 'Nồi áp suất', 'Chảo chống dính', 'Nồi chiên không dầu'], 0],
            ['Rau răm thường được ăn kèm với món nào?', ['Trứng vịt lộn', 'Bánh flan', 'Chè đậu xanh', 'Kem dừa'], 0],
            ['Gạo nếp thường được dùng để nấu món nào?', ['Xôi', 'Cơm chiên', 'Bún', 'Phở'], 0],
            ['Loại củ nào khi cắt thường làm cay mắt?', ['Hành tây', 'Khoai lang', 'Cà rốt', 'Củ dền'], 0],
            ['Bông cải xanh còn được gọi là gì?', ['Súp lơ xanh', 'Cải thảo', 'Cải bẹ xanh', 'Bắp cải'], 0],
            ['Nên rã đông thịt an toàn bằng cách nào?', ['Để ngoài nắng', 'Chuyển xuống ngăn mát tủ lạnh', 'Ngâm nước nóng già', 'Để qua đêm trên bàn'], 1],
            ['Quả chanh chứa nhiều loại vitamin nào?', ['Vitamin C', 'Vitamin D', 'Vitamin B12', 'Vitamin K'], 0],
            ['Món bánh mì Việt Nam thường dùng loại pa-tê từ nguyên liệu nào?', ['Gan heo', 'Đậu xanh', 'Cá ngừ', 'Khoai môn'], 0],
            ['Lá é thường được dùng trong món nào?', ['Lẩu gà lá é', 'Chè thái', 'Bánh bông lan', 'Sữa đậu nành'], 0],
            ['Mật ong được tạo ra bởi loài nào?', ['Ong', 'Bướm', 'Kiến', 'Ve sầu'], 0],
            ['Rau ngót thường được nấu canh với nguyên liệu nào?', ['Thịt băm', 'Socola', 'Phô mai', 'Sữa đặc'], 0],
            ['Món cơm tấm Sài Gòn thường ăn kèm món nào?', ['Sườn nướng', 'Cá hồi sống', 'Bò bít tết', 'Gà rán sốt cay Hàn Quốc'], 0],
        ];
    }
}
