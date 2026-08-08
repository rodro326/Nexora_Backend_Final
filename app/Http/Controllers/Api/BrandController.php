<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBrandRequest;
use App\Models\Brand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BrandController extends Controller
{ /**
 * Display all brands
 */
public function index(): JsonResponse
{
    $brands = Brand::latest()->get();

    return response()->json([
        'success' => true,
        'message' => 'Brands fetched successfully.',
        'data' => $brands,
    ], 200);
}/**
 * Store a newly created brand
 */
public function store(StoreBrandRequest $request): JsonResponse
{
    $imageName = null;

    if ($request->hasFile('image')) {

        $image = $request->file('image');

        $imageName = time() . '.' . $image->getClientOriginalExtension();

        $image->move(public_path('uploads/brands'), $imageName);
    }    $brand = Brand::create([

        'name' => $request->name,

        'slug' => Str::slug($request->name),

        'description' => $request->description,

        'image' => $imageName,

        'status' => $request->status,

        'created_by' => auth()->id(),

    ]);

    return response()->json([

        'success' => true,

        'message' => 'Brand created successfully.',

        'data' => $brand,

    ], 201);
}/**
 * Display the specified brand
 */
public function show(string $id): JsonResponse
{
    $brand = Brand::find($id);

    if (!$brand) {

        return response()->json([
            'success' => false,
            'message' => 'Brand not found.',
        ], 404);
    }

    return response()->json([
        'success' => true,
        'data' => $brand,
    ], 200);
}/**
 * Update the specified brand
 */
public function update(StoreBrandRequest $request, string $id): JsonResponse
{
    $brand = Brand::find($id);

    if (!$brand) {

        return response()->json([
            'success' => false,
            'message' => 'Brand not found.',
        ], 404);
    }

    $imageName = $brand->image;

    if ($request->hasFile('image')) {

        if ($brand->image && File::exists(public_path('uploads/brands/' . $brand->image))) {

            File::delete(public_path('uploads/brands/' . $brand->image));
        }

        $image = $request->file('image');

        $imageName = time() . '.' . $image->getClientOriginalExtension();

        $image->move(public_path('uploads/brands'), $imageName);
    }

    $brand->update([

        'name' => $request->name,

        'slug' => Str::slug($request->name),

        'description' => $request->description,

        'image' => $imageName,

        'status' => $request->status,

    ]);

    return response()->json([

        'success' => true,

        'message' => 'Brand updated successfully.',

        'data' => $brand,

    ], 200);
}/**
 * Delete the specified brand
 */
public function destroy(string $id): JsonResponse
{
    $brand = Brand::find($id);

    if (!$brand) {

        return response()->json([
            'success' => false,
            'message' => 'Brand not found.',
        ], 404);
    }

    if ($brand->image && File::exists(public_path('uploads/brands/' . $brand->image))) {

        File::delete(public_path('uploads/brands/' . $brand->image));
    }

    $brand->delete();

    return response()->json([
        'success' => true,
        'message' => 'Brand deleted successfully.',
    ], 200);
}}