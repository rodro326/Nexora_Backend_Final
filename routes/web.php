<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return response()->json([
        'message' => 'Nexora Mobile Backend API is running.'
    ]);
});