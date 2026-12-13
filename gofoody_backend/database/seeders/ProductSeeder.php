<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ProductSeeder extends Seeder
{
    // Ảnh để trống
    public function run(): void
    {
        $categoryIds = Category::pluck('id', 'slug');
        $unitIds = Unit::pluck('id', 'name_vi');

        foreach (require __DIR__.'/data/products.php' as [$sku, $category, $unit, $nameVi, $nameEn, $price, $tags, $sale]) {
            Product::create([
                'category_id' => $categoryIds[$category],
                'unit_id' => $unitIds[$unit],
                'sku' => $sku,
                'name_vi' => $nameVi,
                'name_en' => $nameEn,
                'slug' => Str::slug($nameVi),
                'price' => $price,
                'sale_price' => $sale[0] ?? null,
                'sale_start_at' => $sale ? now()->addDays($sale[1])->startOfDay() : null,
                'sale_end_at' => $sale ? now()->addDays($sale[2])->endOfDay() : null,
                'tags' => $tags,
            ]); // name_search do sự kiện saving của Product tự sinh
        }
    }
}
