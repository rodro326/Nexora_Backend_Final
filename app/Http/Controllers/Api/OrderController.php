<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;

use App\Models\OrderItem;
use App\Models\RefundRequest;
use App\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | CUSTOMER ORDERS
    |--------------------------------------------------------------------------
    */

    /**
     * Display customer's active orders.
     */
    public function index(Request $request)
    {
        $orders = Order::with([
            'items.product',
            'refundRequest',
            'technician',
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
     * Store a newly created order.
     */
    public function store(Request $request)
{
    $validated = $request->validate([

        /*
        |--------------------------------------------------------------------------
        | Items
        |--------------------------------------------------------------------------
        */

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

        /*
        |--------------------------------------------------------------------------
        | Order Total
        |--------------------------------------------------------------------------
        */

        'total_amount' => [
            'required',
            'numeric',
            'min:0',
        ],

        /*
        |--------------------------------------------------------------------------
        | Payment
        |--------------------------------------------------------------------------
        */

        'payment_method' => [
            'required',
            'in:cod,online',
        ],

        'payment_status' => [
            'required',
            'in:pending,paid,failed,refunded',
        ],

        /*
        |--------------------------------------------------------------------------
        | Delivery
        |--------------------------------------------------------------------------
        */

        'phone' => [
            'required',
            'string',
            'min:10',
        ],

        'address' => [
            'required',
            'string',
        ],

        'delivery_location' => [
            'nullable',
            'string',
        ],

        /*
        |--------------------------------------------------------------------------
        | Notes
        |--------------------------------------------------------------------------
        */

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
            | Generate Unique Order Number
            |--------------------------------------------------------------------------
            */

            do {

                $orderNumber =
                    'MOLLA-' .
                    strtoupper(Str::random(8));

            } while (
                Order::where(
                    'order_number',
                    $orderNumber
                )->exists()
            );

            /*
            |--------------------------------------------------------------------------
            | Store Delivery / Payment Information
            |--------------------------------------------------------------------------
            */

            $notes = [
                'payment_method' =>
                    $validated['payment_method'],

                'customer_notes' =>
                    $validated['notes'] ?? null,

                'phone' =>
                    $validated['phone'],

                'address' =>
                    $validated['address'],

                'delivery_location' =>
                    $validated['delivery_location'] ?? null,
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
                    json_encode(
                        $notes,
                        JSON_UNESCAPED_UNICODE
                    ),
            ]);

            /*
            |--------------------------------------------------------------------------
            | Create Order Items + Deduct Product Stock
            |--------------------------------------------------------------------------
            */

            foreach ($validated['items'] as $item) {

                /*
                |--------------------------------------------------------------------------
                | Get Product With Row Lock
                |--------------------------------------------------------------------------
                */

                $product = Product::where(
                    'id',
                    $item['product_id']
                )
                    ->lockForUpdate()
                    ->first();

                /*
                |--------------------------------------------------------------------------
                | Product Not Found
                |--------------------------------------------------------------------------
                */

                if (!$product) {

                    throw new \Exception(
                        "Product #{$item['product_id']} not found."
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Check Available Stock
                |--------------------------------------------------------------------------
                */

                if (
                    $product->stock <
                    $item['quantity']
                ) {

                    throw new \Exception(
                        "Insufficient stock for {$product->name}. " .
                        "Available: {$product->stock}, " .
                        "Requested: {$item['quantity']}."
                    );
                }

                /*
                |--------------------------------------------------------------------------
                | Create Order Item
                |--------------------------------------------------------------------------
                */

                OrderItem::create([

                    'order_id' =>
                        $order->id,

                    'product_id' =>
                        $product->id,

                    'quantity' =>
                        $item['quantity'],

                    'unit_price' =>
                        $item['unit_price'],

                    'subtotal' =>
                        $item['subtotal'],
                ]);

                /*
                |--------------------------------------------------------------------------
                | Deduct Product Stock
                |--------------------------------------------------------------------------
                */

                $product->decrement(
                    'stock',
                    $item['quantity']
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Return Order With Relationships
            |--------------------------------------------------------------------------
            */

            return $order->load([
                'customer',
                'items.product',
                'refundRequest',
                'technician',
            ]);
        });

        /*
        |--------------------------------------------------------------------------
        | Success Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' => true,

            'message' =>
                'Order created successfully.',

            'order' =>
                $order,

        ], 201);

    } catch (\Throwable $e) {

        /*
        |--------------------------------------------------------------------------
        | Error Response
        |--------------------------------------------------------------------------
        */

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
     * Display specific customer order.
     */
    public function show(
        Request $request,
        string $id
    ) {
        $order = Order::with([
            'customer',
            'items.product',
            'refundRequest',
            'technician',
        ])
            ->where(
                'customer_id',
                $request->user()->id
            )
            ->findOrFail($id);

        return response()->json([
            'success' => true,
            'order' => $order,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN ORDERS
    |--------------------------------------------------------------------------
    */

    /**
     * Admin: Display all active orders.
     */
    public function adminIndex(Request $request)
    {
        if (!$this->isAdmin($request)) {
            return $this->unauthorizedResponse();
        }

        $orders = Order::with([
            'customer',
            'items.product',
            'refundRequest',
            'technician',
        ])
            ->where(
                'order_status',
                '!=',
                'cancelled'
            )
            ->latest()
            ->get()
            ->map(function ($order) {
                return $this->formatAdminOrder($order);
            });

        return response()->json([
            'success' => true,
            'orders' => $orders,
        ]);
    }

    /**
     * Admin: Display specific order.
     */
    public function adminShow(
        Request $request,
        string $id
    ) {
        if (!$this->isAdmin($request)) {
            return $this->unauthorizedResponse();
        }

        $order = Order::with([
            'customer',
            'items.product',
            'refundRequest',
            'technician',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'order' => $this->formatAdminOrder($order),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN TECHNICIAN ASSIGNMENT
    |--------------------------------------------------------------------------
    */

    /**
     * Admin: Assign technician to order.
     */
    public function assignTechnician(
        Request $request,
        string $id
    ) {
        if (!$this->isAdmin($request)) {
            return $this->unauthorizedResponse();
        }

        $validated = $request->validate([
            'technician_id' => [
                'required',
                'integer',
                'exists:technicians,id',
            ],
        ]);

        $order = Order::findOrFail($id);

        $technician = Technician::find(
            $validated['technician_id']
        );

        if (
            !$technician ||
            $technician->status !== 'active'
        ) {
            return response()->json([
                'success' => false,
                'message' =>
                    'Selected technician is not active.',
            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Assign Technician
        |--------------------------------------------------------------------------
        */

        $order->update([
            'technician_id' =>
                $technician->id,

            'order_status' =>
                'assigned',
        ]);

        return response()->json([

            'success' => true,

            'message' =>
                'Technician assigned successfully.',

            'order' =>
                $order->load([
                    'customer',
                    'items.product',
                    'refundRequest',
                    'technician',
                ]),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TECHNICIAN ASSIGNMENTS
    |--------------------------------------------------------------------------
    */

    /**
     * Display orders assigned to logged-in technician.
     */
    public function technicianAssignments(
        Request $request
    ) {
        $technician =
            $this->getLoggedInTechnician($request);

        if (!$technician) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Technician profile not found.',

                'assignments' => [],

            ], 404);
        }

        if (
            $technician->status !== 'active'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Your technician account is not active.',

                'assignments' => [],

            ], 403);
        }

        $orders = Order::with([
            'customer',
            'items.product',
            'technician',
        ])
            ->where(
                'technician_id',
                $technician->id
            )
            ->where(
                'order_status',
                '!=',
                'cancelled'
            )
            ->latest()
            ->get()
            ->map(function ($order) {

                return $this->formatTechnicianOrder(
                    $order
                );
            });

        /*
        |--------------------------------------------------------------------------
        | Statistics
        |--------------------------------------------------------------------------
        */

        $total =
            $orders->count();

        $pending =
            $orders->where(
                'order_status',
                'assigned'
            )->count();

        $started =
            $orders->where(
                'order_status',
                'started'
            )->count();

        $inProgress =
            $orders->where(
                'order_status',
                'processing'
            )->count();

        $completed =
            $orders->where(
                'order_status',
                'completed'
            )->count();

        return response()->json([

            'success' => true,

            'technician' => [
                'id' =>
                    $technician->id,

                'name' =>
                    $technician->name,

                'email' =>
                    $technician->email,

                'phone' =>
                    $technician->phone,

                'specialization' =>
                    $technician->specialization,

                'status' =>
                    $technician->status,

                'picture' =>
                    $technician->picture,
            ],

            'statistics' => [

                'total' =>
                    $total,

                'pending' =>
                    $pending,

                'started' =>
                    $started,

                'in_progress' =>
                    $inProgress,

                'completed' =>
                    $completed,
            ],

            'assignments' =>
                $orders,

        ]);
    }

    /**
     * Technician: Display specific assigned order.
     */
    public function technicianShow(
        Request $request,
        string $id
    ) {
        $technician =
            $this->getLoggedInTechnician($request);

        if (!$technician) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Technician profile not found.',

            ], 404);
        }

        if (
            $technician->status !== 'active'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Your technician account is not active.',

            ], 403);
        }

        $order = Order::with([
            'customer',
            'items.product',
            'refundRequest',
            'technician',
        ])
            ->where(
                'technician_id',
                $technician->id
            )
            ->findOrFail($id);

        return response()->json([

            'success' => true,

            'order' =>
                $this->formatTechnicianOrder(
                    $order,
                    true
                ),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TECHNICIAN ORDER WORKFLOW
    |--------------------------------------------------------------------------
    */

    /**
     * Technician: Update order status.
     *
     * Workflow:
     *
     * assigned
     *     ↓
     * started
     *     ↓
     * processing
     *     ↓
     * completed
     */
    public function technicianUpdateStatus(
        Request $request,
        string $id
    ) {
        $technician =
            $this->getLoggedInTechnician($request);

        if (!$technician) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Technician profile not found.',

            ], 404);
        }

        if (
            $technician->status !== 'active'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Your technician account is not active.',

            ], 403);
        }

        $validated = $request->validate([

            'status' => [

                'required',

                'in:assigned,started,processing,completed',

            ],

        ]);

        $order = Order::where(
            'technician_id',
            $technician->id
        )->findOrFail($id);

        $currentStatus =
            $order->order_status;

        $newStatus =
            $validated['status'];

        $workflow = [

            'assigned' =>
                0,

            'started' =>
                1,

            'processing' =>
                2,

            'completed' =>
                3,
        ];

        /*
        |--------------------------------------------------------------------------
        | Completed Cannot Go Back
        |--------------------------------------------------------------------------
        */

        if (
            $currentStatus === 'completed' &&
            $newStatus !== 'completed'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'A completed order cannot be moved back.',

                'current_status' =>
                    $currentStatus,

                'requested_status' =>
                    $newStatus,

            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Prevent Backward Workflow
        |--------------------------------------------------------------------------
        */

        if (
            isset($workflow[$currentStatus]) &&
            isset($workflow[$newStatus]) &&
            $workflow[$newStatus]
                <
            $workflow[$currentStatus]
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Order status cannot move backward.',

                'current_status' =>
                    $currentStatus,

                'requested_status' =>
                    $newStatus,

            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Update Status
        |--------------------------------------------------------------------------
        */

        $order->update([
            'order_status' =>
                $newStatus,
        ]);

        $order->load([
            'customer',
            'items.product',
            'refundRequest',
            'technician',
        ]);

        return response()->json([

            'success' => true,

            'message' =>
                'Order status updated successfully.',

            'status' =>
                $newStatus,

            'order' =>
                $order,

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | TECHNICIAN RECEIVED TASK
    |--------------------------------------------------------------------------
    */

    /**
     * Technician: Confirm task received.
     */
    public function technicianReceivedTask(
        Request $request,
        string $id
    ) {
        $technician =
            $this->getLoggedInTechnician($request);

        if (!$technician) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Technician profile not found.',

            ], 404);
        }

        if (
            $technician->status !== 'active'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Your technician account is not active.',

            ], 403);
        }

        $order = Order::where(
            'technician_id',
            $technician->id
        )->findOrFail($id);

        /*
        |--------------------------------------------------------------------------
        | Already Received
        |--------------------------------------------------------------------------
        */

        if ($order->technician_received) {

            return response()->json([

                'success' => false,

                'message' =>
                    'You have already received this task.',

                'order' =>
                    $order->load([
                        'customer',
                        'items.product',
                        'refundRequest',
                        'technician',
                    ]),

            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Mark Received
        |--------------------------------------------------------------------------
        */

        $order->update([

            'technician_received' =>
                true,

            'technician_received_at' =>
                now(),

        ]);

        $order->load([
            'customer',
            'items.product',
            'refundRequest',
            'technician',
        ]);

        return response()->json([

            'success' => true,

            'message' =>
                'Task received successfully.',

            'technician_received' =>
                true,

            'technician_received_at' =>
                $order->technician_received_at,

            'order' =>
                $order,

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN PAYMENT
    |--------------------------------------------------------------------------
    */

    /**
     * Admin: Confirm online payment.
     */
    public function confirmPayment(
        Request $request,
        string $id
    ) {
        if (!$this->isAdmin($request)) {
            return $this->unauthorizedResponse();
        }

        $order =
            Order::findOrFail($id);

        $notes =
            $this->decodeNotes(
                $order->notes
            );

        $paymentMethod =
            $notes['payment_method']
            ?? null;

        if (
            $paymentMethod !== 'online'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only online payments can be confirmed from the payment module.',

            ], 422);
        }

        if (
            $order->payment_status === 'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Payment has already been confirmed.',

            ], 422);
        }

        $order->update([

            'payment_status' =>
                'paid',

        ]);

        return response()->json([

            'success' => true,

            'message' =>
                'Payment confirmed successfully.',

            'order' =>
                $order->load([
                    'customer',
                    'items.product',
                    'refundRequest',
                    'technician',
                ]),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CUSTOMER ORDER UPDATE
    |--------------------------------------------------------------------------
    */

    /**
     * Customer can only update customer notes.
     *
     * Important:
     * Customer cannot manually change order/payment status.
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

            'notes' => [
                'nullable',
                'string',
            ],

        ]);

        /*
        |--------------------------------------------------------------------------
        | Preserve Existing Notes JSON
        |--------------------------------------------------------------------------
        */

        $notes =
            $this->decodeNotes(
                $order->notes
            );

        $notes['customer_notes'] =
            $validated['notes'] ?? null;

        $order->update([

            'notes' =>
                json_encode(
                    $notes,
                    JSON_UNESCAPED_UNICODE
                ),

        ]);

        return response()->json([

            'success' => true,

            'message' =>
                'Order updated successfully.',

            'order' =>
                $order->load([
                    'customer',
                    'items.product',
                    'refundRequest',
                    'technician',
                ]),

        ]);
    }

    /**
     * Delete customer order.
     */
    public function destroy(
        Request $request,
        string $id
    ) {
        $order = Order::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);

        /*
        |--------------------------------------------------------------------------
        | Prevent deleting active order
        |--------------------------------------------------------------------------
        */

        if (
            !in_array(
                $order->order_status,
                [
                    'pending',
                    'cancelled',
                ]
            )
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order cannot be deleted at its current status.',

            ], 422);
        }

        $order->delete();

        return response()->json([

            'success' => true,

            'message' =>
                'Order deleted successfully.',

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | COD CANCELLATION
    |--------------------------------------------------------------------------
    */

    /**
     * Cancel COD order.
     *
     * Policy:
     *
     * 0 - 30 minutes
     *     0% fine
     *
     * 30 minutes - 3 hours
     *     10% fine
     *
     * After 3 hours
     *     Not allowed
     */
    public function cancel(
        Request $request,
        string $id
    ) {
        $order = Order::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);

        $notes =
            $this->decodeNotes(
                $order->notes
            );

        $paymentMethod =
            $notes['payment_method']
            ?? null;

        /*
        |--------------------------------------------------------------------------
        | Only COD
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
        | Already Cancelled
        |--------------------------------------------------------------------------
        */

        if (
            $order->order_status === 'cancelled'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order has already been cancelled.',

            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Completed / Processing Orders
        |--------------------------------------------------------------------------
        */

        if (
            in_array(
                $order->order_status,
                [
                    'processing',
                    'started',
                    'completed',
                ]
            )
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order cannot be cancelled after processing has started.',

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
        | Fine
        |--------------------------------------------------------------------------
        */

        $finePercent =
            $elapsedSeconds <= 1800
                ? 0
                : 10;

        $originalAmount =
            (float) $order->total_amount;

        $fineAmount =
            round(
                $originalAmount *
                ($finePercent / 100),
                2
            );

        /*
        |--------------------------------------------------------------------------
        | Cancel
        |--------------------------------------------------------------------------
        */

        $order->update([

            'order_status' =>
                'cancelled',

        ]);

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
                    'technician',
                ]),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ONLINE REFUND
    |--------------------------------------------------------------------------
    */

    /**
     * Customer: Request online payment refund.
     *
     * Policy:
     *
     * 0 - 30 minutes
     *     0% fine
     *
     * 30 minutes - 3 hours
     *     10% fine
     *
     * After 3 hours
     *     Not eligible
     */
    public function refund(
        Request $request,
        string $id
    ) {
        $order = Order::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);

        $validated = $request->validate([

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

        $notes =
            $this->decodeNotes(
                $order->notes
            );

        $paymentMethod =
            $notes['payment_method']
            ?? null;

        /*
        |--------------------------------------------------------------------------
        | Only Online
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
        | Must Be Paid
        |--------------------------------------------------------------------------
        */

        if (
            $order->payment_status !== 'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only paid online orders can request a refund.',

            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Existing Refund
        |--------------------------------------------------------------------------
        */

        $existingRefund =
            RefundRequest::where(
                'order_id',
                $order->id
            )->first();

        if ($existingRefund) {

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
        | Calculate Time
        |--------------------------------------------------------------------------
        */

        $elapsedSeconds =
            $order->created_at
                ->diffInSeconds(now());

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
        | Calculate Refund
        |--------------------------------------------------------------------------
        */

        $originalAmount =
            (float) $order->total_amount;

        $finePercent =
            $elapsedSeconds <= 1800
                ? 0
                : 10;

        $fineAmount =
            round(
                $originalAmount *
                ($finePercent / 100),
                2
            );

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
                    $validated['description'] ?? null,

                'status' =>
                    'pending',

            ]);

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
                    'technician',
                ]),

        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN ORDER STATUS
    |--------------------------------------------------------------------------
    */

    /**
     * Admin: Update order status.
     */
    public function adminUpdateStatus(
        Request $request,
        string $id
    ) {
        if (!$this->isAdmin($request)) {
            return $this->unauthorizedResponse();
        }

        $validated = $request->validate([

            'status' => [

                'required',

                'in:pending,confirmed,processing,assigned,started,completed,cancelled',

            ],

        ]);

        $order =
            Order::findOrFail($id);

        $order->update([

            'order_status' =>
                $validated['status'],

        ]);

        return response()->json([

            'success' => true,

            'message' =>
                'Order status updated successfully.',

            'order' =>
                $order->load([
                    'customer',
                    'items.product',
                    'refundRequest',
                    'technician',
                ]),

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */

    /**
     * Check admin role.
     */
    private function isAdmin(
        Request $request
    ): bool {
        return $request->user()
            &&
            $request->user()->role === 'admin';
    }

    /**
     * Unauthorized response.
     */
    private function unauthorizedResponse()
    {
        return response()->json([

            'success' => false,

            'message' =>
                'Unauthorized.',

        ], 403);
    }

    /**
     * Get logged-in technician.
     */
    private function getLoggedInTechnician(
        Request $request
    ) {
        $user =
            $request->user();

        if (!$user) {
            return null;
        }

        return Technician::where(
            'email',
            $user->email
        )->first();
    }

    /**
     * Decode notes JSON safely.
     */
    private function decodeNotes(
        $notes
    ): array {

        if (
            empty($notes)
        ) {
            return [];
        }

        /*
        |--------------------------------------------------------------------------
        | If already array
        |--------------------------------------------------------------------------
        */

        if (is_array($notes)) {
            return $notes;
        }

        /*
        |--------------------------------------------------------------------------
        | Decode JSON
        |--------------------------------------------------------------------------
        */

        $decoded =
            json_decode(
                $notes,
                true
            );

        return is_array($decoded)
            ? $decoded
            : [];
    }

    /**
     * Format admin order response.
     */
    private function formatAdminOrder(
        Order $order
    ): array {

        $notes =
            $this->decodeNotes(
                $order->notes
            );

        return [

            'id' =>
                $order->id,

            'order_number' =>
                $order->order_number,

            /*
            |--------------------------------------------------------------------------
            | Customer
            |--------------------------------------------------------------------------
            */

            'customer' => [

                'id' =>
                    $order->customer?->id,

                'name' =>
                    $order->customer?->name,

                'email' =>
                    $order->customer?->email,

                'phone' =>
                    $notes['phone'] ?? null,

                'address' =>
                    $notes['address'] ?? null,
            ],

            /*
            |--------------------------------------------------------------------------
            | Delivery
            |--------------------------------------------------------------------------
            */

            'phone' =>
                $notes['phone'] ?? null,

            'address' =>
                $notes['address'] ?? null,

            'delivery_address' =>
                $notes['address'] ?? null,

            'delivery_location' =>
                $notes['delivery_location'] ?? null,

            /*
            |--------------------------------------------------------------------------
            | Technician
            |--------------------------------------------------------------------------
            */

            'technician' =>
                $order->technician
                    ? [

                        'id' =>
                            $order->technician->id,

                        'name' =>
                            $order->technician->name,

                        'email' =>
                            $order->technician->email,

                        'phone' =>
                            $order->technician->phone,

                        'specialization' =>
                            $order->technician->specialization,

                        'status' =>
                            $order->technician->status,

                        'picture' =>
                            $order->technician->picture,

                    ]
                    : null,

            'technician_id' =>
                $order->technician_id,

            /*
            |--------------------------------------------------------------------------
            | Order / Payment
            |--------------------------------------------------------------------------
            */

            'total_amount' =>
                $order->total_amount,

            'order_status' =>
                $order->order_status,

            'payment_status' =>
                $order->payment_status,

            'payment_method' =>
                $notes['payment_method'] ?? null,

            'notes' =>
                $notes['customer_notes'] ?? null,

            /*
            |--------------------------------------------------------------------------
            | Technician Received
            |--------------------------------------------------------------------------
            */

            'technician_received' =>
                $order->technician_received ?? false,

            'technician_received_at' =>
                $order->technician_received_at,

            /*
            |--------------------------------------------------------------------------
            | Dates
            |--------------------------------------------------------------------------
            */

            'created_at' =>
                $order->created_at,

            'updated_at' =>
                $order->updated_at,

            /*
            |--------------------------------------------------------------------------
            | Items / Refund
            |--------------------------------------------------------------------------
            */

            'items' =>
                $order->items,

            'refund_request' =>
                $order->refundRequest,
        ];
    }

    /**
     * Format technician order response.
     */
    private function formatTechnicianOrder(
        Order $order,
        bool $includeRefund = false
    ): array {

        $notes =
            $this->decodeNotes(
                $order->notes
            );

        $data = [

            'id' =>
                $order->id,

            'order_number' =>
                $order->order_number,

            /*
            |--------------------------------------------------------------------------
            | Customer
            |--------------------------------------------------------------------------
            */

            'customer' => [

                'id' =>
                    $order->customer?->id,

                'name' =>
                    $order->customer?->name,

                'email' =>
                    $order->customer?->email,

                'phone' =>
                    $notes['phone'] ?? null,

                'address' =>
                    $notes['address'] ?? null,
            ],

            /*
            |--------------------------------------------------------------------------
            | Delivery
            |--------------------------------------------------------------------------
            */

            'phone' =>
                $notes['phone'] ?? null,

            'address' =>
                $notes['address'] ?? null,

            'delivery_address' =>
                $notes['address'] ?? null,

            'delivery_location' =>
                $notes['delivery_location'] ?? null,

            /*
            |--------------------------------------------------------------------------
            | Technician
            |--------------------------------------------------------------------------
            */

            'technician' =>
                $order->technician,

            'technician_id' =>
                $order->technician_id,

            /*
            |--------------------------------------------------------------------------
            | Payment / Order
            |--------------------------------------------------------------------------
            */

            'total_amount' =>
                $order->total_amount,

            'order_status' =>
                $order->order_status,

            'payment_status' =>
                $order->payment_status,

            'payment_method' =>
                $notes['payment_method'] ?? null,

            'notes' =>
                $notes['customer_notes'] ?? null,

            /*
            |--------------------------------------------------------------------------
            | Technician Received
            |--------------------------------------------------------------------------
            */

            'technician_received' =>
                $order->technician_received ?? false,

            'technician_received_at' =>
                $order->technician_received_at,

            /*
            |--------------------------------------------------------------------------
            | Dates
            |--------------------------------------------------------------------------
            */

            'created_at' =>
                $order->created_at,

            'updated_at' =>
                $order->updated_at,

            /*
            |--------------------------------------------------------------------------
            | Items
            |--------------------------------------------------------------------------
            */

            'items' =>
                $order->items,
        ];

        /*
        |--------------------------------------------------------------------------
        | Refund
        |--------------------------------------------------------------------------
        */

        if ($includeRefund) {

            $data['refund_request'] =
                $order->refundRequest;
        }

        return $data;


        
    }



    
}