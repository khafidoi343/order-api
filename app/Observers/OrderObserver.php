<?php

namespace App\Observers;

use App\Models\Order;
use Illuminate\Support\Facades\Log;

/**
 * DESIGN DECISION: Total calculation boundary
 *
 * The `total` field is NOT computed in the `creating` or `created` observer
 * because order items are attached AFTER the order is persisted — the observer
 * fires too early and has no visibility into the items array.
 *
 * Instead, total is computed explicitly in OrderController@store after all
 * items are created. This keeps the business transaction clear: create order →
 * create items → sum totals → update order. Placing this in an observer would
 * require a second save and obscure the data flow.
 */
class OrderObserver
{
    public function updated(Order $order): void
    {
        // Restore stock for cancelled orders
        if ($order->wasChanged('status') && $order->status === 'cancelled') {
            // DESIGN DECISION: Stock restoration boundary
            foreach ($order->orderItems as $item) {
                $product = $item->product;
                $product->increment('stock', $item->quantity);

                Log::info('Stock restored from cancelled order', [
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'sku' => $product->sku,
                    'restored_quantity' => $item->quantity,
                    'new_stock' => $product->fresh()->stock,
                ]);
            }
        }
    }
}
