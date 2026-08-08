<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Validation Rules
     */
    public function rules(): array
    {
        return [

            'name' => 'required|string|max:100',

            'description' => 'nullable|string',

            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',

            'status' => 'required|boolean',

        ];
    }

    /**
     * Custom Validation Messages
     */
    public function messages(): array
    {
        return [

            'name.required' => 'Category name is required.',

            'name.max' => 'Category name cannot exceed 100 characters.',

            'image.image' => 'Please upload a valid image.',

            'image.mimes' => 'Image must be JPG, JPEG, PNG or WEBP.',

            'image.max' => 'Image size must be less than 2MB.',

            'status.required' => 'Please select a status.',

        ];
    }
}