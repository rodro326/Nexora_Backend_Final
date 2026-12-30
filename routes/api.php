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
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\AiController;
use App\Http\Controllers\Api\ServiceBookingController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\TechnicianAuthController;
use App\Http\Controllers\TechnicianController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\SSLCommerzController;


// =========================================================
// Authentication
// =========================================================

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

Route::post(
    '/forgot-password',
    [AuthController::class, 'forgotPassword']
);

Route::post(
    '/reset-password',
    [AuthController::class, 'resetPassword']
);


// =========================================================
// Technician Authentication
// =========================================================

Route::post(
    '/technician/login',
    [TechnicianAuthController::class, 'login']
);


// =========================================================
// Categories
// =========================================================

Route::apiResource(
    'categories',
    CategoryController::class
);


// =========================================================
// Brands
// =========================================================

Route::apiResource(
    'brands',
    BrandController::class
);


// =========================================================
// Products
// =========================================================

Route::apiResource(
    'products',
    ProductController::class
);


// =========================================================
// Category Products
// =========================================================

Route::get(
    '/categories/{category}/products',
    [ProductController::class, 'categoryProducts']
);


// =========================================================
// Inventories
// =========================================================

Route::apiResource(
    'inventories',
    InventoryController::class
);


// =========================================================
// Users
// =========================================================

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


// =========================================================
// Technicians
// =========================================================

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


// =========================================================
// AI
// =========================================================

Route::post(
    '/ai/chat',
    [AiController::class, 'chat']
);

Route::post(
    '/ai/recommendation',
    [AiController::class, 'recommendation']
);


// =========================================================
// Public Reviews
// =========================================================

Route::get(
    '/reviews',
    [ReviewController::class, 'index']
);


// =========================================================
// SSL COMMERZ CALLBACKS
// =========================================================

Route::post(
    '/sslcommerz/success',
    [SSLCommerzController::class, 'success']
);

Route::post(
    '/sslcommerz/fail',
    [SSLCommerzController::class, 'fail']
);

Route::post(
    '/sslcommerz/cancel',
    [SSLCommerzController::class, 'cancel']
);


// =========================================================
// Protected Routes
// =========================================================

