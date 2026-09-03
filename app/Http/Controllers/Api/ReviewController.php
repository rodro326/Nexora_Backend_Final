<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    // Get public reviews
    public function index(Request $request)
    {
        $limit = (int) $request->get('limit', 6);

        if ($limit < 1) {
            $limit = 6;
        }

        if ($limit > 100) {
            $limit = 100;
        }

        $reviews = Review::with([
            'user:id,name',
            'product:id,name',
        ])
            ->latest()
            ->take($limit)
            ->get()
            ->map(function ($review) {
                return [
                    'id' => $review->id,
                    'rating' => (int) $review->rating,
                    'comment' => $review->comment,
                    'name' => $review->user?->name ?? 'Customer',
                    'product_name' => $review->product?->name ?? 'Product',
                    'created_at' => $review->created_at,
                ];
            });

        return response()->json([
            'success' => true,
            'reviews' => $reviews,
        ]);
    }

    // Store review
    public function store(Request $request)
    {
        $validated = $request->validate([
            'order_id' => [
                'required',
                'integer',
                'exists:orders,id',
            ],

            'product_id' => [
                'required',
                'integer',
                'exists:products,id',
            ],

            'rating' => [
                'required',
                'integer',
                'min:1',
                'max:5',
            ],

            'comment' => [
                'required',
                'string',
                'min:1',
                'max:1000',
            ],
        ]);

        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        $comment = trim($validated['comment']);

        if ($comment === '') {
            return response()->json([
                'success' => false,
                'message' => 'Please write your review.',
                'errors' => [
                    'comment' => [
                        'Please write your review.',
                    ],
                ],
            ], 422);
        }

        // Check order
        $order = Order::where('id', $validated['order_id'])
            ->where('customer_id', $user->id)
            ->where('order_status', 'completed')
            ->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'You can only review products from your completed orders.',
            ], 403);
        }

        // Check product
        $productExists = $order->items()
            ->where('product_id', $validated['product_id'])
            ->exists();

        if (!$productExists) {
            return response()->json([
                'success' => false,
                'message' => 'This product does not belong to this order.',
            ], 403);
        }

        // Check duplicate
        $alreadyReviewed = Review::where('user_id', $user->id)
            ->where('order_id', $order->id)
            ->where('product_id', $validated['product_id'])
            ->exists();

        if ($alreadyReviewed) {
            return response()->json([
                'success' => false,
                'message' => 'You have already reviewed this product.',
            ], 409);
        }

        // Create review
        $review = Review::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'product_id' => $validated['product_id'],
            'rating' => $validated['rating'],
            'comment' => $comment,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Review submitted successfully.',
            'review' => $review->load([
                'user',
                'product',
            ]),
        ], 201);
    }
}