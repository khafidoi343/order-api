<?php

namespace Tests\Unit;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ProductObserverTest extends TestCase
{
    use RefreshDatabase;

    public function test_updating_logs_stock_change(): void
    {
        Log::spy();

        $product = Product::create([
            'name' => 'Test',
            'sku' => 'OBS-001',
            'price' => 10,
            'stock' => 50,
        ]);

        $product->stock = 30;
        $product->save();

        Log::shouldHaveReceived('info')
            ->with('Product stock changed', [
                'product_id' => $product->id,
                'sku' => 'OBS-001',
                'old_stock' => 50,
                'new_stock' => 30,
            ]);
    }

    public function test_updating_does_not_log_when_stock_unchanged(): void
    {
        Log::spy();

        $product = Product::create([
            'name' => 'Test',
            'sku' => 'OBS-002',
            'price' => 10,
            'stock' => 50,
        ]);

        $product->name = 'Updated Name';
        $product->save();

        Log::shouldNotHaveReceived('info', function ($message) {
            return str_contains($message, 'Product stock changed');
        });

        $this->assertTrue(true);
    }

    public function test_updated_deactivates_when_stock_hits_zero(): void
    {
        $product = Product::create([
            'name' => 'Test',
            'sku' => 'OBS-003',
            'price' => 10,
            'stock' => 5,
            'is_active' => true,
        ]);

        $this->assertTrue($product->is_active);

        $product->stock = 0;
        $product->save();

        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_updated_does_not_reactivate_already_inactive(): void
    {
        $product = Product::create([
            'name' => 'Test',
            'sku' => 'OBS-004',
            'price' => 10,
            'stock' => 0,
            'is_active' => false,
        ]);

        $product->stock = 0;
        $product->save();

        $this->assertFalse($product->fresh()->is_active);
    }

    public function test_updated_keeps_active_when_stock_above_zero(): void
    {
        $product = Product::create([
            'name' => 'Test',
            'sku' => 'OBS-005',
            'price' => 10,
            'stock' => 10,
            'is_active' => true,
        ]);

        $product->stock = 5;
        $product->save();

        $this->assertTrue($product->fresh()->is_active);
    }
}
