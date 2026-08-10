<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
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

            'order_status' => 'required|in:pending,confirmed,processing,assigned,completed,cancelled',

            'payment_status' => 'required|in:pending,paid,failed,refunded',

            'notes' => 'nullable|string|max:1000',

        ];
    }

    /**
     * Custom Messages
     */
    public function messages(): array
    {
        return [

            'order_status.required' => 'Order status is required.',

            'payment_status.required' => 'Payment status is required.',

        ];
    }
}