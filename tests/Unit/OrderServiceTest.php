<?php

namespace Tests\Unit;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    use RefreshDatabase;

    private OrderService $service;
    private User $user;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();

        $this->product = Product::create([
            'name' => 'Test Product',
            'sku' => 'UNIT-001',
            'price' => 49.99,
            'stock' => 20,
        ]);

        $this->service = new OrderService;
    }

    public function test_create_order_deducts_stock(): void
    {
        $order = $this->service->createOrder($this->user, [
            ['product_id' => $this->product->id, 'quantity' => 5],
        ]);

        $this->assertEquals(15, $this->product->fresh()->stock);
        $this->assertNotNull($order);
        $this->assertEquals('pending', $order->status);
        $this->assertEquals($this->user->id, $order->user_id);
    }

    public function test_create_order_computes_total(): void
    {
        $order = $this->service->createOrder($this->user, [
            ['product_id' => $this->product->id, 'quantity' => 2],
        ]);

        $this->assertEquals('99.98', $order->fresh()->total);
    }

    public function test_create_order_with_multiple_items(): void
    {
        $product2 = Product::create([
            'name' => 'Second Product',
            'sku' => 'UNIT-002',
            'price' => 10.00,
            'stock' => 10,
        ]);

        $order = $this->service->createOrder($this->user, [
            ['product_id' => $this->product->id, 'quantity' => 1],
            ['product_id' => $product2->id, 'quantity' => 3],
        ]);

        $this->assertEquals('79.99', $order->fresh()->total);
        $this->assertEquals(19, $this->product->fresh()->stock);
        $this->assertEquals(7, $product2->fresh()->stock);
        $this->assertCount(2, $order->orderItems);
    }

    public function test_cancel_order_restores_stock(): void
    {
        $order = $this->service->createOrder($this->user, [
            ['product_id' => $this->product->id, 'quantity' => 4],
        ]);

        $this->assertEquals(16, $this->product->fresh()->stock);

        $order = $this->service->cancelOrder($order, $this->user);

        $this->assertEquals('cancelled', $order->status);
        $this->assertEquals(20, $this->product->fresh()->stock);
    }

    public function test_cancel_order_throws_when_not_pending(): void
    {
        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'paid',
            'total' => 0,
        ]);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('Only pending orders can be cancelled.');

        $this->service->cancelOrder($order, $this->user);
    }

    public function test_cancel_order_throws_when_already_cancelled(): void
    {
        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'cancelled',
            'total' => 0,
        ]);

        $this->expectException(HttpException::class);

        $this->service->cancelOrder($order, $this->user);
    }

    public function test_authorize_access_throws_for_non_owner(): void
    {
        $otherUser = User::factory()->create();

        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('You can only access your own orders.');

        $this->service->authorizeAccess($order, $otherUser);
    }

    public function test_authorize_access_allows_admin(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $this->service->authorizeAccess($order, $admin);

        $this->assertTrue(true);
    }

    public function test_authorize_access_allows_owner(): void
    {
        $order = Order::create([
            'user_id' => $this->user->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $this->service->authorizeAccess($order, $this->user);

        $this->assertTrue(true);
    }
}
