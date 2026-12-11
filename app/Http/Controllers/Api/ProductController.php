<?php

namespace App\Http\Controllers\Api;

use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Product::query()->with('category');

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->filled('min_price')) {
            $query->where('price', '>=', (float) $request->input('min_price'));
        }

        if ($request->filled('max_price')) {
            $query->where('price', '<=', (float) $request->input('max_price'));
        }

        if ($request->boolean('in_stock')) {
            $query->where('qty', '>', 0);
        }

        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        match ($request->input('sort')) {
            'price_asc' => $query->orderBy('price', 'asc'),
            'price_desc' => $query->orderBy('price', 'desc'),
            'name_asc' => $query->orderBy('name', 'asc'),
            default => $query->latest(),
        };

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return $this->success($query->paginate($perPage), 'Products retrieved successfully.');
    }

    public function show(Product $product): JsonResponse
    {
        $product->load('category');

        return $this->success($product, 'Product retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateProduct($request);

        $product = Product::create([
            'category_id' => $validated['category_id'],
            'name' => $validated['name'],
            'slug' => $this->makeUniqueSlug(Product::class, $validated['name']),
            'sku' => $validated['sku'] ?? strtoupper(Str::random(3).'-'.Str::slug($validated['name']).'-'.rand(100, 999)),
            'description' => $validated['description'] ?? null,
            'price' => $validated['price'],
            'qty' => $validated['qty'],
            'image' => $this->resolveImageInput($request, 'products'),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return $this->success($product->load('category'), 'Product created successfully.', 201);
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $validated = $this->validateProduct($request, $product->id);

        if (isset($validated['name']) && $validated['name'] !== $product->name) {
            $validated['slug'] = $this->makeUniqueSlug(Product::class, $validated['name'], $product->id);
        }

        $validated['image'] = $this->resolveImageInput($request, 'products', $product->image);

        $product->update($validated);

        return $this->success($product->fresh()->load('category'), 'Product updated successfully.');
    }

    public function destroy(Product $product): JsonResponse
    {
        $this->deleteLocalImage($product->image);
        $product->delete();

        return $this->success(null, 'Product deleted successfully.');
    }

    private function validateProduct(Request $request, ?int $productId = null): array
    {
        if ($request->has('is_active') && is_string($request->input('is_active'))) {
            $parsed = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $request->merge(['is_active' => $parsed]);
            }
        }

        $isCreate = $productId === null;

        return $request->validate([
            'category_id' => [$isCreate ? 'required' : 'sometimes', 'integer', 'exists:categories,id'],
            'name' => [$isCreate ? 'required' : 'sometimes', 'string', 'max:255'],
            'sku' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('products', 'sku')->ignore($productId),
            ],
            'description' => ['nullable', 'string'],
            'price' => [$isCreate ? 'required' : 'sometimes', 'numeric', 'min:0'],
            'qty' => [$isCreate ? 'required' : 'sometimes', 'integer', 'min:0'],
            'image' => $request->hasFile('image')
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']
                : ['nullable', 'string', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
