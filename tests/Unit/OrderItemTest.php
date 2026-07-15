<?php

namespace Tests\Unit;

use App\Models\OrderItem;
use App\Models\Product;
use Tests\TestCase;

class OrderItemTest extends TestCase
{
    public function test_subtotal_computes_quantity_times_unit_price(): void
    {
        $item = new OrderItem([
            'quantity' => 3,
            'unit_price' => 29.99,
        ]);

        $this->assertEquals(89.97, $item->subtotal());
    }

    public function test_subtotal_returns_zero_for_zero_quantity(): void
    {
        $item = new OrderItem([
            'quantity' => 0,
            'unit_price' => 50.00,
        ]);

        $this->assertEquals(0.0, $item->subtotal());
    }

    public function test_subtotal_handles_large_values(): void
    {
        $item = new OrderItem([
            'quantity' => 1000,
            'unit_price' => 999.99,
        ]);

        $this->assertEquals(999990.0, $item->subtotal());
    }
}
