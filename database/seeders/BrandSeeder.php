<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class BrandSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's brands.
     */
    public function run(): void
    {
        $brands = [
            [
                'name' => 'Glow Theory',
                'slug' => 'glow-theory',
                'description' => 'Demo skincare brand.',
                'is_active' => true,
            ],
            [
                'name' => 'Hue & Co.',
                'slug' => 'hue-co',
                'description' => 'Demo makeup brand.',
                'is_active' => true,
            ],
            [
                'name' => 'Casa Basics',
                'slug' => 'casa-basics',
                'description' => 'Demo home brand.',
                'is_active' => true,
            ],
            [
                'name' => 'Volt',
                'slug' => 'volt',
                'description' => 'Demo gadget brand.',
                'is_active' => true,
            ],
            [
                'name' => 'Little Leaf',
                'slug' => 'little-leaf',
                'description' => 'Demo baby care brand.',
                'is_active' => true,
            ],
        ];

        foreach ($brands as $brand) {
            Brand::updateOrCreate(
                ['slug' => $brand['slug']],
                $brand
            );
        }
    }
}
