<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    /**
     * Display all products.
     */
    public function index(): JsonResponse
    {
        $products = Product::with(['category', 'brand'])
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Products fetched successfully.',
            'data' => $products,
        ], 200);
    }

    /**
     * Store a new product.
     */
    public function store(StoreProductRequest $request): JsonResponse
    {
        $imageName = null;

        if ($request->hasFile('image')) {
            $image = $request->file('image');

            $imageName = time() . '.' . $image->getClientOriginalExtension();

            $image->move(public_path('uploads/products'), $imageName);
        }

        // Get SKU from frontend
        $productCode = strtoupper(trim($request->input('SKU', '')));

        // Generate a unique code if SKU is empty
        if (empty($productCode)) {
            do {
                $productCode = 'NEXO-' . strtoupper(Str::random(8));
            } while (Product::where('Code', $productCode)->exists());
        }

        $product = Product::create([
            'category_id' => $request->category_id,
            'brand_id' => $request->brand_id,
            'name' => $request->name,
            'slug' => Str::slug($request->name),
            'Code' => $productCode,
            'price' => $request->price,
            'discount_price' => $request->discount_price,
            'stock' => $request->stock,
            'image' => $imageName,
            'short_description' => $request->short_description,
            'description' => $request->description,
            'specification' => $request->specification,
            'warranty' => $request->warranty,
            'status' => $request->status,
            'is_featured' => $request->is_featured,
            'created_by' => auth()->id(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Product created successfully.',
            'data' => $product,
        ], 201);
    }

    /**
     * Display a single product.
     */
    public function show(string $id): JsonResponse
    {
        $product = Product::with(['category', 'brand'])->find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Product fetched successfully.',
            'data' => $product,
        ], 200);
    }

    /**
     * Update an existing product.
     */
    public function update(StoreProductRequest $request, string $id): JsonResponse
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        }

        $imageName = $product->image;

        if ($request->hasFile('image')) {

            if (
                $product->image &&
                file_exists(public_path('uploads/products/' . $product->image))
            ) {
                unlink(public_path('uploads/products/' . $product->image));
            }

            $image = $request->file('image');

            $imageName = time() . '.' . $image->getClientOriginalExtension();

            $image->move(public_path('uploads/products'), $imageName);
        }

        // Get SKU from frontend.
        // Keep the existing code if SKU is empty.
        $productCode = strtoupper(
            trim($request->input('SKU', $product->Code ?? ''))
        );

        $product->update([
            'category_id' => $request->category_id,
            'brand_id' => $request->brand_id,
            'name' => $request->name,
            'slug' => Str::slug($request->name),
            'Code' => $productCode,
            'price' => $request->price,
            'discount_price' => $request->discount_price,
            'stock' => $request->stock,
            'image' => $imageName,
            'short_description' => $request->short_description,
            'description' => $request->description,
            'specification' => $request->specification,
            'warranty' => $request->warranty,
            'status' => $request->status,
            'is_featured' => $request->is_featured,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Product updated successfully.',
            'data' => $product->fresh(['category', 'brand']),
        ], 200);
    }

    /**
     * Get products by category.
     */
    public function categoryProducts(string $category): JsonResponse
    {
        $products = Product::with(['category', 'brand'])
            ->where('category_id', $category)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Category products fetched successfully.',
            'data' => $products,
        ], 200);
    }

    /**
     * Delete a product.
     */
    public function destroy(string $id): JsonResponse
    {
        $product = Product::find($id);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Product not found.',
            ], 404);
        }

        if (
            $product->image &&
            file_exists(public_path('uploads/products/' . $product->image))
        ) {
            unlink(public_path('uploads/products/' . $product->image));
        }

        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product deleted successfully.',
        ], 200);
    }
}
