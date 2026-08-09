<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\VerifyOtpRequest;
use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

class AuthController extends Controller
{
    /**
     * Register User
     */
    public function register(RegisterRequest $request)
    {
        $otp = rand(100000, 999999);

        $user = User::create([
            'name'          => $request->name,
            'email'         => $request->email,
            'password'      => Hash::make($request->password),
            'otp'           => $otp,
            'otp_expire_at' => now()->addMinutes(10),
        ]);

        Mail::to($user->email)->send(new OtpMail($otp));

        return response()->json([
            'success' => true,
            'message' => 'Registration successful.',
            'user'    => $user,
        ], 201);
    }

    /**
     * Login User
     */
    public function login(LoginRequest $request)
    {
        $user = User::where('email', $request->email)->first();

        // Invalid email or password
        if (!$user || !Hash::check($request->password, $user->password)) {

            return response()->json([
                'success' => false,
                'message' => 'Invalid email or password.',
            ], 401);

        }

        // Email not verified
        if (!$user->email_verified_at) {

            return response()->json([
                'success' => false,
                'message' => 'Please verify your email first.',
            ], 403);

        }

        // Account blocked
        if ($user->status === 'blocked') {

            return response()->json([
                'success' => false,
                'message' => 'Your account has been blocked by the administrator.',
            ], 403);

        }

        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login successful.',
            'token'   => $token,
            'user'    => $user,
        ]);
    }

    /**
     * Verify OTP
     */
    public function verifyOtp(VerifyOtpRequest $request)
    {
        $user = User::where('email', $request->email)->first();

        if (!$user) {

            return response()->json([
                'success' => false,
                'message' => 'User not found.',
            ], 404);

        }

        if ($user->otp != $request->otp) {

            return response()->json([
                'success' => false,
                'message' => 'Invalid OTP.',
            ], 400);

        }

        if (now()->greaterThan($user->otp_expire_at)) {

            return response()->json([
                'success' => false,
                'message' => 'OTP has expired.',
            ], 400);

        }

        $user->update([
            'otp'               => null,
            'otp_expire_at'     => null,
            'email_verified_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Email verified successfully.',
        ]);
    }

    /**
     * Logout User
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout successful.',
        ]);
    }
}