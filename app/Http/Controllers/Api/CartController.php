<?php

namespace App\Http\Controllers\Api;

use App\Models\CartItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        return $this->success($this->buildCartPayload($request->user()->id), 'Cart retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        $product = Product::findOrFail($validated['product_id']);

        if (! $product->is_active) {
            return $this->error('This product is currently unavailable.', 422);
        }

        $userId = $request->user()->id;
        $existingItem = CartItem::where('user_id', $userId)
            ->where('product_id', $product->id)
            ->first();

        $newQty = ($existingItem?->qty ?? 0) + $validated['qty'];

        if ($newQty > $product->qty) {
            return $this->error("Insufficient stock. Only {$product->qty} item(s) available.", 422);
        }

        CartItem::updateOrCreate(
            ['user_id' => $userId, 'product_id' => $product->id],
            ['qty' => $newQty]
        );

        return $this->success($this->buildCartPayload($userId), 'Item added to cart.', 201);
    }

    public function update(Request $request, CartItem $cartItem): JsonResponse
    {
        if ($cartItem->user_id !== $request->user()->id) {
            return $this->error('Forbidden.', 403);
        }

        $validated = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
        ]);

        $product = $cartItem->product;

        if (! $product || ! $product->is_active) {
            return $this->error('This product is currently unavailable.', 422);
        }

        if ($validated['qty'] > $product->qty) {
            return $this->error("Insufficient stock. Only {$product->qty} item(s) available.", 422);
        }

        $cartItem->update(['qty' => $validated['qty']]);

        return $this->success($this->buildCartPayload($request->user()->id), 'Cart item updated.');
    }

    public function destroy(Request $request, CartItem $cartItem): JsonResponse
    {
        if ($cartItem->user_id !== $request->user()->id) {
            return $this->error('Forbidden.', 403);
        }

        $cartItem->delete();

        return $this->success($this->buildCartPayload($request->user()->id), 'Item removed from cart.');
    }

    public function clear(Request $request): JsonResponse
    {
        CartItem::where('user_id', $request->user()->id)->delete();

        return $this->success($this->buildCartPayload($request->user()->id), 'Cart cleared.');
    }

    private function buildCartPayload(int $userId): array
    {
        $items = CartItem::with('product.category')
            ->where('user_id', $userId)
            ->get()
            ->map(function (CartItem $item) {
                $price = (float) ($item->product?->price ?? 0);
                $subtotal = round($price * $item->qty, 2);

                return [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'qty' => $item->qty,
                    'unit_price' => number_format($price, 2, '.', ''),
                    'subtotal' => number_format($subtotal, 2, '.', ''),
                    'product' => $item->product,
                ];
            });

        $totalAmount = $items->sum(fn (array $item) => (float) $item['subtotal']);
        $totalQty = $items->sum('qty');

        return [
            'items' => $items->values(),
            'total_qty' => $totalQty,
            'total_amount' => number_format($totalAmount, 2, '.', ''),
        ];
    }
}
