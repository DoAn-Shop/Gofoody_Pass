<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            'kg' => 'kg', 'gói' => 'pack', 'hộp' => 'box', 'chai' => 'bottle', 'lon' => 'can',
            'quả' => 'piece', 'bó' => 'bunch', 'túi' => 'bag', 'vỉ' => 'tray', 'lít' => 'liter',
        ];

        foreach ($units as $nameVi => $nameEn) {
            Unit::create(['name_vi' => $nameVi, 'name_en' => $nameEn]);
        }
    }
}
