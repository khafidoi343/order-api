<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

class OrderService
{
    /**
     * Create an order with items, deduct stock, and compute total.
     *
     * DESIGN DECISION: Total calculation lives here — not in an Observer.
     * The `creating`/`created` observer fires before items are attached to
     * the order, so it cannot compute totals from item data. Computing it
     * here keeps the business transaction explicit: create order → create
     * items → sum totals → update order. No double-save needed.
     */
    public function createOrder(User $user, array $items): Order
    {
        $order = Order::create([
            'user_id' => $user->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $total = 0;

        foreach ($items as $item) {
            $product = Product::find($item['product_id']);

            $order->orderItems()->create([
                'product_id' => $product->id,
                'quantity' => $item['quantity'],
                'unit_price' => $product->price,
            ]);

            $product->decrement('stock', $item['quantity']);
            $total += $product->price * $item['quantity'];
        }

        $order->update(['total' => $total]);

        return $order;
    }

    /**
     * Cancel a pending order. Stock is restored by OrderObserver.
     */
    public function cancelOrder(Order $order, User $user): Order
    {
        $this->authorizeAccess($order, $user);

        if ($order->status !== 'pending') {
            throw new HttpException(422, 'Only pending orders can be cancelled.');
        }

        $order->update(['status' => 'cancelled']);

        return $order;
    }

    /**
     * Authorize that a user can access or modify the given order.
     * Admins can access any order; regular users only their own.
     */
    public function authorizeAccess(Order $order, User $user): void
    {
        if (! $user->is_admin && $order->user_id !== $user->id) {
            throw new HttpException(403, 'You can only access your own orders.');
        }
    }
}