Route::middleware('auth:sanctum')->group(function () {

    // =====================================================
    // SSL COMMERZ PAYMENT INITIATION
    // =====================================================

    Route::post(
        '/sslcommerz/initiate',
        [SSLCommerzController::class, 'initiate']
    );


    // =====================================================
    // Admin Dashboard
    // =====================================================

    Route::get(
        '/admin/dashboard',
        [DashboardController::class, 'index']
    );


    // =====================================================
    // Admin Notifications
    // =====================================================

    Route::get(
        '/admin/notifications',
        [NotificationController::class, 'index']
    );

    Route::patch(
        '/admin/notifications/{id}/read',
        [NotificationController::class, 'markAsRead']
    );

    Route::patch(
        '/admin/notifications/read-all',
        [NotificationController::class, 'markAllAsRead']
    );

    // =====================================================
    // Customer Notifications
    // =====================================================

    Route::get(
        '/notifications',
        [NotificationController::class, 'customerIndex']
    );

    Route::patch(
        '/notifications/{id}/read',
        [NotificationController::class, 'customerMarkAsRead']
    );


    // =====================================================
    // Logout
    // =====================================================

    Route::post(
        '/logout',
        [AuthController::class, 'logout']
    );


    // =====================================================
    // Reviews
    // =====================================================

    Route::post(
        '/reviews',
        [ReviewController::class, 'store']
    );


    // =====================================================
    // Current User
    // =====================================================

    Route::get(
        '/user',
        function (Request $request) {

            return response()->json([

                'success' => true,

                'user' =>
                    $request->user(),

            ]);
        }
    );


    // =====================================================
    // Admin Orders
    // =====================================================

    Route::get(
        '/admin/orders',
        [OrderController::class, 'adminIndex']
    );

    Route::get(
        '/admin/orders/{id}',
        [OrderController::class, 'adminShow']
    );

    Route::patch(
        '/admin/orders/{id}/assign-technician',
        [OrderController::class, 'assignTechnician']
    );

    Route::patch(
        '/admin/orders/{id}/confirm-payment',
        [OrderController::class, 'confirmPayment']
    );

    Route::patch(
        '/admin/orders/{id}/status',
        [OrderController::class, 'adminUpdateStatus']
    );

    // Sales Report
    Route::get(
        '/admin/sales-report',
        [DashboardController::class, 'salesReport']
    );


    // =====================================================
    // Technician Orders
    // =====================================================

    // My Assignments
    Route::get(
        '/technician/assignments',
        [OrderController::class, 'technicianAssignments']
    );


    // Assignment Details
    Route::get(
        '/technician/orders/{id}',
        [OrderController::class, 'technicianShow']
    );


    // Technician Update Status
    Route::patch(
        '/technician/orders/{id}/status',
        [OrderController::class, 'technicianUpdateStatus']
    );


    // Technician Received
    Route::patch(
        '/technician/orders/{id}/received',
        [OrderController::class, 'technicianReceivedTask']
    );


    // =====================================================
    // Admin Payments
    // =====================================================

    Route::get(
        '/admin/payments',
        [PaymentController::class, 'adminIndex']
    );


    // =====================================================
    // Admin Refund Requests
    // =====================================================

    Route::get(
        '/admin/payments-refunds',
        [PaymentController::class, 'refunds']
    );


    // =====================================================
    // Admin Payment Confirmation
    // =====================================================

    Route::patch(
        '/admin/payments/{id}/confirm',
        [PaymentController::class, 'confirm']
    );

    Route::post(
        '/admin/payments/{id}/confirm',
        [PaymentController::class, 'confirm']
    );


    // =====================================================
    // Admin Refund Approval
    // =====================================================

    Route::patch(
        '/admin/payments/{id}/approve',
        [PaymentController::class, 'approveRefund']
    );

    Route::post(
        '/admin/payments/{id}/approve',
        [PaymentController::class, 'approveRefund']
    );


    // =====================================================
    // Admin Refund Completion
    // =====================================================

    Route::patch(
        '/admin/payments/{id}/refund',
        [PaymentController::class, 'refund']
    );

    Route::post(
        '/admin/payments/{id}/refund',
        [PaymentController::class, 'refund']
    );


    // =====================================================
    // Admin Service Bookings
    // =====================================================

    Route::get(
        '/admin/service-bookings',
        [ServiceBookingController::class, 'adminIndex']
    );

    Route::patch(
        '/admin/service-bookings/{id}/assign-technician',
        [ServiceBookingController::class, 'assignTechnician']
    );

    Route::patch(
        '/admin/service-bookings/{id}/status',
        [ServiceBookingController::class, 'updateStatus']
    );


    // =====================================================
    // Customer Orders
    // =====================================================

    Route::get(
        '/orders',
        [OrderController::class, 'index']
    );

    Route::post(
        '/orders',
        [OrderController::class, 'store']
    );

    Route::get(
        '/orders/{id}',
        [OrderController::class, 'show']
    );


    // =====================================================
    // Customer Order Update
    // =====================================================

    Route::put(
        '/orders/{id}',
        [OrderController::class, 'update']
    );

    Route::patch(
        '/orders/{id}',
        [OrderController::class, 'update']
    );


    // =====================================================
    // Cancel COD Order
    // =====================================================

    Route::post(
        '/orders/{id}/cancel',
        [OrderController::class, 'cancel']
    );


    // =====================================================
    // Online Payment Refund
    // =====================================================

    Route::post(
        '/orders/{id}/refund',
        [OrderController::class, 'refund']
    );


    // =====================================================
    // Customer Service Bookings
    // =====================================================

    Route::post(
        '/service-bookings',
        [ServiceBookingController::class, 'store']
    );

    Route::get(
        '/service-bookings',
        [ServiceBookingController::class, 'index']
    );

    Route::get(
        '/service-bookings/{id}',
        [ServiceBookingController::class, 'show']
    );


    // =====================================================
    // Cancel Service Booking
    // =====================================================

    Route::post(
        '/service-bookings/{id}/cancel',
        [ServiceBookingController::class, 'cancel']
    );


    // =====================================================
    // Technician Service Bookings
    // =====================================================

    // View Assigned Service Requests
    Route::get(
        '/technician/service-bookings',
        [ServiceBookingController::class, 'technicianIndex']
    );


    // Technician Update Service Request Status
    Route::patch(
        '/technician/service-bookings/{id}/status',
        [ServiceBookingController::class, 'technicianUpdateStatus']
    );

});