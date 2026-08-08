<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Http\Requests\StoreCategoryRequest;
use Illuminate\Support\Str;

class CategoryController extends Controller
{

    // Get all categories
    public function index()
    {
        $categories = Category::latest()->paginate(10);

        return response()->json([
            'status' => true,
            'data' => $categories
        ]);
    }


    // Store category
    public function store(StoreCategoryRequest $request)
    {

        $category = Category::create([

            'name' => $request->name,

            'slug' => Str::slug($request->name),

            'description' => $request->description,

            'status' => $request->status,

            'created_by' => auth()->id(),

        ]);


        return response()->json([

            'status' => true,

            'message' => 'Category created successfully',

            'data' => $category

        ]);

    }



    // Show single category
    public function show(Category $category)
    {

        return response()->json([

            'status'=>true,

            'data'=>$category

        ]);

    }



    // Update category
    public function update(StoreCategoryRequest $request, Category $category)
    {


        $category->update([

            'name'=>$request->name,

            'slug'=>Str::slug($request->name),

            'description'=>$request->description,

            'status'=>$request->status,

        ]);


        return response()->json([

            'status'=>true,

            'message'=>'Category updated successfully',

            'data'=>$category

        ]);

    }



    // Delete category
    public function destroy(Category $category)
    {

        $category->delete();


        return response()->json([

            'status'=>true,

            'message'=>'Category deleted successfully'

        ]);

    }

}