<?php

namespace App\Http\Controllers\Api;

use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = Category::query()->withCount('products');

        if ($request->filled('search')) {
            $search = $request->string('search');
            $query->where('name', 'like', "%{$search}%");
        }

        if ($request->has('active')) {
            $query->where('is_active', $request->boolean('active'));
        }

        $query->latest();

        if ($request->boolean('all')) {
            return $this->success($query->get(), 'Categories retrieved successfully.');
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        return $this->success($query->paginate($perPage), 'Categories retrieved successfully.');
    }

    public function show(Category $category): JsonResponse
    {
        $category->load(['products' => fn ($q) => $q->latest()]);

        return $this->success($category, 'Category retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateCategory($request);

        $category = Category::create([
            'name' => $validated['name'],
            'slug' => $this->makeUniqueSlug(Category::class, $validated['name']),
            'description' => $validated['description'] ?? null,
            'image' => $this->resolveImageInput($request, 'categories'),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return $this->success($category, 'Category created successfully.', 201);
    }

    public function update(Request $request, Category $category): JsonResponse
    {
        $validated = $this->validateCategory($request, $category->id);

        if (isset($validated['name']) && $validated['name'] !== $category->name) {
            $validated['slug'] = $this->makeUniqueSlug(Category::class, $validated['name'], $category->id);
        }

        $validated['image'] = $this->resolveImageInput($request, 'categories', $category->image);

        $category->update($validated);

        return $this->success($category->fresh(), 'Category updated successfully.');
    }

    public function destroy(Category $category): JsonResponse
    {
        $this->deleteLocalImage($category->image);
        $category->delete();

        return $this->success(null, 'Category deleted successfully.');
    }

    private function validateCategory(Request $request, ?int $categoryId = null): array
    {
        if ($request->has('is_active') && is_string($request->input('is_active'))) {
            $parsed = filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($parsed !== null) {
                $request->merge(['is_active' => $parsed]);
            }
        }

        $isCreate = $categoryId === null;

        return $request->validate([
            'name' => [
                $isCreate ? 'required' : 'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('categories', 'name')->ignore($categoryId),
            ],
            'description' => ['nullable', 'string'],
            'image' => $request->hasFile('image')
                ? ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048']
                : ['nullable', 'string', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
