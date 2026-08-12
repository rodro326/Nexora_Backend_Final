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
// PUBLIC APIs
// =====================================================

// Categories
Route::apiResource(
    'categories',
    CategoryController::class
);


// Brands
Route::apiResource(
    'brands',
    BrandController::class
);


// Products
Route::apiResource(
    'products',
    ProductController::class
);


// Category Products
Route::get(
    '/categories/{category}/products',
    [ProductController::class, 'categoryProducts']
);


// Inventories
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

    Route::get('/user', function (Request $request) {

        return $request->user();

    });


    // =================================================
    // ADMIN ORDERS
    // =================================================

    // Get all orders for Admin Panel
    Route::get(
        '/admin/orders',
        [OrderController::class, 'adminIndex']
    );


    // =================================================
    // CUSTOMER ORDERS
    // =================================================

    // Get logged-in customer's orders
    Route::get(
        '/orders',
        [OrderController::class, 'index']
    );


    // Create new order
    Route::post(
        '/orders',
        [OrderController::class, 'store']
    );


    // Get one specific customer order
    Route::get(
        '/orders/{id}',
        [OrderController::class, 'show']
    );


    // =================================================
    // COD ORDER CANCELLATION
    // =================================================

    // Customer can cancel eligible COD order
    Route::post(
        '/orders/{id}/cancel',
        [OrderController::class, 'cancel']
    );


    // =================================================
    // ONLINE PAYMENT REFUND
    // =================================================

    // Customer can request refund for eligible online order
    Route::post(
        '/orders/{id}/refund',
        [OrderController::class, 'refund']
    );

});