<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\BrandController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\TechnicianController;


// Authentication
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/verify-otp', [AuthController::class, 'verifyOtp']);

// Public APIs
Route::apiResource('categories', CategoryController::class);
Route::apiResource('brands', BrandController::class);
Route::apiResource('products', ProductController::class);
Route::get('/categories/{category}/products', [ProductController::class, 'categoryProducts']);
Route::apiResource('inventories', InventoryController::class);
Route::get('/users', [UserController::class, 'index']);

Route::get('/users/{user}', [UserController::class, 'show']);

Route::put('/users/{user}', [UserController::class, 'update']);

Route::delete('/users/{user}', [UserController::class, 'destroy']);
Route::patch('/users/{user}/status', [UserController::class, 'toggleStatus']);

// Technician APIs

Route::get('/technicians', [TechnicianController::class, 'index']);

Route::post('/technicians', [TechnicianController::class, 'store']);

Route::get('/technicians/{id}', [TechnicianController::class, 'show']);

Route::put('/technicians/{id}', [TechnicianController::class, 'update']);

Route::delete('/technicians/{id}', [TechnicianController::class, 'destroy']);


// Protected APIs
Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

});

