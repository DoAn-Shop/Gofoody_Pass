<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['rau-cu', 'Rau củ', 'Vegetables'],
            ['trai-cay', 'Trái cây', 'Fruits'],
            ['thit-ca', 'Thịt cá', 'Meat & fish'],
            ['trung-sua', 'Trứng & sữa', 'Eggs & dairy'],
            ['do-kho', 'Đồ khô & gia vị', 'Dry goods & spices'],
            ['mi-an-lien', 'Mì & đồ ăn liền', 'Noodles & instant food'],
            ['do-uong', 'Đồ uống', 'Drinks'],
            ['banh-an-vat', 'Bánh & ăn vặt', 'Bakery & snacks'],
        ];

        foreach ($categories as $i => [$slug, $nameVi, $nameEn]) {
            Category::create(['slug' => $slug, 'name_vi' => $nameVi, 'name_en' => $nameEn, 'sort_order' => $i + 1]);
        }
    }
}
