<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCategoryRequest;
use App\Models\Category;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class CategoryController extends Controller
{
    /**
     * Display Category List
     */
    public function index()
    {
        $categories = Category::latest()->get();

        return view('admin.category.index', compact('categories'));
    }

    /**
     * Show Create Form
     */
    public function create()
    {
        return view('admin.category.create');
    }

    /**
     * Store Category
     */
    public function store(StoreCategoryRequest $request)
    {
        $imageName = null;

        if ($request->hasFile('image')) {

            $image = $request->file('image');

            $imageName = time().'.'.$image->getClientOriginalExtension();

            $image->move(public_path('uploads/categories'), $imageName);
        }

        Category::create([

            'name' => $request->name,

            'slug' => Str::slug($request->name),

            'description' => $request->description,

            'image' => $imageName,

            'status' => $request->status,

            'created_by' => auth()->id(),

        ]);

        return redirect()->route('categories.index')
            ->with('success', 'Category Added Successfully.');
    }

    /**
     * Show Category
     */
    public function show(Category $category)
    {
        return view('admin.category.show', compact('category'));
    }

    /**
     * Edit Category
     */
    public function edit(Category $category)
    {
        return view('admin.category.edit', compact('category'));
    }

    /**
     * Update Category
     */
    public function update(StoreCategoryRequest $request, Category $category)
    {
        $imageName = $category->image;

        if ($request->hasFile('image')) {

            if ($category->image && File::exists(public_path('uploads/categories/'.$category->image))) {

                File::delete(public_path('uploads/categories/'.$category->image));
            }

            $image = $request->file('image');

            $imageName = time().'.'.$image->getClientOriginalExtension();

            $image->move(public_path('uploads/categories'), $imageName);
        }

        $category->update([

            'name' => $request->name,

            'slug' => Str::slug($request->name),

            'description' => $request->description,

            'image' => $imageName,

            'status' => $request->status,

        ]);

        return redirect()->route('categories.index')
            ->with('success', 'Category Updated Successfully.');
    }

    /**
     * Delete Category
     */
    public function destroy(Category $category)
    {
        if ($category->image && File::exists(public_path('uploads/categories/'.$category->image))) {

            File::delete(public_path('uploads/categories/'.$category->image));
        }

        $category->delete();

        return redirect()->route('categories.index')
            ->with('success', 'Category Deleted Successfully.');
    }
}