<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

// Không dùng WithoutModelEvents: Product cần sự kiện saving để sinh name_search
class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Tài khoản demo dùng chung một mật khẩu: không được tạo trên server thật
        if (app()->isProduction()) {
            throw new RuntimeException('Không chạy DatabaseSeeder ở môi trường production (tài khoản demo dùng chung mật khẩu).');
        }

        $password = (string) config('gofoody.seed_default_password');
        if (mb_strlen(trim($password)) < 8 || preg_match('/^\{\{.*\}\}$/', trim($password))) {
            throw new RuntimeException('SEED_DEFAULT_PASSWORD đang trống, ngắn hơn 8 ký tự hoặc còn để placeholder {{...}}. Mở gofoody_backend/.env, điền mật khẩu (≥ 8 ký tự) rồi chạy lại php artisan db:seed.');
        }

        if (User::withTrashed()->exists()) {
            throw new RuntimeException('Bảng users đã có dữ liệu nên dừng seed để không tạo trùng. Muốn làm lại từ đầu: php artisan migrate:fresh --seed (xóa toàn bộ dữ liệu). Chỉ cập nhật cấu hình: php artisan db:seed --class=SettingSeeder.');
        }

        DB::transaction(function () use ($password) {
            $this->callWith(UserSeeder::class, ['passwordHash' => Hash::make($password)]);
            $this->call([
                AddressSeeder::class,
                CategorySeeder::class,
                SettingSeeder::class, // sau CategorySeeder: home_banners tra id danh mục theo slug
                UnitSeeder::class,
                ProductSeeder::class,
                BatchSeeder::class,
            ]);
        });
    }
}
