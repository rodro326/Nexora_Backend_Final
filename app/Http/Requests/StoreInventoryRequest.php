<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreInventoryRequest extends FormRequest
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

            'product_id' => 'required|exists:products,id',

            'current_stock' => 'required|integer|min:0',

            'minimum_stock' => 'required|integer|min:0',

            'maximum_stock' => 'nullable|integer|min:0',

            'status' => 'required|boolean',

        ];
    }

    /**
     * Custom Validation Messages
     */
    public function messages(): array
    {
        return [

            'product_id.required' => 'Please select a product.',
            'product_id.exists' => 'Selected product does not exist.',

            'current_stock.required' => 'Current stock is required.',
            'current_stock.integer' => 'Current stock must be a number.',

            'minimum_stock.required' => 'Minimum stock is required.',
            'minimum_stock.integer' => 'Minimum stock must be a number.',

            'maximum_stock.integer' => 'Maximum stock must be a number.',

            'status.required' => 'Please select a status.',

        ];
    }
}