<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Models\Category;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class CategoryController extends Controller
{ /**
 * Display all categories
 */
public function index(): JsonResponse
{
    $categories = Category::latest()->get();

    return response()->json([
        'success' => true,
        'message' => 'Categories fetched successfully.',
        'data' => $categories,
    ], 200);
}/**
 * Store a newly created category
 */
public function store(StoreCategoryRequest $request): JsonResponse
{
    $imageName = null;

    if ($request->hasFile('image')) {

        $image = $request->file('image');

        $imageName = time() . '.' . $image->getClientOriginalExtension();

        $image->move(public_path('uploads/categories'), $imageName);
    }    $category = Category::create([

        'name' => $request->name,

        'slug' => Str::slug($request->name),

        'description' => $request->description,

        'image' => $imageName,

        'status' => $request->status,

        'created_by' => auth()->id(),

    ]);

    return response()->json([

        'success' => true,

        'message' => 'Category created successfully.',

        'data' => $category,

    ], 201);
}/**
 * Display the specified category
 */
public function show(string $id): JsonResponse
{
    $category = Category::find($id);

    if (!$category) {

        return response()->json([
            'success' => false,
            'message' => 'Category not found.',
        ], 404);
    }

    return response()->json([
        'success' => true,
        'data' => $category,
    ], 200);
}/**
 * Update the specified category
 */
public function update(StoreCategoryRequest $request, string $id): JsonResponse
{
    $category = Category::find($id);

    if (!$category) {

        return response()->json([
            'success' => false,
            'message' => 'Category not found.',
        ], 404);
    }

    $imageName = $category->image;

    if ($request->hasFile('image')) {

        if ($category->image && File::exists(public_path('uploads/categories/' . $category->image))) {

            File::delete(public_path('uploads/categories/' . $category->image));
        }

        $image = $request->file('image');

        $imageName = time() . '.' . $image->getClientOriginalExtension();

        $image->move(public_path('uploads/categories'), $imageName);
    }

    $category->update([

        'name' => $request->name,

        'slug' => Str::slug($request->name),

        'description' => $request->description,

        'image' => $imageName,

        'status' => $request->status,

    ]);

    return response()->json([

        'success' => true,

        'message' => 'Category updated successfully.',

        'data' => $category,

    ], 200);
}/**
 * Delete the specified category
 */
public function destroy(string $id): JsonResponse
{
    $category = Category::find($id);

    if (!$category) {

        return response()->json([
            'success' => false,
            'message' => 'Category not found.',
        ], 404);
    }

    if ($category->image && File::exists(public_path('uploads/categories/' . $category->image))) {

        File::delete(public_path('uploads/categories/' . $category->image));
    }

    $category->delete();

    return response()->json([
        'success' => true,
        'message' => 'Category deleted successfully.',
    ], 200);
}}