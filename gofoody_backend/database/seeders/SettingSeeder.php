<?php

namespace Database\Seeders;

use App\Enums\SettingType;
use App\Models\Category;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    // 23 khóa (20 + 3 ngưỡng VIP). Chạy lại được: php artisan db:seed --class=SettingSeeder
    public function run(): void
    {
        $json = fn (array $value) => json_encode($value, JSON_UNESCAPED_UNICODE);

        $settings = [
            // [key, value, type, is_public]
            ['store_name', 'GoFoody', SettingType::String, true],
            ['store_lat', '10.9805', SettingType::Decimal, true],
            ['store_lng', '106.6745', SettingType::Decimal, true],
            ['store_address', '6 Trần Văn Ơn, Phú Hòa, Thủ Dầu Một, Bình Dương (gần ĐH Thủ Dầu Một)', SettingType::String, true],
            ['store_hours', $json(['open' => '07:00', 'close' => '21:00']), SettingType::Json, true],
            ['shipping_base_fee', '10000', SettingType::Int, true],
            ['shipping_fee_per_km', '4000', SettingType::Int, true],
            ['shipping_free_km', '1', SettingType::Int, true],
            ['shipping_max_radius_km', '10', SettingType::Int, true],
            ['shipping_free_threshold', '200000', SettingType::Int, true],
            ['store_policies', implode("\n", [
                'Giờ mở cửa: 07:00 – 21:00 hằng ngày.',
                'Giao hàng trong bán kính 10 km quanh cửa hàng. Phí: 10.000đ cho km đầu, thêm 4.000đ mỗi km tiếp theo; miễn phí giao hàng cho đơn từ 200.000đ.',
                'Thanh toán bằng tiền mặt khi nhận hàng (COD), VNPay hoặc BIDV (VietQR) tùy phương thức đang khả dụng.',
                'Đổi trả: báo trong 24 giờ sau khi nhận nếu hàng hư hỏng, sai sản phẩm hoặc hết hạn; cửa hàng hoàn tiền hoặc đổi hàng.',
            ]), SettingType::String, true],
            ['distance_factor', '1.3', SettingType::Decimal, false],
            ['reserve_minutes_vnpay', '15', SettingType::Int, false],
            ['otp_ttl_minutes', '30', SettingType::Int, false],
            ['otp_max_attempts', '5', SettingType::Int, false],
            ['otp_lock_minutes', '15', SettingType::Int, false],
            ['auto_complete_hours', '24', SettingType::Int, false],
            ['expiry_warning_days', '3', SettingType::Int, false],
            ['recommendation_weights', $json(['category' => 0.4, 'purchase' => 0.3, 'favorite_view' => 0.2, 'popularity' => 0.1]), SettingType::Json, false],
            // Ngưỡng chi tiêu hợp lệ (VNĐ) của hạng Bạc/Vàng/Kim cương; Đồng = 0 không cần key.
            ['vip_silver_min_spend', '1000000', SettingType::Int, false],
            ['vip_gold_min_spend', '3000000', SettingType::Int, false],
            ['vip_diamond_min_spend', '7000000', SettingType::Int, false],
        ];

        // Chỉ tạo key còn thiếu; chạy lại không ghi đè giá trị Admin đã sửa ở trang Cấu hình.
        foreach ($settings as [$key, $value, $type, $isPublic]) {
            Setting::firstOrCreate(['key' => $key], ['value' => $value, 'type' => $type, 'is_public' => $isPublic]);
        }

        // Banner trang chủ: chỉ thêm khi chưa có, không ghi đè banner admin đã sửa. Không public (trả qua /home).
        Setting::firstOrCreate(['key' => 'home_banners'], ['value' => $json($this->homeBanners()), 'type' => SettingType::Json, 'is_public' => false]);
    }

    // Tra id danh mục theo slug lúc seed (CategorySeeder); không có slug thì banner không điều hướng.
    private function homeBanners(): array
    {
        $category = function (string $slug) {
            $id = Category::where('slug', $slug)->value('id');

            return $id ? ['type' => 'category', 'id' => (int) $id] : ['type' => 'none', 'id' => null];
        };

        // Chưa có ảnh bản quyền rõ ràng: image_url = null, app vẽ nền màu herb.
        return [
            ['title_vi' => 'Rau củ Đà Lạt giảm giá cuối tuần', 'title_en' => 'Weekend deals on Da Lat vegetables',
                'subtitle_vi' => 'Áp dụng cho nhiều sản phẩm rau củ', 'subtitle_en' => 'Many vegetables on sale',
                'image_url' => null, 'target' => $category('rau-cu')],
            ['title_vi' => 'Đang giảm giá', 'title_en' => 'On sale now',
                'subtitle_vi' => 'Xem tất cả sản phẩm khuyến mãi', 'subtitle_en' => 'See all discounted items',
                'image_url' => null, 'target' => ['type' => 'on_sale', 'id' => null]],
            ['title_vi' => 'Đồ ăn nhanh cho sinh viên', 'title_en' => 'Quick meals for students',
                'subtitle_vi' => 'Mì gói, đồ ăn liền giá mềm', 'subtitle_en' => 'Instant noodles at student prices',
                'image_url' => null, 'target' => $category('mi-an-lien')],
        ];
    }
}
