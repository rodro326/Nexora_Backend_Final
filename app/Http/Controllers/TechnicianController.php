<?php

namespace App\Http\Controllers;

use App\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class TechnicianController extends Controller
{
    /**
     * Get all technicians
     */
    public function index()
    {
        $technicians = Technician::latest()->get();

        return response()->json([
            'success' => true,
            'message' => 'Technicians retrieved successfully.',
            'data' => $technicians,
        ], 200);
    }

    /**
     * Create a new technician
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:technicians,email',
            'phone' => 'nullable|string|max:30',
            'password' => 'required|string|min:6',
            'specialization' => 'nullable|string|max:255',
            'address' => 'nullable|string',
            'status' => 'nullable|in:active,inactive',
        ]);

        $technician = Technician::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'password' => Hash::make($validated['password']),
            'specialization' => $validated['specialization'] ?? null,
            'address' => $validated['address'] ?? null,
            'status' => $validated['status'] ?? 'active',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Technician created successfully.',
            'data' => $technician,
        ], 201);
    }

    /**
     * Get one technician
     */
    public function show($id)
    {
        $technician = Technician::find($id);

        if (!$technician) {
            return response()->json([
                'success' => false,
                'message' => 'Technician not found.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Technician retrieved successfully.',
            'data' => $technician,
        ], 200);
    }

    /**
     * Update technician
     */
    public function update(Request $request, $id)
    {
        $technician = Technician::find($id);

        if (!$technician) {
            return response()->json([
                'success' => false,
                'message' => 'Technician not found.',
            ], 404);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|max:255',

            'email' => 'sometimes|required|email|unique:technicians,email,' . $id,

            'phone' => 'nullable|string|max:30',

            'password' => 'nullable|string|min:6',

            'specialization' => 'nullable|string|max:255',

            'address' => 'nullable|string',

            'status' => 'nullable|in:active,inactive',
        ]);

        if (isset($validated['name'])) {
            $technician->name = $validated['name'];
        }

        if (isset($validated['email'])) {
            $technician->email = $validated['email'];
        }

        if (array_key_exists('phone', $validated)) {
            $technician->phone = $validated['phone'];
        }

        if (isset($validated['password'])) {
            $technician->password = Hash::make(
                $validated['password']
            );
        }

        if (array_key_exists('specialization', $validated)) {
            $technician->specialization =
                $validated['specialization'];
        }

        if (array_key_exists('address', $validated)) {
            $technician->address = $validated['address'];
        }

        if (isset($validated['status'])) {
            $technician->status = $validated['status'];
        }

        $technician->save();

        return response()->json([
            'success' => true,
            'message' => 'Technician updated successfully.',
            'data' => $technician,
        ], 200);
    }

    /**
     * Delete technician permanently
     */
    public function destroy($id)
    {
        $technician = Technician::find($id);

        if (!$technician) {
            return response()->json([
                'success' => false,
                'message' => 'Technician not found.',
            ], 404);
        }

        // Permanently delete technician from database
        $technician->delete();

        return response()->json([
            'success' => true,
            'message' => 'Technician deleted successfully.',
        ], 200);
    }
}