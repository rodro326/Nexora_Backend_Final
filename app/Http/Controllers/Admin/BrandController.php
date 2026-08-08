<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBrandRequest;
use App\Models\Brand;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class BrandController extends Controller
{
    public function index()
    {
        $brands = Brand::latest()->get();

        return view('admin.brand.index', compact('brands'));
    }

    public function create()
    {
        return view('admin.brand.create');
    }

    public function store(StoreBrandRequest $request)
    {
        $imageName = null;

        if ($request->hasFile('image')) {

            $image = $request->file('image');

            $imageName = time().'.'.$image->getClientOriginalExtension();

            $image->move(public_path('uploads/brands'), $imageName);
        }

        Brand::create([

            'name' => $request->name,

            'slug' => Str::slug($request->name),

            'description' => $request->description,

            'image' => $imageName,

            'status' => $request->status,

            'created_by' => auth()->id(),

        ]);

        return redirect()->route('brands.index')
            ->with('success', 'Brand Added Successfully.');
    }

    public function show(Brand $brand)
    {
        //
    }

    public function edit(Brand $brand)
    {
        return view('admin.brand.edit', compact('brand'));
    }

    public function update(StoreBrandRequest $request, Brand $brand)
    {
        $imageName = $brand->image;

        if ($request->hasFile('image')) {

            if ($brand->image && File::exists(public_path('uploads/brands/'.$brand->image))) {

                File::delete(public_path('uploads/brands/'.$brand->image));
            }

            $image = $request->file('image');

            $imageName = time().'.'.$image->getClientOriginalExtension();

            $image->move(public_path('uploads/brands'), $imageName);
        }

        $brand->update([

            'name' => $request->name,

            'slug' => Str::slug($request->name),

            'description' => $request->description,

            'image' => $imageName,

            'status' => $request->status,

        ]);

        return redirect()->route('brands.index')
            ->with('success', 'Brand Updated Successfully.');
    }

    public function destroy(Brand $brand)
    {
        if ($brand->image && File::exists(public_path('uploads/brands/'.$brand->image))) {

            File::delete(public_path('uploads/brands/'.$brand->image));
        }

        $brand->delete();

        return redirect()->route('brands.index')
            ->with('success', 'Brand Deleted Successfully.');
    }
}