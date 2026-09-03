<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TechnicianAuthController extends Controller
{
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $technician = Technician::where('email', $request->email)->first();

        if (!$technician || !Hash::check($request->password, $technician->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);
        }

        if ($technician->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Your technician account is not active.',
            ], 403);
        }

        $token = $technician->createToken('technician_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Technician login successful.',
            'token' => $token,
            'user' => $technician,
        ]);
    }
}