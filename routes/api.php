<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\ServiceBookingController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\TechnicianController;


// =====================================================
// AUTHENTICATION
// =====================================================

Route::post(
    '/register',
    [AuthController::class, 'register']
);

Route::post(
    '/login',
    [AuthController::class, 'login']
);

Route::post(
    '/verify-otp',
    [AuthController::class, 'verifyOtp']
);


// =====================================================
// CATEGORIES
// =====================================================

Route::apiResource(
    'categories',
    CategoryController::class
);


// =====================================================
// BRANDS
// =====================================================

Route::apiResource(
    'brands',
    BrandController::class
);


// =====================================================
// PRODUCTS
// =====================================================

Route::apiResource(
    'products',
    ProductController::class
);


// =====================================================
// CATEGORY PRODUCTS
// =====================================================

Route::get(
    '/categories/{category}/products',
    [ProductController::class, 'categoryProducts']
);


// =====================================================
// INVENTORIES
// =====================================================

Route::apiResource(
    'inventories',
    InventoryController::class
);


// =====================================================
// USER / CUSTOMER MANAGEMENT
// =====================================================

Route::get(
    '/users',
    [UserController::class, 'index']
);

Route::get(
    '/users/{user}',
    [UserController::class, 'show']
);

Route::put(
    '/users/{user}',
    [UserController::class, 'update']
);

Route::delete(
    '/users/{user}',
    [UserController::class, 'destroy']
);

Route::patch(
    '/users/{user}/status',
    [UserController::class, 'toggleStatus']
);


// =====================================================
// TECHNICIAN APIs
// =====================================================

Route::get(
    '/technicians',
    [TechnicianController::class, 'index']
);

Route::post(
    '/technicians',
    [TechnicianController::class, 'store']
);

Route::get(
    '/technicians/{id}',
    [TechnicianController::class, 'show']
);

Route::put(
    '/technicians/{id}',
    [TechnicianController::class, 'update']
);

Route::delete(
    '/technicians/{id}',
    [TechnicianController::class, 'destroy']
);


// =====================================================
// AI APIs
// =====================================================

Route::post(
    '/ai/chat',
    [AiController::class, 'chat']
);

Route::post(
    '/ai/recommendation',
    [AiController::class, 'recommendation']
);


// =====================================================
// PROTECTED APIs
// =====================================================

Route::middleware('auth:sanctum')->group(function () {

    // =================================================
    // AUTH
    // =================================================

    Route::post(
        '/logout',
        [AuthController::class, 'logout']
    );


    // =================================================
    // CURRENT LOGGED-IN USER
    // =================================================

    Route::get(
        '/user',
        function (Request $request) {

            return response()->json([
                'success' => true,
                'user' => $request->user(),
            ]);

        }
    );


    // =================================================
    // ADMIN ORDERS
    // =================================================

    // Admin: view all orders
    Route::get(
        '/admin/orders',
        [OrderController::class, 'adminIndex']
    );


    // Admin: confirm online payment for an order
    Route::patch(
        '/admin/orders/{id}/confirm-payment',
        [OrderController::class, 'confirmPayment']
    );


    // =================================================
    // ADMIN PAYMENTS
    // =================================================

    // Admin: view all payments
    Route::get(
        '/admin/payments',
        [PaymentController::class, 'adminIndex']
    );


    // =================================================
    // ADMIN REFUND REQUESTS
    // =================================================

    // Admin: view all customer refund requests
    Route::get(
        '/admin/payments-refunds',
        [PaymentController::class, 'refunds']
    );


    // =================================================
    // ADMIN PAYMENT CONFIRMATION
    // =================================================

    // Admin: confirm online payment

    Route::patch(
        '/admin/payments/{id}/confirm',
        [PaymentController::class, 'confirm']
    );

    Route::post(
        '/admin/payments/{id}/confirm',
        [PaymentController::class, 'confirm']
    );


    // =================================================
    // ADMIN REFUND APPROVAL
    // =================================================

    // Admin: approve customer refund request
    //
    // IMPORTANT:
    // এখানে {id} হলো RefundRequest ID.
    //
    // Example:
    //
    // RefundRequest ID = 3
    //
    // PATCH /api/admin/payments/3/approve
    //
    // অথবা
    //
    // POST /api/admin/payments/3/approve

    Route::patch(
        '/admin/payments/{id}/approve',
        [PaymentController::class, 'approveRefund']
    );

    Route::post(
        '/admin/payments/{id}/approve',
        [PaymentController::class, 'approveRefund']
    );


    // =================================================
    // ADMIN REFUND COMPLETION
    // =================================================

    // Admin: complete approved refund
    //
    // IMPORTANT:
    // এখানে {id} হলো RefundRequest ID.
    //
    // Example:
    //
    // RefundRequest ID = 3
    //
    // PATCH /api/admin/payments/3/refund
    //
    // অথবা
    //
    // POST /api/admin/payments/3/refund

    Route::patch(
        '/admin/payments/{id}/refund',
        [PaymentController::class, 'refund']
    );

    Route::post(
        '/admin/payments/{id}/refund',
        [PaymentController::class, 'refund']
    );


    // =================================================
    // ADMIN SERVICE BOOKINGS
    // =================================================

    // Admin: view all service bookings
    Route::get(
        '/admin/service-bookings',
        [ServiceBookingController::class, 'adminIndex']
    );


    // Admin: assign technician
    Route::patch(
        '/admin/service-bookings/{id}/assign-technician',
        [ServiceBookingController::class, 'assignTechnician']
    );


    // Admin: update service booking status
    Route::patch(
        '/admin/service-bookings/{id}/status',
        [ServiceBookingController::class, 'updateStatus']
    );


    // =================================================
    // CUSTOMER ORDERS
    // =================================================

    // Customer: view all own orders
    Route::get(
        '/orders',
        [OrderController::class, 'index']
    );


    // Customer: create order
    Route::post(
        '/orders',
        [OrderController::class, 'store']
    );


    // Customer: view specific order
    Route::get(
        '/orders/{id}',
        [OrderController::class, 'show']
    );


    // =================================================
    // COD ORDER CANCELLATION
    // =================================================

    // Customer: cancel COD order
    Route::post(
        '/orders/{id}/cancel',
        [OrderController::class, 'cancel']
    );


    // =================================================
    // ONLINE PAYMENT REFUND REQUEST
    // =================================================

    // Customer: request refund for online payment
    Route::post(
        '/orders/{id}/refund',
        [OrderController::class, 'refund']
    );


    // =================================================
    // CUSTOMER SERVICE BOOKINGS
    // =================================================

    // Customer: create service booking
    Route::post(
        '/service-bookings',
        [ServiceBookingController::class, 'store']
    );


    // Customer: view all own service bookings
    Route::get(
        '/service-bookings',
        [ServiceBookingController::class, 'index']
    );


    // Customer: view one own service booking
    Route::get(
        '/service-bookings/{id}',
        [ServiceBookingController::class, 'show']
    );


    // =================================================
    // CUSTOMER SERVICE BOOKING CANCELLATION
    // =================================================

    // Customer: cancel service request
    // within 30 minutes of creation.

    Route::post(
        '/service-bookings/{id}/cancel',
        [ServiceBookingController::class, 'cancel']
    );

});