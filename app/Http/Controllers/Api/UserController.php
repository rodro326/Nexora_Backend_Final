<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * Display all customers.
     */
    public function index()
    {
        $customers = User::where('role', 'customer')
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'data' => $customers,
        ]);
    }

    /**
     * Display a single customer.
     */
    public function show(User $user)
    {
        if ($user->role !== 'customer') {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $user,
        ]);
    }

    /**
     * Update customer.
     */
    public function update(Request $request, User $user)
    {
        if ($user->role !== 'customer') {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
        ]);

        $user->update([
            'name' => $request->name,
            'email' => $request->email,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Customer updated successfully.',
            'data' => $user,
        ]);
    }

    /**
     * Delete customer.
     */
    public function destroy(User $user)
    {
        if ($user->role !== 'customer') {
            return response()->json([
                'success' => false,
                'message' => 'Customer not found.',
            ], 404);
        }

        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'Customer deleted successfully.',
        ]);
    }
    /**
 * Toggle customer account status.
 */
public function toggleStatus(User $user)
{
    if ($user->role !== 'customer') {
        return response()->json([
            'success' => false,
            'message' => 'Customer not found.',
        ], 404);
    }

    $user->status = $user->status === 'active'
        ? 'blocked'
        : 'active';

    $user->save();

    return response()->json([
        'success' => true,
        'message' => 'Customer status updated successfully.',
        'data' => $user,
    ]);
}
}