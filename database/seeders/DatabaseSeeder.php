<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => 'Admin User',
            'email' => 'admin@example.com',
            'is_admin' => true,
        ]);

        User::factory()->create([
            'name' => 'User One',
            'email' => 'user1@example.com',
        ]);

        User::factory()->create([
            'name' => 'User Two',
            'email' => 'user2@example.com',
        ]);

        Product::factory()->count(20)->create();

        $this->call(OrderSeeder::class);
    }
}
