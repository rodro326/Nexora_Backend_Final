<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RefundRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    /**
     * Display customer's active orders
     */
    public function index(Request $request)
    {
        $orders = Order::with([
            'items.product',
            'refundRequest',
        ])
            ->where('customer_id', $request->user()->id)
            ->where('order_status', '!=', 'cancelled')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'orders' => $orders,
        ]);
    }


    /**
     * Store a newly created order
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'items' => [
                'required',
                'array',
                'min:1',
            ],

            'items.*.product_id' => [
                'required',
                'integer',
                'exists:products,id',
            ],

            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
            ],

            'items.*.unit_price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'items.*.subtotal' => [
                'required',
                'numeric',
                'min:0',
            ],

            'total_amount' => [
                'required',
                'numeric',
                'min:0',
            ],

            'payment_method' => [
                'required',
                'in:cod,online',
            ],

            'payment_status' => [
                'required',
                'in:pending,paid,failed,refunded',
            ],

            'notes' => [
                'nullable',
                'string',
            ],
        ]);


        try {

            $order = DB::transaction(function () use (
                $validated,
                $request
            ) {

                /*
                |--------------------------------------------------------------------------
                | Generate unique order number
                |--------------------------------------------------------------------------
                */

                do {

                    $orderNumber =
                        'MOLLA-' .
                        strtoupper(
                            Str::random(8)
                        );

                } while (
                    Order::where(
                        'order_number',
                        $orderNumber
                    )->exists()
                );


                /*
                |--------------------------------------------------------------------------
                | Save payment method inside notes
                |--------------------------------------------------------------------------
                */

                $notes = [

                    'payment_method' =>
                        $validated['payment_method'],

                    'customer_notes' =>
                        $validated['notes'] ?? null,

                ];


                /*
                |--------------------------------------------------------------------------
                | Create Order
                |--------------------------------------------------------------------------
                */

                $order = Order::create([

                    'order_number' =>
                        $orderNumber,

                    'customer_id' =>
                        $request->user()->id,

                    'total_amount' =>
                        $validated['total_amount'],

                    'order_status' =>
                        'pending',

                    'payment_status' =>
                        $validated['payment_status'],

                    'notes' =>
                        json_encode($notes),

                ]);


                /*
                |--------------------------------------------------------------------------
                | Create Order Items
                |--------------------------------------------------------------------------
                */

                foreach (
                    $validated['items']
                    as $item
                ) {

                    OrderItem::create([

                        'order_id' =>
                            $order->id,

                        'product_id' =>
                            $item['product_id'],

                        'quantity' =>
                            $item['quantity'],

                        'unit_price' =>
                            $item['unit_price'],

                        'subtotal' =>
                            $item['subtotal'],

                    ]);
                }


                /*
                |--------------------------------------------------------------------------
                | Return Complete Order
                |--------------------------------------------------------------------------
                */

                return $order->load([

                    'customer',
                    'items.product',
                    'refundRequest',

                ]);
            });


            return response()->json([

                'success' => true,

                'message' =>
                    'Order created successfully.',

                'order' =>
                    $order,

            ], 201);


        } catch (\Throwable $e) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Failed to create order.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }


    /**
     * Display a specific customer order
     */
    public function show(
        Request $request,
        string $id
    ) {

        $order = Order::with([

            'customer',
            'items.product',
            'refundRequest',

        ])
            ->where(
                'customer_id',
                $request->user()->id
            )
            ->findOrFail($id);


        return response()->json([

            'success' => true,

            'order' =>
                $order,

        ]);
    }


    // =========================================================
    // ADMIN ORDERS
    // =========================================================

    /**
     * Display all active orders for admin panel
     */
    public function adminIndex(Request $request)
    {
        /*
        |--------------------------------------------------------------------------
        | Check Admin Role
        |--------------------------------------------------------------------------
        */

        if (
            $request->user()->role !== 'admin'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Unauthorized.',

            ], 403);
        }


        /*
        |--------------------------------------------------------------------------
        | Get Active Orders
        |--------------------------------------------------------------------------
        */

        $orders = Order::with([

            'customer',
            'items.product',
            'refundRequest',

        ])
            ->where(
                'order_status',
                '!=',
                'cancelled'
            )
            ->latest()
            ->get()
            ->map(function ($order) {

                /*
                |--------------------------------------------------------------------------
                | Decode Notes
                |--------------------------------------------------------------------------
                */

                $notes = [];

                if (
                    !empty($order->notes)
                ) {

                    $decodedNotes =
                        json_decode(
                            $order->notes,
                            true
                        );

                    if (
                        is_array(
                            $decodedNotes
                        )
                    ) {

                        $notes =
                            $decodedNotes;
                    }
                }


                /*
                |--------------------------------------------------------------------------
                | Return Admin Order Data
                |--------------------------------------------------------------------------
                */

                return [

                    'id' =>
                        $order->id,

                    'order_number' =>
                        $order->order_number,

                    'customer' => [

                        'id' =>
                            $order->customer?->id,

                        'name' =>
                            $order->customer?->name,

                        'email' =>
                            $order->customer?->email,

                    ],

                    'total_amount' =>
                        $order->total_amount,

                    'order_status' =>
                        $order->order_status,

                    'payment_status' =>
                        $order->payment_status,

                    'payment_method' =>
                        $notes['payment_method']
                        ?? null,

                    'notes' =>
                        $notes['customer_notes']
                        ?? null,

                    'created_at' =>
                        $order->created_at,

                    'updated_at' =>
                        $order->updated_at,

                    'items' =>
                        $order->items,

                    'refund_request' =>
                        $order->refundRequest,

                ];
            });


        return response()->json([

            'success' => true,

            'orders' =>
                $orders,

        ]);
    }


    // =========================================================
    // ADMIN PAYMENT
    // =========================================================

    /**
     * Admin: Confirm online payment received
     */
    public function confirmPayment(
        Request $request,
        string $id
    ) {

        /*
        |--------------------------------------------------------------------------
        | Check Admin Role
        |--------------------------------------------------------------------------
        */

        if (
            $request->user()->role !== 'admin'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Unauthorized.',

            ], 403);
        }


        /*
        |--------------------------------------------------------------------------
        | Find Order
        |--------------------------------------------------------------------------
        */

        $order =
            Order::findOrFail($id);


        /*
        |--------------------------------------------------------------------------
        | Get Payment Method
        |--------------------------------------------------------------------------
        */

        $notes = [];

        if (
            !empty($order->notes)
        ) {

            $decodedNotes =
                json_decode(
                    $order->notes,
                    true
                );

            if (
                is_array(
                    $decodedNotes
                )
            ) {

                $notes =
                    $decodedNotes;
            }
        }


        $paymentMethod =
            $notes['payment_method']
            ?? null;


        /*
        |--------------------------------------------------------------------------
        | Only Online Payment
        |--------------------------------------------------------------------------
        */

        if (
            $paymentMethod !== 'online'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only online payments can be confirmed from the payment module.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Check Already Paid
        |--------------------------------------------------------------------------
        */

        if (
            $order->payment_status === 'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Payment has already been confirmed.',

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


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' => true,

            'message' =>
                'Payment confirmed successfully.',

            'order' =>
                $order->load([

                    'customer',
                    'items.product',
                    'refundRequest',

                ]),

        ]);
    }


    // =========================================================
    // CUSTOMER ORDER UPDATE
    // =========================================================

    /**
     * Update customer order
     */
    public function update(
        Request $request,
        string $id
    ) {

        $order = Order::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);


        $validated = $request->validate([

            'order_status' => [

                'sometimes',

                'in:pending,confirmed,processing,assigned,completed,cancelled',

            ],

            'payment_status' => [

                'sometimes',

                'in:pending,paid,failed,refunded',

            ],

            'notes' => [

                'nullable',
                'string',

            ],

        ]);


        $order->update(
            $validated
        );


        return response()->json([

            'success' => true,

            'message' =>
                'Order updated successfully.',

            'order' =>
                $order->load([

                    'customer',
                    'items.product',
                    'refundRequest',

                ]),

        ]);
    }


    /**
     * Delete customer order
     */
    public function destroy(
        Request $request,
        string $id
    ) {

        $order = Order::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);


        $order->delete();


        return response()->json([

            'success' => true,

            'message' =>
                'Order deleted successfully.',

        ]);
    }


    // =========================================================
    // COD CANCELLATION
    // =========================================================

    /**
     * Cancel COD order.
     *
     * Policy:
     *
     * 0 - 30 minutes:
     *     Cancellation allowed with 0% fine.
     *
     * 30 minutes - 3 hours:
     *     Cancellation allowed with 10% fine.
     *
     * After 3 hours:
     *     Cancellation not allowed.
     */
    public function cancel(
        Request $request,
        string $id
    ) {

        $order = Order::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);


        /*
        |--------------------------------------------------------------------------
        | Get Payment Method
        |--------------------------------------------------------------------------
        */

        $notes = [];

        if (
            !empty($order->notes)
        ) {

            $decodedNotes =
                json_decode(
                    $order->notes,
                    true
                );

            if (
                is_array(
                    $decodedNotes
                )
            ) {

                $notes =
                    $decodedNotes;
            }
        }


        $paymentMethod =
            $notes['payment_method']
            ?? null;


        /*
        |--------------------------------------------------------------------------
        | Only COD Orders Can Be Cancelled
        |--------------------------------------------------------------------------
        */

        if (
            $paymentMethod !== 'cod'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only Cash on Delivery orders can be cancelled from this option.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Check Current Order Status
        |--------------------------------------------------------------------------
        */

        if (
            $order->order_status ===
            'cancelled'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order has already been cancelled.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate Elapsed Time
        |--------------------------------------------------------------------------
        */

        $elapsedSeconds =
            $order->created_at
                ->diffInSeconds(now());


        /*
        |--------------------------------------------------------------------------
        | More Than 3 Hours
        |--------------------------------------------------------------------------
        */

        if (
            $elapsedSeconds > 10800
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order is no longer eligible for cancellation. The 3-hour cancellation period has expired.',

                'eligible' =>
                    false,

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate Fine
        |--------------------------------------------------------------------------
        */

        $finePercent = 0;


        if (
            $elapsedSeconds <= 1800
        ) {

            $finePercent = 0;

        } else {

            $finePercent = 10;
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate Fine Amount
        |--------------------------------------------------------------------------
        */

        $originalAmount =
            (float)
            $order->total_amount;


        $fineAmount =
            round(
                $originalAmount *
                ($finePercent / 100),
                2
            );


        /*
        |--------------------------------------------------------------------------
        | Cancel Order
        |--------------------------------------------------------------------------
        */

        $order->update([

            'order_status' =>
                'cancelled',

        ]);


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' => true,

            'message' =>
                'Your COD order has been cancelled successfully.',

            'eligible' =>
                true,

            'fine_percent' =>
                $finePercent,

            'fine_amount' =>
                $fineAmount,

            'order' =>
                $order->load([

                    'customer',
                    'items.product',

                ]),

        ]);
    }


    // =========================================================
    // ONLINE REFUND
    // =========================================================

    /**
     * Apply for an online payment refund.
     *
     * Refund Policy:
     *
     * 0 - 30 minutes:
     *     0% fine.
     *
     * 30 minutes - 3 hours:
     *     10% fine.
     *
     * After 3 hours:
     *     Not eligible.
     */
    public function refund(
        Request $request,
        string $id
    ) {

        $order = Order::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);


        /*
        |--------------------------------------------------------------------------
        | Validate Refund Request
        |--------------------------------------------------------------------------
        */

        $validated =
            $request->validate([

                'reason' => [

                    'required',
                    'string',
                    'max:255',

                ],

                'description' => [

                    'nullable',
                    'string',
                    'max:2000',

                ],

            ]);


        /*
        |--------------------------------------------------------------------------
        | Get Payment Method
        |--------------------------------------------------------------------------
        */

        $notes = [];

        if (
            !empty($order->notes)
        ) {

            $decodedNotes =
                json_decode(
                    $order->notes,
                    true
                );

            if (
                is_array(
                    $decodedNotes
                )
            ) {

                $notes =
                    $decodedNotes;
            }
        }


        $paymentMethod =
            $notes['payment_method']
            ?? null;


        /*
        |--------------------------------------------------------------------------
        | Only Online Payment Can Request Refund
        |--------------------------------------------------------------------------
        */

        if (
            $paymentMethod !== 'online'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'COD orders are not eligible for refund requests.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Payment Must Be Paid
        |--------------------------------------------------------------------------
        */

        if (
            $order->payment_status !==
            'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only paid online orders can request a refund.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Check Existing Refund Request
        |--------------------------------------------------------------------------
        */

        $existingRefund =
            RefundRequest::where(
                'order_id',
                $order->id
            )->first();


        if (
            $existingRefund
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'A refund request already exists for this order.',

                'refund_request' =>
                    $existingRefund,

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Calculate Elapsed Time
        |--------------------------------------------------------------------------
        */

        $elapsedSeconds =
            $order->created_at
                ->diffInSeconds(now());


        /*
        |--------------------------------------------------------------------------
        | More Than 3 Hours = Not Eligible
        |--------------------------------------------------------------------------
        */

        if (
            $elapsedSeconds > 10800
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order is no longer eligible for a refund. The 3-hour refund period has expired.',

                'eligible' =>
                    false,

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Original Amount
        |--------------------------------------------------------------------------
        */

        $originalAmount =
            (float)
            $order->total_amount;


        /*
        |--------------------------------------------------------------------------
        | Calculate Fine
        |--------------------------------------------------------------------------
        */

        $finePercent = 0;


        if (
            $elapsedSeconds <= 1800
        ) {

            $finePercent = 0;

        } else {

            $finePercent = 10;
        }


        /*
        |--------------------------------------------------------------------------
        | Fine Amount
        |--------------------------------------------------------------------------
        */

        $fineAmount =
            round(
                $originalAmount *
                ($finePercent / 100),
                2
            );


        /*
        |--------------------------------------------------------------------------
        | Final Refund Amount
        |--------------------------------------------------------------------------
        */

        $refundAmount =
            round(
                $originalAmount -
                $fineAmount,
                2
            );


        /*
        |--------------------------------------------------------------------------
        | Create Refund Request
        |--------------------------------------------------------------------------
        */

        $refundRequest =
            RefundRequest::create([

                'order_id' =>
                    $order->id,

                'customer_id' =>
                    $request->user()->id,

                'original_amount' =>
                    $originalAmount,

                'fine_percent' =>
                    $finePercent,

                'fine_amount' =>
                    $fineAmount,

                'refund_amount' =>
                    $refundAmount,

                'reason' =>
                    $validated['reason'],

                'description' =>
                    $validated['description']
                    ?? null,

                'status' =>
                    'pending',

            ]);


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' => true,

            'message' =>
                'Refund request submitted successfully.',

            'refund_request' =>
                $refundRequest,

            'order' =>
                $order->load([

                    'customer',
                    'items.product',
                    'refundRequest',

                ]),

        ], 201);
    }
}