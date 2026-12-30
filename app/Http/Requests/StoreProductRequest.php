<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
{
    return true;
}

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
{
    return [

        'category_id' => 'required|exists:categories,id',

        'brand_id' => 'required|exists:brands,id',

        'name' => 'required|string|max:255',

        'price' => 'required|numeric|min:0',

        'discount_price' => 'nullable|numeric|min:0',

        'stock' => 'required|integer|min:0',

        'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',

        'short_description' => 'nullable|string',

        'description' => 'nullable|string',

        'specification' => 'nullable|string',

        'status' => 'required|boolean',

        'is_featured' => 'required|boolean',
    ];
}
public function messages(): array
{
    return [

        'category_id.required' => 'Please select a category.',

        'category_id.exists' => 'Selected category is invalid.',

        'brand_id.required' => 'Please select a brand.',

        'brand_id.exists' => 'Selected brand is invalid.',

        'name.required' => 'Product name is required.',
        'Code' => 'required|string|max:255',

        'price.required' => 'Product price is required.',

        'stock.required' => 'Stock is required.',

        'image.image' => 'Please upload a valid image.',

        'image.mimes' => 'Only JPG, JPEG, PNG and WEBP images are allowed.',

        'image.max' => 'Image size must not exceed 2MB.',
    ];
}
}
