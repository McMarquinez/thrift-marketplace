<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's categories.
     */
    public function run(): void
    {
        $categories = [
            [
                'name' => 'Skincare',
                'slug' => 'skincare',
                'description' => 'Serums, moisturizers, sunscreen and more.',
                'is_active' => true,
            ],
            [
                'name' => 'Makeup',
                'slug' => 'makeup',
                'description' => 'Lip, face and eye products.',
                'is_active' => true,
            ],
            [
                'name' => 'Hair & Body',
                'slug' => 'hair-body',
                'description' => 'Shampoo, body care and fragrance.',
                'is_active' => true,
            ],
            [
                'name' => 'Home & Kitchen',
                'slug' => 'home-kitchen',
                'description' => 'Useful things for around the house.',
                'is_active' => true,
            ],
            [
                'name' => 'Gadgets',
                'slug' => 'gadgets',
                'description' => 'Small electronics and accessories.',
                'is_active' => true,
            ],
            [
                'name' => 'Baby & Kids',
                'slug' => 'baby-kids',
                'description' => 'Products for little ones.',
                'is_active' => true,
            ],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(
                ['slug' => $category['slug']],
                $category
            );
        }
    }
}
