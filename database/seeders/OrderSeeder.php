<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Database\Seeder;

class OrderSeeder extends Seeder
{
    public function run(): void
    {
        $service = app(OrderService::class);

        $user1 = User::where('email', 'user1@example.com')->first();
        $user2 = User::where('email', 'user2@example.com')->first();

        $products = Product::inRandomOrder()->limit(5)->get();

        if ($products->count() < 3) {
            return;
        }

        $service->createOrder($user1, [
            ['product_id' => $products[0]->id, 'quantity' => 2],
            ['product_id' => $products[1]->id, 'quantity' => 1],
        ]);

        $order2 = $service->createOrder($user2, [
            ['product_id' => $products[2]->id, 'quantity' => 3],
        ]);

        $service->cancelOrder($order2, $user2);

        $service->createOrder($user1, [
            ['product_id' => $products[3]->id, 'quantity' => 1],
        ]);
    }
}
