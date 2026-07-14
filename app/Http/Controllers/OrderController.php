<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreOrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(
        private OrderService $orderService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        // DESIGN DECISION: Eager load order items and products to reduce N+1 queries
        $query = Order::with('orderItems.product');

        if (! $request->user()->is_admin) {
            $query->where('user_id', $request->user()->id);
        }

        $orders = $query->latest()->paginate(15);

        return response()->json(OrderResource::collection($orders)->response()->getData(true));
    }

    public function store(StoreOrderRequest $request): JsonResponse
    {
        $order = $this->orderService->createOrder(
            $request->user(),
            $request->input('items'),
        );

        // DESIGN DECISION: Eager load order items and products to reduce N+1 queries
        $order->load('orderItems.product');

        return (new OrderResource($order))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Order $order): JsonResponse
    {
        $this->orderService->authorizeAccess($order, request()->user());

        $order->load('orderItems.product');

        return (new OrderResource($order))->response();
    }

    public function cancel(Order $order): JsonResponse
    {
        $order = $this->orderService->cancelOrder($order, request()->user());

        $order->load('orderItems.product');

        return (new OrderResource($order))->response();
    }
}
