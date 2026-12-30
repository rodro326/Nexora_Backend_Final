<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\OrderItem;
use App\Models\RefundRequest;
use App\Models\Technician;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;


class OrderController extends Controller
{
    /*

    | CUSTOMER ORDERS

    */

   
    public function index(Request $request)
    {
        $orders = Order::with([
            'items.product',
            'refundRequest',
            'technician',
        ])
            ->where(
                'customer_id',
                $request->user()->id
            )
            ->where(
                'order_status',
                '!=',
                'cancelled'
            )
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'orders' => $orders,
        ]);
    }

    /*

    | STORE ORDER

    */

    /**
     * Store a newly created order.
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
                | Generate Sequential Unique Order Number
                |--------------------------------------------------------------------------
                */

                $lastOrder = Order::orderBy('id', 'desc')->first();

                $nextNumber = $lastOrder
                    ? max(
                        100001,
                        (
                            (int) str_replace(
                                'NEXO-',
                                '',
                                $lastOrder->order_number
                            )
                        ) + 1
                    )
                    : 100001;

                $orderNumber = 'NEXO-' . $nextNumber;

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
                        $validated['delivery_location']
                        ?? null,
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
                        json_enCode(
                            $notes,
                            \JSON_UNESCAPED_UNICODE
                        ),
                ]);

                /*
                |--------------------------------------------------------------------------
                | Create Order Items
                |--------------------------------------------------------------------------
                |
                | Stock is NOT deducted here.
                | Stock will be deducted only when admin confirms the order.
                |
                */

                foreach (
                    $validated['items']
                    as $item
                ) {

                    $product = Product::where(
                        'id',
                        $item['product_id']
                    )
                        ->lockForUpdate()
                        ->first();

                    if (!$product) {

                        throw new \Exception(
                            "Product #{$item['product_id']} not found."
                        );
                    }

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
                }

                return $order->load([
                    'customer',
                    'items.product',
                    'refundRequest',
                    'technician',
                ]);
            });

            /*
            |--------------------------------------------------------------------------
            | ADMIN NOTIFICATION - NEW ORDER
            |--------------------------------------------------------------------------
            */

            $customerName =
                $request->user()->name
                ?? 'Customer';

            $this->createAdminNotification(
                'order_created',
                'New Order Received',
                "New order {$order->order_number} has been placed by {$customerName}.",
                $order->id
            );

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

    /*

    | CUSTOMER SINGLE ORDER

    */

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

    | ADMIN ORDERS

    */

    /**
     * Admin: Display orders according to payment rules.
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
            ->latest()
            ->get()
            ->filter(function ($order) {

                return $this->shouldShowInAdminOrders(
                    $order
                );

            })
            ->map(function ($order) {

                return $this->formatAdminOrder(
                    $order
                );

            })
            ->values();

        return response()->json([

            'success' => true,

            'orders' =>
                $orders,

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
        ])
            ->findOrFail($id);

        return response()->json([

            'success' => true,

            'order' =>
                $this->formatAdminOrder(
                    $order
                ),

        ]);
    }

    /*

    | ADMIN TECHNICIAN ASSIGNMENT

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

        $order =
            Order::findOrFail($id);

        $technician =
            Technician::find(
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

        $order->update([

            'technician_id' =>
                $technician->id,

            'order_status' =>
                'assigned',

        ]);

        /*
        |--------------------------------------------------------------------------
        | ADMIN NOTIFICATION - TECHNICIAN ASSIGNED
        |--------------------------------------------------------------------------
        */

        $this->createAdminNotification(
            'technician_assigned',
            'Technician Assigned',
            "Technician {$technician->name} has been assigned to order {$order->order_number}.",
            $order->id
        );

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

    | TECHNICIAN ASSIGNMENTS

    */

    /**
     * Display orders assigned to logged-in technician.
     */
    public function technicianAssignments(
        Request $request
    ) {
        $technician =
            $this->getLoggedInTechnician(
                $request
            );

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
            $this->getLoggedInTechnician(
                $request
            );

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
     */
    public function technicianUpdateStatus(
        Request $request,
        string $id
    ) {
        $technician =
            $this->getLoggedInTechnician(
                $request
            );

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

        $order->update([

            'order_status' =>
                $newStatus,

        ]);

        /*
        |--------------------------------------------------------------------------
        | ADMIN NOTIFICATION - TECHNICIAN STATUS
        |--------------------------------------------------------------------------
        */

        $statusLabel =
            ucfirst(
                str_replace(
                    '_',
                    ' ',
                    $newStatus
                )
            );

        $this->createAdminNotification(
            'technician_order_status',
            'Order Status Updated',
            "Technician {$technician->name} changed order {$order->order_number} status to {$statusLabel}.",
            $order->id
        );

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

    | TECHNICIAN RECEIVED TASK

    */

    /**
     * Technician: Confirm task received.
     */
    public function technicianReceivedTask(
        Request $request,
        string $id
    ) {
        $technician =
            $this->getLoggedInTechnician(
                $request
            );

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

        if (
            $order->technician_received
        ) {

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

        $order->update([

            'technician_received' =>
                true,

            'technician_received_at' =>
                now(),

        ]);

        /*
        |--------------------------------------------------------------------------
        | ADMIN NOTIFICATION - TASK RECEIVED
        |--------------------------------------------------------------------------
        */

        $this->createAdminNotification(
            'technician_received',
            'Technician Received Order',
            "Technician {$technician->name} has received order {$order->order_number}.",
            $order->id
        );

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

    | ADMIN PAYMENT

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
            $this->deCodeNotes(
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
            $order->payment_status === 'refunded'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'A refunded payment cannot be confirmed again.',

            ], 422);
        }

        if (
            $this->isAdminReceived($order)
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Payment has already been received.',

            ], 422);
        }

        /*
        |--------------------------------------------------------------------------
        | Mark Admin Received
        |--------------------------------------------------------------------------
        */

        $notes['admin_received'] =
            true;

        $notes['admin_received_at'] =
            now()->toDateTimeString();

        $order->update([

            'payment_status' =>
                'paid',

            'notes' =>
                json_enCode(
                    $notes,
                    \JSON_UNESCAPED_UNICODE
                ),

        ]);

        /*
        |--------------------------------------------------------------------------
        | ADMIN NOTIFICATION - PAYMENT RECEIVED
        |--------------------------------------------------------------------------
        */

        $this->createAdminNotification(
            'payment_received',
            'Online Payment Received',
            "Online payment for order {$order->order_number} has been received and confirmed.",
            $order->id
        );

        $order->refresh();

        return response()->json([

            'success' => true,

            'message' =>
                'Online payment received successfully.',

            'order' =>
                $this->formatAdminOrder(
                    $order->load([
                        'customer',
                        'items.product',
                        'refundRequest',
                        'technician',
                    ])
                ),

        ]);
    }

    /*

    | CUSTOMER ORDER UPDATE

    */

    /**
     * Customer can only update customer notes.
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

        $notes =
            $this->deCodeNotes(
                $order->notes
            );

        $notes['customer_notes'] =
            $validated['notes'] ?? null;

        $order->update([

            'notes' =>
                json_enCode(
                    $notes,
                    \JSON_UNESCAPED_UNICODE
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

    /*

    | DELETE CUSTOMER ORDER

    */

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

        if (
            !in_array(
                $order->order_status,
                [
                    'pending',
                    'cancelled',
                ],
                true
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

    | COD CANCELLATION

    */

    /**
     * Cancel COD order.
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
            $this->deCodeNotes(
                $order->notes
            );

        $paymentMethod =
            $notes['payment_method']
            ?? null;

        if (
            $paymentMethod !== 'cod'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only Cash on Delivery orders can be cancelled from this option.',

            ], 422);
        }

        if (
            $order->order_status === 'cancelled'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order has already been cancelled.',

            ], 422);
        }

        if (
            in_array(
                $order->order_status,
                [
                    'processing',
                    'started',
                    'completed',
                ],
                true
            )
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order cannot be cancelled after processing has started.',

            ], 422);
        }

        $elapsedSeconds =
            $order->created_at
                ->diffInSeconds(now());

        if (
            $elapsedSeconds > 86400
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order is no longer eligible for cancellation. The 24-hour cancellation period has expired.',

                'eligible' =>
                    false,

            ], 422);
        }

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

        $order->update([

            'order_status' =>
                'cancelled',

        ]);

        /*
        |--------------------------------------------------------------------------
        | ADMIN NOTIFICATION - ORDER CANCELLED
        |--------------------------------------------------------------------------
        */

        $this->createAdminNotification(
            'order_cancelled',
            'Order Cancelled',
            "Customer cancelled order {$order->order_number}.",
            $order->id
        );

        // Send cancellation email to the customer without affecting cancellation.
        $order->load('customer');
        $customer = $order->customer;

        if ($customer && $customer->email) {
            try {
                $customerName = $customer->name ?? 'Customer';
                $orderNumber = $order->order_number ?? ('ORD-' . $order->id);

                $emailBody = "Hello {$customerName},\n\n";
                $emailBody .= "Your Nexora order has been cancelled successfully.\n\n";
                $emailBody .= "Order Number: {$orderNumber}\n";
                $emailBody .= "Order Status: Cancelled\n";
                $emailBody .= "Cancellation Fine: {$finePercent}% (৳" . number_format($fineAmount, 2) . ")\n\n";
                $emailBody .= "If you have any questions, please contact Nexora support.\n\n";
                $emailBody .= "Thank you,\nNexora Team";

                Mail::raw($emailBody, function ($message) use ($customer, $orderNumber) {
                    $message->to($customer->email)
                        ->subject("Nexora Order Cancelled - {$orderNumber}");
                });
            } catch (\Throwable $mailError) {
                \Log::error('Nexora order cancellation email failed', [
                    'order_id' => $order->id,
                    'error' => $mailError->getMessage(),
                ]);
            }
        }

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

    | ONLINE REFUND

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
            $this->deCodeNotes(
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
                    'COD orders are not eligible for refund requests.',

            ], 422);
        }

        if (
            $order->payment_status !== 'paid'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Only paid online orders can request a refund.',

            ], 422);
        }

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

        $elapsedSeconds =
            $order->created_at
                ->diffInSeconds(now());

        if (
            $elapsedSeconds > 10800
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This order is no longer eligible for a refund. The 24-hour refund period has expired.',

                'eligible' =>
                    false,

            ], 422);
        }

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
        | ADMIN NOTIFICATION - REFUND REQUEST
        |--------------------------------------------------------------------------
        */

        $customerName =
            $request->user()->name
            ?? 'Customer';

        $this->createAdminNotification(
            'refund_requested',
            'New Refund Request',
            "Customer {$customerName} requested a refund for order {$order->order_number}.",
            $order->id
        );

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

    | ADMIN ORDER STATUS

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
    
        try {
    
            $result = DB::transaction(function () use (
                $validated,
                $id
            ) {
    
                $order = Order::with('items')
                    ->lockForUpdate()
                    ->findOrFail($id);
    
                $oldStatus = $order->order_status;
                $newStatus = $validated['status'];
    
                // Deduct stock only when order is confirmed
    
                if (
                    $oldStatus !== 'confirmed' &&
                    $newStatus === 'confirmed'
                ) {
    
                    foreach ($order->items as $orderItem) {
    
                        $product = Product::where(
                            'id',
                            $orderItem->product_id
                        )
                            ->lockForUpdate()
                            ->first();
    
                        if (!$product) {
                            throw new \Exception(
                                "Product #{$orderItem->product_id} not found."
                            );
                        }
    
                        if (
                            $product->stock <
                            $orderItem->quantity
                        ) {
                            throw new \Exception(
                                "Insufficient stock for {$product->name}. " .
                                "Available: {$product->stock}, " .
                                "Requested: {$orderItem->quantity}."
                            );
                        }
    
                        $product->decrement(
                            'stock',
                            $orderItem->quantity
                        );
                    }
                }
    
                $order->update([
                    'order_status' => $newStatus,
                ]);
    
                return [
                    'order' => $order,
                    'old_status' => $oldStatus,
                    'new_status' => $newStatus,
                ];
            });
    
            $order = $result['order'];
            $oldStatus = $result['old_status'];
            $newStatus = $result['new_status'];
    
            // Admin notification
    
            if ($oldStatus !== $newStatus) {
    
                $statusLabel = ucfirst(
                    str_replace('_', ' ', $newStatus)
                );
    
                $this->createAdminNotification(
                    'admin_order_status',
                    'Order Status Updated',
                    "Order {$order->order_number} status changed to {$statusLabel}.",
                    $order->id
                );
            }
    
            // Send Gmail confirmation only once:
            // pending -> confirmed
    
            $emailSent = false;
            $emailMessage = null;
    
            if (
                $oldStatus === 'pending' &&
                $newStatus === 'confirmed'
            ) {
    
                $order->load([
                    'customer',
                    'items.product',
                ]);
    
                $customer = $order->customer;
    
                if ($customer && $customer->email) {
    
                    try {
    
                        $customerName = $customer->name ?? 'Customer';
    
                        $orderNumber = $order->order_number;
    
                        $emailBody = "Hello {$customerName},\n\n";
    
                        $emailBody .=
                            "Good news! Your Nexora order has been confirmed.\n\n";
    
                        $emailBody .=
                            "Order Number: {$orderNumber}\n";
    
                        $emailBody .=
                            "Order Status: Confirmed\n\n";
    
                        $emailBody .= "Order Details:\n";
    
                        foreach ($order->items as $item) {
    
                            $productName =
                                $item->product->name ?? 'Product';
    
                            $quantity = $item->quantity;
    
                            $price = $item->unit_price ?? 0;
    
                            $emailBody .=
    "{$productName} | Quantity: {$quantity}  | Subtotal: ৳{$item->subtotal}\n";
                        }
    
                        $emailBody .= "\nThank you for shopping with Nexora!";
    
                        Mail::raw(
                            $emailBody,
                            function ($message) use (
                                $customer,
                                $orderNumber
                            ) {
    
                                $message->to($customer->email)
                                    ->subject(
                                        "Nexora Order Confirmed - {$orderNumber}"
                                    );
                            }
                        );
    
                        $emailSent = true;
    
                    } catch (\Throwable $mailError) {
    
                        \Log::error(
                            'Nexora order confirmation email failed',
                            [
                                'order_id' => $order->id,
                                'error' => $mailError->getMessage(),
                            ]
                        );
    
                        $emailMessage =
                            'Order confirmed, but email could not be sent.';
                    }
    
                } else {
    
                    $emailMessage =
                        'Order confirmed, but customer email was not found.';
                }
            }
    
            return response()->json([
    
                'success' => true,
    
                'message' => $emailSent
                    ? 'Order confirmed and confirmation email sent successfully.'
                    : (
                        $emailMessage ??
                        'Order status updated successfully.'
                    ),
    
                'email_sent' => $emailSent,
    
                'order' => $order->load([
                    'customer',
                    'items.product',
                    'refundRequest',
                    'technician',
                ]),
    
            ]);
    
        } catch (\Throwable $e) {
    
            return response()->json([
    
                'success' => false,
    
                'message' => $e->getMessage(),
    
            ], 422);
        }
    }

    /*
  
    | ADMIN ORDER FILTER LOGIC

    */

   
    private function shouldShowInAdminOrders(
        Order $order
    ): bool {

        $paymentType =
            $this->getPaymentType($order);

        $paymentStatus =
            strtolower(
                trim(
                    (string) (
                        $order->payment_status
                        ?? 'pending'
                    )
                )
            );

        if (
            $order->order_status === 'cancelled'
        ) {
            return true;
        }

        if (
            $paymentType === 'cod'
        ) {
            return true;
        }

        if (
            $paymentType === 'online' &&
            $paymentStatus === 'refunded'
        ) {
            return true;
        }

        if (
            $paymentType === 'online' &&
            $this->isAdminReceived($order)
        ) {
            return true;
        }

        return false;
    }

    /*

    | PAYMENT TYPE

    */

    private function getPaymentType(
        Order $order
    ): string {

        $notes =
            $this->deCodeNotes(
                $order->notes
            );

        $method =
            strtolower(
                trim(
                    (string) (
                        $notes['payment_method']
                        ??
                        $notes['paymentMethod']
                        ??
                        $order->payment_method
                        ??
                        ''
                    )
                )
            );

        if (
            in_array(
                $method,
                [
                    'cod',
                    'cash_on_delivery',
                    'cash on delivery',
                    'cash-on-delivery',
                    'cashdelivery',
                    'cash_delivery',
                ],
                true
            )
        ) {

            return 'cod';
        }

        if (
            in_array(
                $method,
                [
                    'online',
                    'online_payment',
                    'online payment',
                    'online-payment',
                    'card',
                    'bkash',
                    'nagad',
                    'sslcommerz',
                    'stripe',
                ],
                true
            )
        ) {

            return 'online';
        }

        return $method;
    }

    /*

    | ADMIN RECEIVED CHECK

    */

    private function isAdminReceived(
        Order $order
    ): bool {

        $notes =
            $this->deCodeNotes(
                $order->notes
            );

        $value =
            $notes['admin_received']
            ?? false;

        return
            $value === true
            ||
            $value === 1
            ||
            $value === '1'
            ||
            $value === 'true';
    }

    /*

    | FORMAT ADMIN ORDER

    */

    private function formatAdminOrder(
        Order $order
    ): array {

        $notes =
            $this->deCodeNotes(
                $order->notes
            );

        $paymentType =
            $this->getPaymentType(
                $order
            );

        $paymentStatus =
            strtolower(
                trim(
                    (string) (
                        $order->payment_status
                        ?? 'pending'
                    )
                )
            );

        $displayPaymentStatus =
            $this->getAdminPaymentStatus(
                $order
            );

        $displayOrderStatus =
            $order->order_status;

        if (
            $paymentStatus === 'refunded'
        ) {

            $displayOrderStatus =
                'refunded';

        } elseif (
            $order->order_status === 'cancelled'
        ) {

            $displayOrderStatus =
                'cancelled';
        }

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

                'phone' =>
                    $notes['phone'] ?? null,

                'address' =>
                    $notes['address'] ?? null,
            ],

            'phone' =>
                $notes['phone'] ?? null,

            'address' =>
                $notes['address'] ?? null,

            'delivery_address' =>
                $notes['address'] ?? null,

            'delivery_location' =>
                $notes['delivery_location'] ?? null,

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

            'total_amount' =>
                $order->total_amount,

            'order_status' =>
                $displayOrderStatus,

            'actual_order_status' =>
                $order->order_status,

            'payment_status' =>
                $displayPaymentStatus,

            'actual_payment_status' =>
                $order->payment_status,

            'payment_method' =>
                $paymentType,

            'payment_type' =>
                $paymentType,

            'admin_received' =>
                $this->isAdminReceived(
                    $order
                ),

            'technician_received' =>
                $order->technician_received
                ?? false,

            'technician_received_at' =>
                $order->technician_received_at,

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
    }

    /*

    | ADMIN PAYMENT STATUS

    */

    private function getAdminPaymentStatus(
        Order $order
    ): string {

        $paymentType =
            $this->getPaymentType(
                $order
            );

        $paymentStatus =
            strtolower(
                trim(
                    (string) (
                        $order->payment_status
                        ?? 'pending'
                    )
                )
            );

        if (
            $paymentStatus === 'refunded'
        ) {
            return 'refunded';
        }

        if (
            $paymentType === 'cod'
        ) {

            return (
                $order->technician_received
                ? 'received'
                : 'pending'
            );
        }

        if (
            $paymentType === 'online'
        ) {

            return $this->isAdminReceived(
                $order
            )
                ? 'received'
                : 'pending';
        }

        return 'pending';
    }

    /*

    | FORMAT TECHNICIAN ORDER

    */

    private function formatTechnicianOrder(
        Order $order,
        bool $includeRefund = false
    ): array {

        $notes =
            $this->deCodeNotes(
                $order->notes
            );

        $data = [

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

                'phone' =>
                    $notes['phone'] ?? null,

                'address' =>
                    $notes['address'] ?? null,
            ],

            'phone' =>
                $notes['phone'] ?? null,

            'address' =>
                $notes['address'] ?? null,

            'delivery_address' =>
                $notes['address'] ?? null,

            'delivery_location' =>
                $notes['delivery_location'] ?? null,

            'technician' =>
                $order->technician,

            'technician_id' =>
                $order->technician_id,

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

            'technician_received' =>
                $order->technician_received
                ?? false,

            'technician_received_at' =>
                $order->technician_received_at,

            'created_at' =>
                $order->created_at,

            'updated_at' =>
                $order->updated_at,

            'items' =>
                $order->items,
        ];

        if ($includeRefund) {

            $data['refund_request'] =
                $order->refundRequest;
        }

        return $data;
    }

    /*
    |--------------------------------------------------------------------------
    | CREATE ADMIN NOTIFICATION
    |--------------------------------------------------------------------------
    */

   
    private function createAdminNotification(
        string $type,
        string $title,
        string $message,
        ?int $orderId = null,
        ?int $serviceBookingId = null
    ): void {

        Notification::create([

            'type' =>
                $type,

            'title' =>
                $title,

            'message' =>
                $message,

            'user_id' =>
                null,

            'order_id' =>
                $orderId,

            'service_booking_id' =>
                $serviceBookingId,

            'is_read' =>
                false,

            'read_at' =>
                null,

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN CHECK
    |--------------------------------------------------------------------------
    */

    private function isAdmin(
        Request $request
    ): bool {

        return
            $request->user()
            &&
            $request->user()->role === 'admin';
    }

    /*
    | UNAUTHORIZED
    */

    private function unauthorizedResponse()
    {
        return response()->json([

            'success' => false,

            'message' =>
                'Unauthorized.',

        ], 403);
    }

    /*
    | LOGGED-IN TECHNICIAN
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

    /*
    | DECode NOTES
    */

    private function deCodeNotes(
        $notes
    ): array {

        if (
            empty($notes)
        ) {
            return [];
        }

        if (
            is_array($notes)
        ) {
            return $notes;
        }

        $deCoded =
            json_deCode(
                $notes,
                true
            );

        return is_array($deCoded)
            ? $deCoded
            : [];
    }
}