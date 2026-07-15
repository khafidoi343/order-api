<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->product = Product::factory()->create([
            'price' => 99.99,
            'stock' => 10,
        ]);

        \Laravel\Sanctum\Sanctum::actingAs($this->user);
    }

    public function test_create_order_reduces_stock(): void
    {
        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 3],
            ],
        ]);

        $response->assertStatus(201);

        $this->assertEquals(7, $this->product->fresh()->stock);
    }

    public function test_create_order_computes_total(): void
    {
        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 2],
            ],
        ]);

        $response->assertStatus(201);

        $this->assertEquals('199.98', $this->product->fresh()->orderItems()->first()->order->total);
    }

    public function test_insufficient_stock_rejected(): void
    {
        $response = $this->postJson('/api/orders', [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 20],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['items.0.quantity']);

        $this->assertEquals(10, $this->product->fresh()->stock);
    }

    public function test_cancel_order_restores_stock(): void
    {
        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'pending',
            'total' => 199.98,
        ]);

        $order->orderItems()->create([
            'product_id' => $this->product->id,
            'quantity' => 4,
            'unit_price' => 99.99,
        ]);

        $this->product->update(['stock' => 6]);

        $response = $this->patchJson("/api/orders/{$order->id}/cancel");

        $response->assertStatus(200);

        $this->assertEquals(10, $this->product->fresh()->stock);
        $this->assertEquals('cancelled', $order->fresh()->status);
    }

    public function test_cannot_cancel_already_cancelled_order(): void
    {
        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'cancelled',
            'total' => 0,
        ]);

        $response = $this->patchJson("/api/orders/{$order->id}/cancel");

        $response->assertStatus(422);
    }

    public function test_unauthorized_user_cannot_cancel_others_order(): void
    {
        $otherUser = User::factory()->create();

        $order = Order::create([
            'user_id' => $otherUser->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $response = $this->patchJson("/api/orders/{$order->id}/cancel");

        $response->assertStatus(403);
    }

    public function test_user_sees_only_own_orders(): void
    {
        $otherUser = User::factory()->create();

        $myOrder = Order::create([
            'user_id' => $this->user->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $otherOrder = Order::create([
            'user_id' => $otherUser->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $response = $this->getJson('/api/orders');

        $response->assertStatus(200);

        $orderIds = collect($response->json('data'))->pluck('id');
        $this->assertContains($myOrder->id, $orderIds);
        $this->assertNotContains($otherOrder->id, $orderIds);
    }

    public function test_admin_sees_all_orders(): void
    {
        $otherUser = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        \Laravel\Sanctum\Sanctum::actingAs($admin);

        Order::create(['user_id' => $this->user->id, 'status' => 'pending', 'total' => 0]);
        Order::create(['user_id' => $otherUser->id, 'status' => 'pending', 'total' => 0]);

        $response = $this->getJson('/api/orders');

        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data'));
    }

    public function test_show_order_with_eager_loaded_items(): void
    {
        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'pending',
            'total' => 199.98,
        ]);

        $order->orderItems()->create([
            'product_id' => $this->product->id,
            'quantity' => 2,
            'unit_price' => 99.99,
        ]);

        $response = $this->getJson("/api/orders/{$order->id}");

        $response->assertStatus(200)
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'status',
                    'total',
                    'created_at',
                    'items' => [
                        '*' => [
                            'id',
                            'quantity',
                            'unit_price',
                            'subtotal',
                            'product' => ['id', 'name', 'sku', 'price'],
                        ],
                    ],
                ],
            ]);
    }

    public function test_unauthenticated_user_cannot_access_orders(): void
    {
        auth()->forgetGuards();

        $response = $this->getJson('/api/orders');

        $response->assertStatus(401);
    }
}
