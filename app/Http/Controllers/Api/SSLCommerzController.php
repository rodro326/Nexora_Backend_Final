<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SSLCommerzController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | INITIATE SSL COMMERZ PAYMENT
    |--------------------------------------------------------------------------
    */

    public function initiate(Request $request)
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
                'max:7',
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
                'min:10',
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
        ]);

        $order = null;

        try {

            /*
            |--------------------------------------------------------------------------
            | CREATE PENDING ORDER
            |--------------------------------------------------------------------------
            */

            $order = DB::transaction(function () use (
                $validated,
                $request
            ) {

                /*
                |--------------------------------------------------------------------------
                | UNIQUE ORDER NUMBER
                |--------------------------------------------------------------------------
                */

                do {

                    $orderNumber =
                        'Nexora-' .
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
                | UNIQUE SSL TRANSACTION ID
                |--------------------------------------------------------------------------
                */

                do {

                    $transactionId =
                        'Nexora-' .
                        strtoupper(
                            Str::random(20)
                        );

                } while (
                    Order::where(
                        'transaction_id',
                        $transactionId
                    )->exists()
                );

                /*
                |--------------------------------------------------------------------------
                | ORDER NOTES
                |--------------------------------------------------------------------------
                */

                $notes = [

                    'payment_method' =>
                        'online',

                    'customer_notes' =>
                        null,

                    'phone' =>
                        $validated['phone'],

                    'address' =>
                        $validated['address'],

                    'delivery_location' =>
                        $validated['delivery_location']
                        ?? null,

                    'sslcommerz' => [

                        'status' =>
                            'initiated',
                    ],
                ];

                /*
                |--------------------------------------------------------------------------
                | CREATE ORDER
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
                        'pending',

                    'payment_method' =>
                        'online',

                    'transaction_id' =>
                        $transactionId,

                    'notes' =>
                        json_enCode(
                            $notes,
                            JSON_UNESCAPED_UNICode
                        ),
                ]);

                /*
                |--------------------------------------------------------------------------
                | CREATE ORDER ITEMS + RESERVE STOCK
                |--------------------------------------------------------------------------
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
                    | RESERVE STOCK
                    |--------------------------------------------------------------------------
                    */

                    $product->decrement(
                        'stock',
                        $item['quantity']
                    );
                }

                return $order;
            });

            /*
            |--------------------------------------------------------------------------
            | SSL COMMERZ CONFIG
            |--------------------------------------------------------------------------
            */

            $storeId =
                config(
                    'services.sslcommerz.store_id'
                );

            $storePassword =
                config(
                    'services.sslcommerz.store_password'
                );

            if (
                empty($storeId) ||
                empty($storePassword)
            ) {

                $this->restoreStockAndDeleteOrder(
                    $order
                );

                return response()->json([

                    'success' => false,

                    'message' =>
                        'SSLCommerz credentials are not configured.',

                ], 500);
            }

            /*
            |--------------------------------------------------------------------------
            | SANDBOX / LIVE URL
            |--------------------------------------------------------------------------
            */

            $sandbox =
                config(
                    'services.sslcommerz.sandbox',
                    true
                );

            $apiUrl = $sandbox
                ? 'https://sandbox-gw.sslcommerz.com/gwprocess/v4/api.php'
                : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';

            /*
            |--------------------------------------------------------------------------
            | CALLBACK URLS
            |--------------------------------------------------------------------------
            */

            $successUrl =
                url(
                    '/api/sslcommerz/success'
                );

            $failUrl =
                url(
                    '/api/sslcommerz/fail'
                );

            $cancelUrl =
                url(
                    '/api/sslcommerz/cancel'
                );

            /*
            |--------------------------------------------------------------------------
            | CUSTOMER
            |--------------------------------------------------------------------------
            */

            $customer =
                $request->user();

            /*
            |--------------------------------------------------------------------------
            | SSL COMMERZ REQUEST
            |--------------------------------------------------------------------------
            */

            $postData = [

                'store_id' =>
                    $storeId,

                'store_passwd' =>
                    $storePassword,

                'total_amount' =>
                    number_format(
                        (float) $validated['total_amount'],
                        2,
                        '.',
                        ''
                    ),

                'currency' =>
                    'BDT',

                'tran_id' =>
                    $order->transaction_id,

                'success_url' =>
                    $successUrl,

                'fail_url' =>
                    $failUrl,

                'cancel_url' =>
                    $cancelUrl,

                'cus_name' =>
                    $customer->name
                    ?? 'Customer',

                'cus_email' =>
                    $customer->email
                    ?? 'customer@NexoraMobile.com',

                'cus_add1' =>
                    $validated['address'],

                'cus_add2' =>
                    '',

                'cus_city' =>
                    $validated['delivery_location']
                    ?? 'Dhaka',

                'cus_state' =>
                    'Dhaka',

                'cus_postCode' =>
                    '1000',

                'cus_country' =>
                    'Bangladesh',

                'cus_phone' =>
                    $validated['phone'],

                'shipping_method' =>
                    'NO',

                'product_name' =>
                    'Nexora Electronic Devices Order',

                'product_category' =>
                    'Mobile/Laptop',

                'product_profile' =>
                    'general',
            ];

            /*
            |--------------------------------------------------------------------------
            | SEND REQUEST TO SSL COMMERZ
            |--------------------------------------------------------------------------
            */

            $response = Http::asForm()
                ->timeout(30)
                ->post(
                    $apiUrl,
                    $postData
                );

            /*
            |--------------------------------------------------------------------------
            | CHECK HTTP RESPONSE
            |--------------------------------------------------------------------------
            */

            if (!$response->successful()) {

                $this->restoreStockAndDeleteOrder(
                    $order
                );

                throw new \Exception(
                    'SSLCommerz HTTP ' .
                    $response->status() .
                    ' response: ' .
                    $response->body()
                );
            }

            /*
            |--------------------------------------------------------------------------
            | DECode RESPONSE
            |--------------------------------------------------------------------------
            */

            $sslResponse =
                $response->json();

            /*
            |--------------------------------------------------------------------------
            | INVALID RESPONSE
            |--------------------------------------------------------------------------
            */

            if (!is_array($sslResponse)) {

                $this->restoreStockAndDeleteOrder(
                    $order
                );

                throw new \Exception(
                    'SSLCommerz returned an invalid response. ' .
                    'HTTP status: ' .
                    $response->status() .
                    '. Body: ' .
                    $response->body()
                );
            }

            /*
            |--------------------------------------------------------------------------
            | CHECK GATEWAY URL
            |--------------------------------------------------------------------------
            */

            if (
                empty(
                    $sslResponse['GatewayPageURL']
                    ?? null
                )
            ) {

                $this->restoreStockAndDeleteOrder(
                    $order
                );

                /*
                |--------------------------------------------------------------------------
                | RETURN ACTUAL SSL COMMERZ ERROR
                |--------------------------------------------------------------------------
                */

                return response()->json([

                    'success' => false,

                    'message' =>
                        'SSLCommerz rejected the payment request.',

                    'sslcommerz_message' =>
                        $sslResponse['failedreason']
                        ?? $sslResponse['message']
                        ?? 'Unknown SSLCommerz error.',

                    'sslcommerz_Code' =>
                        $sslResponse['error']
                        ?? $sslResponse['Code']
                        ?? null,

                    'sslcommerz_response' =>
                        $sslResponse,

                ], 500);
            }

            /*
            |--------------------------------------------------------------------------
            | SAVE SESSION INFORMATION
            |--------------------------------------------------------------------------
            */

            $notes =
                json_deCode(
                    $order->notes,
                    true
                ) ?? [];

            $notes['sslcommerz'] = [

                'status' =>
                    'initiated',

                'sessionkey' =>
                    $sslResponse['sessionkey']
                    ?? null,

                'gateway_page_url' =>
                    $sslResponse['GatewayPageURL']
                    ?? null,
            ];

            $order->update([

                'notes' =>
                    json_enCode(
                        $notes,
                        JSON_UNESCAPED_UNICode
                    ),
            ]);

            /*
            |--------------------------------------------------------------------------
            | RETURN PAYMENT URL
            |--------------------------------------------------------------------------
            */

            return response()->json([

                'success' => true,

                'message' =>
                    'SSLCommerz payment session created successfully.',

                'payment_url' =>
                    $sslResponse['GatewayPageURL'],

                'transaction_id' =>
                    $order->transaction_id,

                'order_id' =>
                    $order->id,

                'order_number' =>
                    $order->order_number,
            ]);

        } catch (\Throwable $e) {

            /*
            |--------------------------------------------------------------------------
            | RESTORE STOCK + DELETE ORDER
            |--------------------------------------------------------------------------
            */

            if ($order) {

                $this->restoreStockAndDeleteOrder(
                    $order
                );
            }

            return response()->json([

                'success' => false,

                'message' =>
                    'Failed to initiate SSLCommerz payment.',

                'error' =>
                    $e->getMessage(),

            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | SUCCESS CALLBACK
    |--------------------------------------------------------------------------
    */

    public function success(Request $request)
    {
        $tranId =
            $request->input('tran_id');

        $valId =
            $request->input('val_id');

        if (
            empty($tranId) ||
            empty($valId)
        ) {

            return $this->redirectToFrontend(
                'payment-failed'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | FIND ORDER
        |--------------------------------------------------------------------------
        */

        $order =
            Order::where(
                'transaction_id',
                $tranId
            )->first();

        if (!$order) {

            return $this->redirectToFrontend(
                'payment-failed'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATE TRANSACTION
        |--------------------------------------------------------------------------
        */

        $validation =
            $this->validateTransaction(
                $valId
            );

        if (!$validation) {

            $this->markPaymentFailedAndRestoreStock(
                $order
            );

            return $this->redirectToFrontend(
                'payment-failed'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | VALIDATION DATA
        |--------------------------------------------------------------------------
        */

        $status =
            strtoupper(
                $validation['status']
                ?? ''
            );

        $amount =
            (float) (
                $validation['amount']
                ?? 0
            );

        $orderAmount =
            (float) $order->total_amount;

        /*
        |--------------------------------------------------------------------------
        | SECURITY CHECK
        |--------------------------------------------------------------------------
        */

        if (
            !in_array(
                $status,
                [
                    'VALID',
                    'VALIDATED',
                ],
                true
            ) ||
            abs(
                $amount -
                $orderAmount
            ) > 0.01 ||
            ($validation['tran_id'] ?? '')
                !== $order->transaction_id
        ) {

            $this->markPaymentFailedAndRestoreStock(
                $order
            );

            return $this->redirectToFrontend(
                'payment-failed'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | PAYMENT SUCCESS
        |--------------------------------------------------------------------------
        */

        $notes =
            json_deCode(
                $order->notes,
                true
            ) ?? [];

        $notes['admin_received'] =
            true;

        $notes['admin_received_at'] =
            now()->toDateTimeString();

        $notes['sslcommerz'] = [

            'status' =>
                $status,

            'val_id' =>
                $validation['val_id']
                ?? $valId,

            'bank_tran_id' =>
                $validation['bank_tran_id']
                ?? null,

            'validated_at' =>
                now()->toDateTimeString(),
        ];

        $order->update([

            'payment_status' =>
                'paid',

            'payment_method' =>
                'online',

            'notes' =>
                json_enCode(
                    $notes,
                    JSON_UNESCAPED_UNICode
                ),
        ]);

        /*
        |--------------------------------------------------------------------------
        | REDIRECT TO FRONTEND
        |--------------------------------------------------------------------------
        */

        return $this->redirectToFrontend(
            'payment-success',
            $order->id
        );
    }

    /*
    |--------------------------------------------------------------------------
    | FAIL CALLBACK
    |--------------------------------------------------------------------------
    */

    public function fail(Request $request)
    {
        $tranId =
            $request->input('tran_id');

        if ($tranId) {

            $order =
                Order::where(
                    'transaction_id',
                    $tranId
                )->first();

            if ($order) {

                $this->markPaymentFailedAndRestoreStock(
                    $order
                );
            }
        }

        return $this->redirectToFrontend(
            'payment-failed'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | CANCEL CALLBACK
    |--------------------------------------------------------------------------
    */

    public function cancel(Request $request)
    {
        $tranId =
            $request->input('tran_id');

        if ($tranId) {

            $order =
                Order::where(
                    'transaction_id',
                    $tranId
                )->first();

            if ($order) {

                $this->markPaymentFailedAndRestoreStock(
                    $order
                );
            }
        }

        return $this->redirectToFrontend(
            'payment-cancelled'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | VALIDATE TRANSACTION
    |--------------------------------------------------------------------------
    */

    private function validateTransaction(
        string $valId
    ): ?array {

        $storeId =
            config(
                'services.sslcommerz.store_id'
            );

        $storePassword =
            config(
                'services.sslcommerz.store_password'
            );

        $sandbox =
            config(
                'services.sslcommerz.sandbox',
                true
            );

        $validationUrl = $sandbox
            ? 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php'
            : 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php';

        try {

            $response = Http::timeout(30)
                ->get(
                    $validationUrl,
                    [

                        'val_id' =>
                            $valId,

                        'store_id' =>
                            $storeId,

                        'store_passwd' =>
                            $storePassword,

                        'format' =>
                            'json',
                    ]
                );

            if (!$response->successful()) {

                return null;
            }

            $data =
                $response->json();

            return is_array($data)
                ? $data
                : null;

        } catch (\Throwable $e) {

            return null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | RESTORE STOCK AND DELETE ORDER
    |--------------------------------------------------------------------------
    */

    private function restoreStockAndDeleteOrder(
        ?Order $order
    ): void {

        if (!$order) {

            return;
        }

        try {

            DB::transaction(function () use ($order) {

                $order->refresh();

                /*
                |--------------------------------------------------------------------------
                | DO NOT RESTORE IF PAYMENT IS PAID
                |--------------------------------------------------------------------------
                */

                if (
                    $order->payment_status === 'paid'
                ) {

                    return;
                }

                /*
                |--------------------------------------------------------------------------
                | GET ORDER ITEMS
                |--------------------------------------------------------------------------
                */

                $items =
                    OrderItem::where(
                        'order_id',
                        $order->id
                    )->get();

                /*
                |--------------------------------------------------------------------------
                | RESTORE STOCK
                |--------------------------------------------------------------------------
                */

                foreach ($items as $item) {

                    $product = Product::where(
                        'id',
                        $item->product_id
                    )
                        ->lockForUpdate()
                        ->first();

                    if ($product) {

                        $product->increment(
                            'stock',
                            $item->quantity
                        );
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | DELETE ORDER ITEMS
                |--------------------------------------------------------------------------
                */

                OrderItem::where(
                    'order_id',
                    $order->id
                )->delete();

                /*
                |--------------------------------------------------------------------------
                | DELETE ORDER
                |--------------------------------------------------------------------------
                */

                $order->delete();
            });

        } catch (\Throwable $e) {

            /*
            |--------------------------------------------------------------------------
            | DO NOT BREAK PAYMENT FLOW
            |--------------------------------------------------------------------------
            */

        }
    }

    /*
    |--------------------------------------------------------------------------
    | MARK PAYMENT FAILED + RESTORE STOCK
    |--------------------------------------------------------------------------
    */

    private function markPaymentFailedAndRestoreStock(
        Order $order
    ): void {

        if (
            $order->payment_status === 'paid'
        ) {

            return;
        }

        $this->restoreStockAndDeleteOrder(
            $order
        );
    }

    /*
    |--------------------------------------------------------------------------
    | FRONTEND REDIRECT
    |--------------------------------------------------------------------------
    */

    private function redirectToFrontend(
        string $status,
        ?int $orderId = null
    ) {

        $frontendUrl =
            env(
                'FRONTEND_URL',
                'http://localhost:5173'
            );

        $url =
            rtrim(
                $frontendUrl,
                '/'
            ) .
            '/order-success?payment=' .
            urlenCode($status);

        if ($orderId) {

            $url .=
                '&order_id=' .
                urlenCode($orderId);
        }

        return redirect()->away($url);
    }
}