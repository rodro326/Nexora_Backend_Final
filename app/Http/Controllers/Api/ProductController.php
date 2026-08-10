<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ProductController extends Controller

{
    /**
     * Display a listing of the resource.
     */
    /**
 * Display all products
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
     * Store a newly created resource in storage.
     */
    public function store(StoreProductRequest $request): JsonResponse
{
    $imageName = null;

    if ($request->hasFile('image')) {

        $image = $request->file('image');

        $imageName = time() . '.' . $image->getClientOriginalExtension();

        $image->move(public_path('uploads/products'), $imageName);

    }
    $product = Product::create([

    'category_id' => $request->category_id,

    'brand_id' => $request->brand_id,

    'name' => $request->name,

    'slug' => Str::slug($request->name),
    'sku' => strtoupper($request->sku),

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

    'created_by' => 1,

]);

    return response()->json([
    'success' => true,
    'message' => 'Product created successfully.',
    'data' => $product,
], 201);
}

    /**
     * Display the specified resource.
     */
    /**
 * Display a single product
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
     * Update the specified resource in storage.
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

    $product->update([
        'category_id' => $request->category_id,
        'brand_id' => $request->brand_id,
        'name' => $request->name,
        'slug' => Str::slug($request->name),

        'sku' => strtoupper($request->sku),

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
        'data' => $product,
    ], 200);
}

    /**
     * Remove the specified resource from storage.
     */
    
    /**
 * Get products by category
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
    public function destroy(string $id)
{
    $product = Product::find($id);

    if (!$product) {
        return response()->json([
            'success' => false,
            'message' => 'Product not found.'
        ], 404);
    }

    // Delete image if exists
    if ($product->image && file_exists(public_path('uploads/products/' . $product->image))) {
        unlink(public_path('uploads/products/' . $product->image));
    }

    $product->delete();

    return response()->json([
        'success' => true,
        'message' => 'Product deleted successfully.'
    ], 200);
}
}
