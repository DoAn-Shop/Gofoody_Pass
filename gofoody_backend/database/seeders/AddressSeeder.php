<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class AddressSeeder extends Seeder
{
    // Mỗi khách 1 địa chỉ mặc định quanh ĐH Thủ Dầu Một (cửa hàng 10.9805, 106.6745), đều trong bán kính 10 km
    public function run(): void
    {
        $addresses = [
            ['Ký túc xá ĐH Thủ Dầu Một', 'Phú Hòa', 10.9812, 106.6738, 'Gọi trước khi tới cổng KTX'],
            ['15 Lê Hồng Phong', 'Phú Hòa', 10.9768, 106.6779, null],
            ['42 Phạm Ngọc Thạch', 'Hiệp Thành', 10.9898, 106.6603, 'Nhà trọ phòng 12'],
            ['118 Huỳnh Văn Lũy', 'Phú Lợi', 10.9921, 106.6884, null],
            ['7 Nguyễn Văn Cừ', 'Phú Cường', 10.9752, 106.6540, null],
            ['230 Đại lộ Bình Dương', 'Phú Thọ', 10.9654, 106.6702, 'Giao giờ hành chính'],
            ['5 Đoàn Thị Liên', 'Phú Lợi', 10.9876, 106.6812, null],
            ['88 Yersin', 'Phú Cường', 10.9800, 106.6560, null],
            ['21 Lý Thường Kiệt', 'Chánh Nghĩa', 10.9705, 106.6620, null],
            ['300 Phú Lợi', 'Phú Lợi', 11.0010, 106.6950, 'Để hàng ở bảo vệ'],
        ];

        $customers = User::where('email', 'like', 'customer%@gofoody.test')->orderBy('email')->get();

        foreach ($customers as $i => $customer) {
            [$line, $ward, $lat, $lng, $note] = $addresses[$i];
            $customer->addresses()->create([
                'receiver_name' => $customer->name,
                'receiver_phone' => $customer->phone,
                'address_line' => $line,
                'ward' => $ward,
                'district' => 'Thủ Dầu Một',
                'city' => 'Bình Dương',
                'formatted_address' => "$line, $ward, Thủ Dầu Một, Bình Dương",
                'lat' => $lat,
                'lng' => $lng,
                'note' => $note,
                'is_default' => true,
            ]);
        }
    }
}
