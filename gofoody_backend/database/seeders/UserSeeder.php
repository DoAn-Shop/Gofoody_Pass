<?php

namespace Database\Seeders;

use App\Enums\CustomerType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    // 1 admin, 2 staff, 3 shipper, 10 khách (6 sinh viên, 4 giảng viên); chung một mật khẩu từ SEED_DEFAULT_PASSWORD
    public function run(string $passwordHash): void
    {
        $accounts = [
            ['admin', 'Quản trị GoFoody', '0901000001', UserRole::Admin, null],
            ['staff01', 'Nguyễn Thị Lan', '0901000011', UserRole::Staff, null],
            ['staff02', 'Trần Văn Hùng', '0901000012', UserRole::Staff, null],
            ['shipper01', 'Lê Văn Tài', '0901000021', UserRole::Shipper, null],
            ['shipper02', 'Phạm Minh Đức', '0901000022', UserRole::Shipper, null],
            ['shipper03', 'Võ Thanh Sơn', '0901000023', UserRole::Shipper, null],
            ['customer01', 'Nguyễn Hoàng Anh', '0902000001', UserRole::Customer, CustomerType::Student],
            ['customer02', 'Trần Thị Bích Ngọc', '0902000002', UserRole::Customer, CustomerType::Student],
            ['customer03', 'Lê Quốc Bảo', '0902000003', UserRole::Customer, CustomerType::Student],
            ['customer04', 'Phạm Thu Hà', '0902000004', UserRole::Customer, CustomerType::Student],
            ['customer05', 'Huỳnh Gia Huy', '0902000005', UserRole::Customer, CustomerType::Student],
            ['customer06', 'Đặng Mỹ Linh', '0902000006', UserRole::Customer, CustomerType::Student],
            ['customer07', 'TS. Nguyễn Văn Minh', '0902000007', UserRole::Customer, CustomerType::Lecturer],
            ['customer08', 'ThS. Trần Thị Mai', '0902000008', UserRole::Customer, CustomerType::Lecturer],
            ['customer09', 'ThS. Lê Hoàng Phúc', '0902000009', UserRole::Customer, CustomerType::Lecturer],
            ['customer10', 'TS. Phan Thị Thu Trang', '0902000010', UserRole::Customer, CustomerType::Lecturer],
        ];

        foreach ($accounts as [$login, $name, $phone, $role, $customerType]) {
            (new User([
                'name' => $name,
                'email' => "$login@gofoody.test",
                'phone' => $phone,
                'password' => $passwordHash, // cast 'hashed' nhận ra chuỗi đã băm, không băm lại
                'customer_type' => $customerType,
                'locale' => 'vi',
            ]))->forceFill(['role' => $role, 'status' => UserStatus::Active])->save(); // role/status không fillable
        }
    }
}
