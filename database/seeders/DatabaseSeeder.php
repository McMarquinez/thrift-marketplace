<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            CategorySeeder::class,
            BrandSeeder::class,
            ProductSeeder::class,
        ]);

        User::firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => bcrypt('password')]
        );

        // Local-only admin so the panel is usable on a fresh dev database.
        // Never seeded in production; use `php artisan admin:grant` there.
        if (app()->environment('local', 'testing')) {
            User::firstOrCreate(
                ['email' => 'admin@example.com'],
                ['name' => 'Local Admin', 'password' => bcrypt('password')]
            )->forceFill(['is_admin' => true])->save();
        }
    }
}
