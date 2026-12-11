<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\PriceType;
class PriceTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        PriceType::create([
            'name' => 'UZS',
            'type' => "So'm",
            'position' => 'right'
        ]);

        // Boshlang'ich kurs: birinchi `currency:refresh`gacha dollar so'mdan arzon chiqib qolmasin
        PriceType::forceCreate([
            'name' => 'USD',
            'type' => "$",
            'position' => 'left',
            'rate' => 12101.96,
        ]);
    }
}
