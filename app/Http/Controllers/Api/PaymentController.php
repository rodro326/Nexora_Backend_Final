<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\RefundRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class PaymentController extends Controller
{
    /**
     * Send a refund status email. Email failures must never undo the refund update.
     */
    private function sendRefundStatusEmail(RefundRequest $refundRequest, string $status): void
    {
        $customer = $refundRequest->customer;
        $order = $refundRequest->order;

        if (!$customer || !$customer->email || !$order) {
            return;
        }

        $orderNumber = $order->order_number ?? ('ORD-' . $order->id);
        $customerName = $customer->name ?? 'Customer';
        $refundAmount = number_format((float) $refundRequest->refund_amount, 2);

        if ($status === 'approved') {
            $subject = "Nexora Refund Approved - {$orderNumber}";
            $statusMessage = 'Your refund request has been approved by Nexora. The refund is not marked as completed yet.';
        } else {
            $subject = "Nexora Refund Completed - {$orderNumber}";
            $statusMessage = 'Your refund has been marked as completed by Nexora.';
        }

        $emailBody = "Hello {$customerName},\n\n";
        $emailBody .= $statusMessage . "\n\n";
        $emailBody .= "Order Number: {$orderNumber}\n";
        $emailBody .= 'Refund Status: ' . ucfirst($status) . "\n";
        $emailBody .= "Refund Amount: ৳{$refundAmount}\n";

        if (!empty($refundRequest->admin_note)) {
            $emailBody .= "Admin Note: {$refundRequest->admin_note}\n";
        }

        $emailBody .= "\nThank you,\nNexora Team";

        try {
            Mail::raw($emailBody, function ($message) use ($customer, $subject) {
                $message->to($customer->email)->subject($subject);
            });
        } catch (\Throwable $mailError) {
            \Log::error('Nexora refund status email failed', [
                'refund_id' => $refundRequest->id,
                'status' => $status,
                'error' => $mailError->getMessage(),
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT METHOD
    |--------------------------------------------------------------------------
    */

    private function getPaymentMethod(Order $order): string
    {
        $notes = $this->getNotes($order);

        return $notes['payment_method']
            ?? $notes['paymentMethod']
            ?? $order->payment_method
            ?? 'unknown';
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT TYPE
    |--------------------------------------------------------------------------
    */

    private function getPaymentType(Order $order): string
    {
        $method = strtolower(
            trim(
                (string) $this->getPaymentMethod($order)
            )
        );

        if (in_array($method, [
            'cod',
            'cash_on_delivery',
            'cash on delivery',
            'cash-on-delivery',
            'cashdelivery',
            'cash_delivery',
        ], true)) {
            return 'cod';
        }

        if (in_array($method, [
            'online',
            'online_payment',
            'online payment',
            'online-payment',
            'card',
            'bkash',
            'nagad',
            'sslcommerz',
            'stripe',
        ], true)) {
            return 'online';
        }

        return $method;
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT TYPE LABEL
    |--------------------------------------------------------------------------
    */

    private function getPaymentTypeLabel(Order $order): string
    {
        $type = $this->getPaymentType($order);

        if ($type === 'cod') {
            return 'Cash on Delivery';
        }

        if ($type === 'online') {
            return 'Online Banking';
        }

        return ucfirst(
            str_replace('_', ' ', $type)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | GET NOTES SAFELY
    |--------------------------------------------------------------------------
    */

    private function getNotes(Order $order): array
    {
        if (empty($order->notes)) {
            return [];
        }

        $deCoded = json_deCode(
            $order->notes,
            true
        );

        if (is_array($deCoded)) {
            return $deCoded;
        }

        return [];
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK ADMIN RECEIVED
    |--------------------------------------------------------------------------
    */

    private function isAdminReceived(Order $order): bool
    {
        $notes = $this->getNotes($order);

        $adminReceived =
            $notes['admin_received'] ?? false;

        return
            $adminReceived === true
            || $adminReceived === 1
            || $adminReceived === '1'
            || $adminReceived === 'true';
    }

    /*
    |--------------------------------------------------------------------------
    | CHECK TECHNICIAN RECEIVED
    |--------------------------------------------------------------------------
    */

    private function isTechnicianReceived(Order $order): bool
    {
        return
            $order->technician_received === true
            || $order->technician_received === 1
            || $order->technician_received === '1'
            || $order->technician_received === 'true';
    }

    /*
    |--------------------------------------------------------------------------
    | PAYMENT STATUS
    |--------------------------------------------------------------------------
    */

    private function getPaymentStatus(Order $order): string
    {
        $paymentType =
            $this->getPaymentType($order);

        $orderPaymentStatus = strtolower(
            trim(
                (string) (
                    $order->payment_status
                    ?? 'pending'
                )
            )
        );

        /*
         * Refunded stays refunded.
         */
        if ($orderPaymentStatus === 'refunded') {
            return 'refunded';
        }

        /*
         * COD:
         * Only technician received means
         * payment received.
         */
        if ($paymentType === 'cod') {
            return $this->isTechnicianReceived($order)
                ? 'received'
                : 'pending';
        }

        /*
         * Online:
         * Only admin confirmation means
         * payment received.
         */
        if ($paymentType === 'online') {
            return $this->isAdminReceived($order)
                ? 'received'
                : 'pending';
        }

        return 'pending';
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN PAYMENT LIST
    |--------------------------------------------------------------------------
    */

    public function adminIndex(Request $request)
    {
        return $this->index($request);
    }

    public function index(Request $request)
    {
       
        $orders = Order::with('customer')
            ->where(function ($query) {
                $query->whereNull('order_status')
                    ->orWhereNotIn('order_status', [
                        'cancelled',
                        'canceled',
                    ]);
            })
            ->latest()
            ->get();

        $payments = $orders
            ->map(function ($order) {

                $notes =
                    $this->getNotes($order);

                $paymentMethod =
                    $this->getPaymentMethod($order);

                $paymentType =
                    $this->getPaymentType($order);

                $paymentTypeLabel =
                    $this->getPaymentTypeLabel($order);

                $adminReceived =
                    $this->isAdminReceived($order);

                $technicianReceived =
                    $this->isTechnicianReceived($order);

                $paymentStatus =
                    $this->getPaymentStatus($order);

                $transactionId =
                    $notes['transaction_id']
                    ?? $notes['transactionId']
                    ?? $order->transaction_id
                    ?? 'PAY-' . $order->id;

                $customer =
                    $order->customer;

                $amount =
                    (float) (
                        $order->total_amount
                        ?? 0
                    );

                /*
                 * Only RECEIVED payments contribute
                 * to received amount.
                 */
                $receivedAmount =
                    $paymentStatus === 'received'
                        ? $amount
                        : 0;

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
                        $amount,

                  
                    'received_amount' =>
                        $receivedAmount,

                    'payment_type' =>
                        $paymentType,

                    'payment_type_label' =>
                        $paymentTypeLabel,

                    'payment_method' =>
                        $paymentMethod,

                    /*
                     * Frontend uses this status.
                     */
                    'payment_status' =>
                        $paymentStatus,

                    /*
                     * Online payment:
                     * admin confirmation.
                     */
                    'admin_received' =>
                        $adminReceived,

                    /*
                     * COD payment:
                     * technician confirmation.
                     */
                    'technician_received' =>
                        $technicianReceived,

                    /*
                     * Original database payment status.
                     */
                    'order_payment_status' =>
                        $order->payment_status
                        ?? 'pending',

                    /*
                     * Order status.
                     */
                    'order_status' =>
                        $order->order_status
                        ?? 'pending',

                    'created_at' =>
                        $order->created_at,

                    'updated_at' =>
                        $order->updated_at,
                ];
            })
            ->values();

        /*
         * Calculate total received amount.
         *
         * IMPORTANT:
         * Pending and refunded payments are NOT included.
         */
        $receivedAmount = $payments->sum(
            'received_amount'
        );

        $receivedCount = $payments
            ->where('payment_status', 'received')
            ->count();

        $pendingCount = $payments
            ->where('payment_status', 'pending')
            ->count();

        return response()->json([

            'success' => true,

            'payments' =>
                $payments,

            /*
             * Summary values for frontend.
             */
            'summary' => [

                'received_amount' =>
                    (float) $receivedAmount,

                'received_count' =>
                    $receivedCount,

                'pending_count' =>
                    $pendingCount,

                'payment_checks' =>
                    $payments->count(),
            ],

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | REFUND LIST
    |--------------------------------------------------------------------------
    */

    public function refunds(Request $request)
    {
        $refunds = RefundRequest::with([
            'order',
            'customer',
        ])
            ->latest()
            ->get();

        $refunds = $refunds
            ->map(function ($refund) {

                $order =
                    $refund->order;

                if (!$order) {
                    return null;
                }

                /*
                 * Only online payment refund requests.
                 */
                if (
                    $this->getPaymentType($order)
                    !== 'online'
                ) {
                    return null;
                }

                return [

                    'id' =>
                        $refund->id,

                    'order_id' =>
                        $refund->order_id,

                    'order_number' =>
                        $order->order_number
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
            })
            ->filter()
            ->values();

        return response()->json([

            'success' => true,

            'refunds' =>
                $refunds,

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | APPROVE REFUND
    |--------------------------------------------------------------------------
    */

    public function approveRefund(
        Request $request,
        $id
    ) {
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

        if ($refundRequest->status === 'approved') {
            return response()->json([

                'success' => false,

                'message' =>
                    'This refund request is already approved.',

            ], 422);
        }

        if ($refundRequest->status === 'completed') {
            return response()->json([

                'success' => false,

                'message' =>
                    'This refund has already been completed.',

            ], 422);
        }

        if ($refundRequest->status === 'rejected') {
            return response()->json([

                'success' => false,

                'message' =>
                    'A rejected refund request cannot be approved.',

            ], 422);
        }

        if ($refundRequest->status !== 'pending') {
            return response()->json([

                'success' => false,

                'message' =>
                    'Only pending refund requests can be approved.',

            ], 422);
        }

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
         * Cancelled order cannot be processed
         * through payment refund flow here.
         */
        $orderStatus = strtolower(
            trim(
                (string) (
                    $order->order_status
                    ?? ''
                )
            )
        );

        if (in_array($orderStatus, [
            'cancelled',
            'canceled',
        ], true)) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Cancelled orders cannot be processed for payment refund.',

            ], 422);
        }

        /*
         * Only online payments can be refunded.
         */
        if (
            $this->getPaymentType($order)
            !== 'online'
        ) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Only online payments can be refunded.',

            ], 422);
        }

        /*
         * Admin must receive payment first.
         */
        if (!$this->isAdminReceived($order)) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Payment must be received by admin before refund.',

            ], 422);
        }

        $paymentStatus = strtolower(
            trim(
                (string) (
                    $order->payment_status
                    ?? 'pending'
                )
            )
        );

        if (!in_array(
            $paymentStatus,
            ['paid', 'received'],
            true
        )) {
            return response()->json([

                'success' => false,

                'message' =>
                    'This order payment is not currently marked as received.',

            ], 422);
        }

        $validated =
            $request->validate([

                'admin_note' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],

            ]);

        $refundRequest->update([

            'status' =>
                'approved',

            'admin_note' =>
                $validated['admin_note']
                ?? $refundRequest->admin_note,

            'reviewed_at' =>
                now(),

        ]);

        $refundRequest->refresh();

        // Notify the customer after the approval has been saved.
        $this->sendRefundStatusEmail($refundRequest, 'approved');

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

    /*
    |--------------------------------------------------------------------------
    | ADMIN RECEIVE ONLINE PAYMENT
    |--------------------------------------------------------------------------
    */

    public function confirm(
        Request $request,
        $id
    ) {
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
         * Cancelled order cannot be received.
         */
        $orderStatus = strtolower(
            trim(
                (string) (
                    $order->order_status
                    ?? ''
                )
            )
        );

        if (in_array($orderStatus, [
            'cancelled',
            'canceled',
        ], true)) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Cancelled order payment cannot be received.',

            ], 422);
        }

        if (
            $order->payment_status ===
            'refunded'
        ) {
            return response()->json([

                'success' => false,

                'message' =>
                    'A refunded payment cannot be received again.',

            ], 422);
        }

        $paymentType =
            $this->getPaymentType($order);

        $paymentMethod =
            $this->getPaymentMethod($order);

        $paymentTypeLabel =
            $this->getPaymentTypeLabel($order);

        /*
         * COD is received by technician.
         */
        if ($paymentType === 'cod') {
            return response()->json([

                'success' => false,

                'message' =>
                    'Cash on Delivery payment must be received by the technician.',

            ], 422);
        }

        /*
         * Only online payment can be confirmed here.
         */
        if ($paymentType !== 'online') {
            return response()->json([

                'success' => false,

                'message' =>
                    'Only online payment can be received by admin.',

            ], 422);
        }

        /*
         * Already received.
         */
        if ($this->isAdminReceived($order)) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Payment has already been received by admin.',

            ], 422);
        }

        $notes =
            $this->getNotes($order);

        /*
         * Mark admin received.
         */
        $notes['admin_received'] =
            true;

        $notes['admin_received_at'] =
            now()->toDateTimeString();

        /*
         * Keep original plain text note.
         */
        if (
            !isset(
                $notes['payment_note']
            )
            && !empty($order->notes)
        ) {
            $notes['payment_note'] =
                $order->notes;
        }

        $order->update([

            /*
             * Internal database payment status.
             */
            'payment_status' =>
                'paid',

            'notes' =>
                json_enCode(
                    $notes,
                    JSON_UNESCAPED_UNICODE
                ),

        ]);

        $order->refresh();

        return response()->json([

            'success' => true,

            'message' =>
                'Online payment received successfully.',

            'payment' => [

                'id' =>
                    $order->id,

                'order_id' =>
                    $order->id,

                'order_number' =>
                    $order->order_number
                    ?? 'ORD-' . $order->id,

                'payment_type' =>
                    $paymentType,

                'payment_type_label' =>
                    $paymentTypeLabel,

                'payment_method' =>
                    $paymentMethod,

                'payment_status' =>
                    'received',

                'admin_received' =>
                    true,

                'technician_received' =>
                    $this->isTechnicianReceived(
                        $order
                    ),

                'amount' =>
                    (float) (
                        $order->total_amount
                        ?? 0
                    ),

                'received_amount' =>
                    (float) (
                        $order->total_amount
                        ?? 0
                    ),
            ],

        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | COMPLETE REFUND
    |--------------------------------------------------------------------------
    */

    public function refund(
        Request $request,
        $id
    ) {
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

        if ($refundRequest->status === 'completed') {
            return response()->json([

                'success' => false,

                'message' =>
                    'This refund has already been completed.',

            ], 422);
        }

        if ($refundRequest->status !== 'approved') {
            return response()->json([

                'success' => false,

                'message' =>
                    'Refund request must be approved before completing the refund.',

            ], 422);
        }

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
         * Cancelled order cannot be completed
         * through this refund flow.
         */
        $orderStatus = strtolower(
            trim(
                (string) (
                    $order->order_status
                    ?? ''
                )
            )
        );

        if (in_array($orderStatus, [
            'cancelled',
            'canceled',
        ], true)) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Cancelled orders cannot be processed for payment refund.',

            ], 422);
        }

        /*
         * Only online payment.
         */
        if (
            $this->getPaymentType($order)
            !== 'online'
        ) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Only online payments can be refunded.',

            ], 422);
        }

        /*
         * Admin must have received payment.
         */
        if (!$this->isAdminReceived($order)) {
            return response()->json([

                'success' => false,

                'message' =>
                    'Payment must be received by admin before refund.',

            ], 422);
        }

        $paymentStatus = strtolower(
            trim(
                (string) (
                    $order->payment_status
                    ?? 'pending'
                )
            )
        );

        if (!in_array(
            $paymentStatus,
            ['paid', 'received'],
            true
        )) {
            return response()->json([

                'success' => false,

                'message' =>
                    'This order payment is not currently marked as received.',

            ], 422);
        }

        $validated =
            $request->validate([

                'admin_note' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],

            ]);

        DB::transaction(
            function () use (
                $refundRequest,
                $order,
                $validated
            ) {

                /*
                 * Complete refund request.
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
                 * Payment module will show refunded.
                 */
                $order->update([

                    'payment_status' =>
                        'refunded',

                ]);
            }
        );

        $refundRequest->refresh();

        $order->refresh();

        // Notify the customer after the refund status and payment status are saved.
        $this->sendRefundStatusEmail($refundRequest, 'completed');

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