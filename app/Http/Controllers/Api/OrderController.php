<?php

namespace App\Http\Controllers\Api;

use App\Models\CartItem;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = Order::query()->with(['items', 'user:id,name,email']);

        if (! ($user->isAdmin() && $request->boolean('all'))) {
            $query->where('user_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return $this->success($query->latest()->paginate($perPage), 'Orders retrieved successfully.');
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $order->user_id !== $user->id) {
            return $this->error('Forbidden.', 403);
        }

        return $this->success($order->load(['items.product', 'user:id,name,email']), 'Order retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'shipping_name' => [$user->name ? 'nullable' : 'required', 'string', 'max:255'],
            'shipping_phone' => [$user->phone ? 'nullable' : 'required', 'string', 'max:30'],
            'shipping_address' => [$user->address ? 'nullable' : 'required', 'string', 'max:500'],
            'payment_method' => ['nullable', 'string', 'in:cod,card,aba_khqr,bank_transfer'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['nullable', 'array', 'min:1'],
            'items.*.product_id' => ['required_with:items', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required_with:items', 'integer', 'min:1'],
        ]);

        $order = DB::transaction(function () use ($user, $validated) {
            $usingCart = empty($validated['items']);

            $requestedLines = $usingCart
                ? CartItem::where('user_id', $user->id)->get()->map(fn ($item) => [
                    'product_id' => $item->product_id,
                    'qty' => $item->qty,
                ])->all()
                : $validated['items'];

            if (empty($requestedLines)) {
                throw ValidationException::withMessages([
                    'cart' => ['Your cart is empty. Add items to cart or provide an items array.'],
                ]);
            }

            $totalAmount = 0;
            $orderItemsData = [];

            foreach ($requestedLines as $line) {
                $product = Product::whereKey($line['product_id'])->lockForUpdate()->first();

                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => ["Product ID {$line['product_id']} is unavailable."],
                    ]);
                }

                if ($product->qty < $line['qty']) {
                    throw ValidationException::withMessages([
                        'items' => ["Insufficient stock for {$product->name}. Available: {$product->qty}."],
                    ]);
                }

                $unitPrice = (float) $product->price;
                $subtotal = round($unitPrice * $line['qty'], 2);
                $totalAmount += $subtotal;

                $product->decrement('qty', $line['qty']);

                $orderItemsData[] = [
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'unit_price' => $unitPrice,
                    'qty' => $line['qty'],
                    'subtotal' => $subtotal,
                ];
            }

            $order = Order::create([
                'order_number' => 'ORD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'user_id' => $user->id,
                'total_amount' => round($totalAmount, 2),
                'status' => 'pending',
                'payment_method' => $validated['payment_method'] ?? 'cod',
                'payment_status' => 'unpaid',
                'shipping_name' => $validated['shipping_name'] ?? $user->name,
                'shipping_phone' => $validated['shipping_phone'] ?? $user->phone,
                'shipping_address' => $validated['shipping_address'] ?? $user->address,
                'notes' => $validated['notes'] ?? null,
            ]);

            $order->items()->createMany($orderItemsData);

            if ($usingCart) {
                CartItem::where('user_id', $user->id)->delete();
            }

            return $order->load('items');
        });

        return $this->success($order, 'Order placed successfully.', 201);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $user = $request->user();

        if (! $user->isAdmin() && $order->user_id !== $user->id) {
            return $this->error('Forbidden.', 403);
        }

        if ($order->status !== 'pending') {
            return $this->error('Only pending orders can be cancelled.', 422);
        }

        DB::transaction(function () use ($order) {
            $this->restoreStock($order);
            $order->update(['status' => 'cancelled']);
        });

        return $this->success($order->fresh()->load('items'), 'Order cancelled and stock restored.');
    }

    public function updateStatus(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(Order::STATUSES)],
            'payment_status' => ['sometimes', 'string', Rule::in(Order::PAYMENT_STATUSES)],
        ]);

        if (empty($validated)) {
            return $this->error('Provide at least status or payment_status.', 422);
        }

        DB::transaction(function () use ($order, $validated) {
            $previousStatus = $order->status;
            $nextStatus = $validated['status'] ?? $previousStatus;

            if ($previousStatus !== 'cancelled' && $nextStatus === 'cancelled') {
                $this->restoreStock($order);
            }

            $order->update($validated);
        });

        return $this->success($order->fresh()->load('items'), 'Order status updated.');
    }

    private function restoreStock(Order $order): void
    {
        $order->loadMissing('items');

        foreach ($order->items as $item) {
            if ($item->product_id) {
                Product::whereKey($item->product_id)->increment('qty', $item->qty);
            }
        }
    }
}
