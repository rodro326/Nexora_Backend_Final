<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\RefundRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    /**
     * =====================================================
     * ADMIN: VIEW ALL PAYMENTS
     * =====================================================
     *
     * GET /api/admin/payments
     */
    public function adminIndex(Request $request)
    {
        return $this->index($request);
    }


    /**
     * =====================================================
     * ADMIN: VIEW ALL PAYMENTS
     * =====================================================
     */
    public function index(Request $request)
    {
        $orders = Order::with('customer')
            ->latest()
            ->get();

        $payments = $orders->map(function ($order) {

            /*
            |--------------------------------------------------------------------------
            | Decode Notes
            |--------------------------------------------------------------------------
            */

            $notes = [];

            if (!empty($order->notes)) {

                $decoded = json_decode(
                    $order->notes,
                    true
                );

                if (is_array($decoded)) {
                    $notes = $decoded;
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Payment Method
            |--------------------------------------------------------------------------
            */

            $paymentMethod =
                $notes['payment_method']
                ?? $order->payment_method
                ?? 'unknown';


            /*
            |--------------------------------------------------------------------------
            | Transaction ID
            |--------------------------------------------------------------------------
            */

            $transactionId =
                $notes['transaction_id']
                ?? $notes['transactionId']
                ?? $order->transaction_id
                ?? 'PAY-' . $order->id;


            /*
            |--------------------------------------------------------------------------
            | Customer
            |--------------------------------------------------------------------------
            */

            $customer = $order->customer;


            /*
            |--------------------------------------------------------------------------
            | Payment
            |--------------------------------------------------------------------------
            */

            return [

                'id' =>
                    $order->id,

                'order_id' =>
                    $order->id,

                'order_number' =>
                    $order->order_number
                    ?? 'ORD-' . $order->id,

                'transaction_id' =>
                    $transactionId,

                'customer' => [

                    'id' =>
                        $customer?->id,

                    'name' =>
                        $customer?->name
                        ?? 'Unknown Customer',

                    'email' =>
                        $customer?->email
                        ?? null,
                ],

                'amount' =>
                    (float) (
                        $order->total_amount
                        ?? 0
                    ),

                'payment_method' =>
                    $paymentMethod,

                'payment_status' =>
                    $order->payment_status
                    ?? 'pending',

                'order_status' =>
                    $order->order_status
                    ?? 'pending',

                'created_at' =>
                    $order->created_at,

                'updated_at' =>
                    $order->updated_at,
            ];
        });


        return response()->json([

            'success' => true,

            'payments' =>
                $payments,

        ]);
    }


    /**
     * =====================================================
     * ADMIN: VIEW REFUND REQUESTS
     * =====================================================
     *
     * GET /api/admin/payments-refunds
     *
     * এখানে customer-এর সব refund request আসবে।
     *
     * pending
     * approved
     * rejected
     * completed
     */
    public function refunds(Request $request)
    {
        $refunds = RefundRequest::with([
            'order',
            'customer',
        ])
            ->latest()
            ->get();


        $refunds = $refunds->map(function ($refund) {

            return [

                'id' =>
                    $refund->id,

                'order_id' =>
                    $refund->order_id,

                'order_number' =>
                    $refund->order?->order_number
                    ?? 'ORD-' . $refund->order_id,

                'customer' => [

                    'id' =>
                        $refund->customer?->id,

                    'name' =>
                        $refund->customer?->name
                        ?? 'Unknown Customer',

                    'email' =>
                        $refund->customer?->email
                        ?? null,
                ],

                'original_amount' =>
                    (float) (
                        $refund->original_amount
                        ?? 0
                    ),

                'fine_percent' =>
                    (float) (
                        $refund->fine_percent
                        ?? 0
                    ),

                'fine_amount' =>
                    (float) (
                        $refund->fine_amount
                        ?? 0
                    ),

                'refund_amount' =>
                    (float) (
                        $refund->refund_amount
                        ?? 0
                    ),

                'reason' =>
                    $refund->reason,

                'description' =>
                    $refund->description,

                'status' =>
                    $refund->status,

                'admin_note' =>
                    $refund->admin_note,

                'reviewed_at' =>
                    $refund->reviewed_at,

                'created_at' =>
                    $refund->created_at,

                'updated_at' =>
                    $refund->updated_at,

            ];
        });


        return response()->json([

            'success' => true,

            'refunds' =>
                $refunds,

        ]);
    }


    /**
     * =====================================================
     * ADMIN: APPROVE REFUND REQUEST
     * =====================================================
     *
     * PATCH /api/admin/payments/{id}/approve
     * POST  /api/admin/payments/{id}/approve
     *
     * IMPORTANT:
     *
     * এখানে $id = refund_requests.id
     *
     * Approve করলে:
     *
     * refund_requests.status = approved
     *
     * কিন্তু order payment_status এখনই refunded হবে না।
     *
     * কারণ approve এবং actual refund দুইটা আলাদা step।
     */
    public function approveRefund(
        Request $request,
        $id
    ) {

        /*
        |--------------------------------------------------------------------------
        | Find Refund Request
        |--------------------------------------------------------------------------
        */

        $refundRequest = RefundRequest::with([
            'order',
            'customer',
        ])->find($id);


        if (!$refundRequest) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Refund request not found.',

            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Already Approved
        |--------------------------------------------------------------------------
        */

        if (
            $refundRequest->status ===
            'approved'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This refund request is already approved.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Already Completed
        |--------------------------------------------------------------------------
        */

        if (
            $refundRequest->status ===
            'completed'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This refund has already been completed.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Rejected
        |--------------------------------------------------------------------------
        */

        if (
            $refundRequest->status ===
            'rejected'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'A rejected refund request cannot be approved.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Only Pending Can Be Approved
        |--------------------------------------------------------------------------
        */

        if (
            $refundRequest->status !==
            'pending'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only pending refund requests can be approved.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Get Order
        |--------------------------------------------------------------------------
        */

        $order =
            $refundRequest->order;


        if (!$order) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Associated order not found.',

            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Order Payment Must Be Paid
        |--------------------------------------------------------------------------
        */

        if (
            $order->payment_status !==
            'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order payment is not currently marked as paid.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Admin Note
        |--------------------------------------------------------------------------
        */

        $validated =
            $request->validate([

                'admin_note' => [

                    'nullable',

                    'string',

                    'max:2000',

                ],

            ]);


        /*
        |--------------------------------------------------------------------------
        | Approve Request
        |--------------------------------------------------------------------------
        */

        $refundRequest->update([

            'status' =>
                'approved',

            'admin_note' =>
                $validated['admin_note']
                ?? $refundRequest->admin_note,

            'reviewed_at' =>
                now(),

        ]);


        /*
        |--------------------------------------------------------------------------
        | Refresh
        |--------------------------------------------------------------------------
        */

        $refundRequest->refresh();


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' => true,

            'message' =>
                'Refund request approved successfully.',

            'refund' => [

                'id' =>
                    $refundRequest->id,

                'order_id' =>
                    $refundRequest->order_id,

                'customer_id' =>
                    $refundRequest->customer_id,

                'original_amount' =>
                    (float)
                    $refundRequest->original_amount,

                'fine_percent' =>
                    (float)
                    $refundRequest->fine_percent,

                'fine_amount' =>
                    (float)
                    $refundRequest->fine_amount,

                'refund_amount' =>
                    (float)
                    $refundRequest->refund_amount,

                'reason' =>
                    $refundRequest->reason,

                'description' =>
                    $refundRequest->description,

                'status' =>
                    $refundRequest->status,

                'admin_note' =>
                    $refundRequest->admin_note,

                'reviewed_at' =>
                    $refundRequest->reviewed_at,

            ],

        ]);
    }


    /**
     * =====================================================
     * ADMIN: CONFIRM ONLINE PAYMENT
     * =====================================================
     *
     * PATCH /api/admin/payments/{id}/confirm
     * POST  /api/admin/payments/{id}/confirm
     */
    public function confirm(
        Request $request,
        $id
    ) {

        /*
        |--------------------------------------------------------------------------
        | Find Order
        |--------------------------------------------------------------------------
        */

        $order =
            Order::find($id);


        if (!$order) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Payment / Order not found.',

            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Already Paid
        |--------------------------------------------------------------------------
        */

        if (
            $order->payment_status ===
            'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Payment has already been confirmed.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Decode Notes
        |--------------------------------------------------------------------------
        */

        $notes = [];

        if (!empty($order->notes)) {

            $decoded =
                json_decode(
                    $order->notes,
                    true
                );

            if (is_array($decoded)) {

                $notes =
                    $decoded;
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Payment Method
        |--------------------------------------------------------------------------
        */

        $paymentMethod =
            $notes['payment_method']
            ?? $order->payment_method
            ?? 'unknown';


        /*
        |--------------------------------------------------------------------------
        | Only Online Payment
        |--------------------------------------------------------------------------
        */

        if (
            $paymentMethod !==
            'online'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only online payments can be confirmed from the payment module.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Confirm Payment
        |--------------------------------------------------------------------------
        */

        $order->update([

            'payment_status' =>
                'paid',

        ]);


        return response()->json([

            'success' => true,

            'message' =>
                'Payment confirmed successfully.',

            'payment' => [

                'id' =>
                    $order->id,

                'order_id' =>
                    $order->id,

                'order_number' =>
                    $order->order_number
                    ?? 'ORD-' . $order->id,

                'payment_method' =>
                    $paymentMethod,

                'payment_status' =>
                    $order->payment_status,

                'amount' =>
                    (float) (
                        $order->total_amount
                        ?? 0
                    ),

            ],

        ]);
    }


    /**
     * =====================================================
     * ADMIN: COMPLETE REFUND
     * =====================================================
     *
     * PATCH /api/admin/payments/{id}/refund
     * POST  /api/admin/payments/{id}/refund
     *
     * IMPORTANT:
     *
     * এখানে $id = refund_requests.id
     *
     * এই endpoint শুধু APPROVED refund কে
     * COMPLETED করবে।
     *
     * তারপর order.payment_status = refunded হবে।
     */
    public function refund(
        Request $request,
        $id
    ) {

        /*
        |--------------------------------------------------------------------------
        | Find Refund Request
        |--------------------------------------------------------------------------
        */

        $refundRequest =
            RefundRequest::with([
                'order',
                'customer',
            ])->find($id);


        if (!$refundRequest) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Refund request not found.',

            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Already Completed
        |--------------------------------------------------------------------------
        */

        if (
            $refundRequest->status ===
            'completed'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This refund has already been completed.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Must Be Approved First
        |--------------------------------------------------------------------------
        */

        if (
            $refundRequest->status !==
            'approved'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Refund request must be approved before completing the refund.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Get Order
        |--------------------------------------------------------------------------
        */

        $order =
            $refundRequest->order;


        if (!$order) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Associated order not found.',

            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Order Must Be Paid
        |--------------------------------------------------------------------------
        */

        if (
            $order->payment_status !==
            'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order payment is not currently marked as paid.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Admin Note
        |--------------------------------------------------------------------------
        */

        $validated =
            $request->validate([

                'admin_note' => [

                    'nullable',

                    'string',

                    'max:2000',

                ],

            ]);


        /*
        |--------------------------------------------------------------------------
        | Complete Refund Transaction
        |--------------------------------------------------------------------------
        */

        DB::transaction(function () use (
            $refundRequest,
            $order,
            $validated
        ) {

            /*
            |--------------------------------------------------------------------------
            | Refund Request Completed
            |--------------------------------------------------------------------------
            */

            $refundRequest->update([

                'status' =>
                    'completed',

                'admin_note' =>
                    $validated['admin_note']
                    ?? $refundRequest->admin_note,

                'reviewed_at' =>
                    now(),

            ]);


            /*
            |--------------------------------------------------------------------------
            | Order Payment Refunded
            |--------------------------------------------------------------------------
            */

            $order->update([

                'payment_status' =>
                    'refunded',

            ]);
        });


        /*
        |--------------------------------------------------------------------------
        | Refresh
        |--------------------------------------------------------------------------
        */

        $refundRequest->refresh();

        $order->refresh();


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' => true,

            'message' =>
                'Refund completed successfully.',

            'refund' => [

                'id' =>
                    $refundRequest->id,

                'order_id' =>
                    $refundRequest->order_id,

                'customer_id' =>
                    $refundRequest->customer_id,

                'original_amount' =>
                    (float)
                    $refundRequest->original_amount,

                'fine_percent' =>
                    (float)
                    $refundRequest->fine_percent,

                'fine_amount' =>
                    (float)
                    $refundRequest->fine_amount,

                'refund_amount' =>
                    (float)
                    $refundRequest->refund_amount,

                'reason' =>
                    $refundRequest->reason,

                'description' =>
                    $refundRequest->description,

                'status' =>
                    $refundRequest->status,

                'admin_note' =>
                    $refundRequest->admin_note,

                'reviewed_at' =>
                    $refundRequest->reviewed_at,

            ],

            'order' => [

                'id' =>
                    $order->id,

                'order_number' =>
                    $order->order_number,

                'payment_status' =>
                    $order->payment_status,

            ],

        ]);
    }
}