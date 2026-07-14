<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Order::with('orderItems.product');

        if (! $request->user()->is_admin) {
            $query->where('user_id', $request->user()->id);
        }

        $orders = $query->latest()->paginate(15);

        return response()->json(OrderResource::collection($orders)->response()->getData(true));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        // Validate and create the order
        $order = Order::create([
            'user_id' => $request->user()->id,
            'status' => 'pending',
            'total' => 0,
        ]);

        $total = 0;

        // DESIGN DECISION: Total calculation boundary
        foreach ($request->input('items') as $item) {
            // Validate product existence and stock
            $product = Product::find($item['product_id']);

            if (! $product) {
                return response()->json(['message' => 'Product not found.'], 422);
            }

            if ($product->stock < $item['quantity']) {
                return response()->json(['message' => 'Insufficient stock for product: ' . $product->name], 422);
            }

            // DESIGN DECISION: Stock validation boundary
            $order->orderItems()->create([
                'product_id' => $product->id,
                'quantity' => $item['quantity'],
                'unit_price' => $product->price,
            ]);

            $product->decrement('stock', $item['quantity']);
            $total += $product->price * $item['quantity'];
        }

        $order->update(['total' => $total]);
        $order->load('orderItems.product');

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): JsonResponse
    {
        $this->authorizeOrderAccess($order);

        $order->load('orderItems.product');

        return (new OrderResource($order))->response();
    }

    public function cancel(Order $order): JsonResponse
    {
        $this->authorizeOrderAccess($order);

        if ($order->status !== 'pending') {
            return response()->json(['message' => 'Only pending orders can be cancelled.'], 422);
        }

        $order->update(['status' => 'cancelled']);

        $order->load('orderItems.product');

        return (new OrderResource($order))->response();
    }

    private function authorizeOrderAccess(Order $order): void
    {
        abort_unless(
            request()->user()->is_admin || $order->user_id === request()->user()->id,
            403,
            'You can only access your own orders.'
        );
    }
}
