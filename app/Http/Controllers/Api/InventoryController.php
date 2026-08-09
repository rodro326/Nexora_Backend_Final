<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInventoryRequest;
use App\Models\Inventory;
use Illuminate\Http\JsonResponse;

class InventoryController extends Controller
{
    /**
     * Display all inventories
     */
    public function index(): JsonResponse
    {
        $inventories = Inventory::with('product')->latest()->get();

        return response()->json([
            'success' => true,
            'message' => 'Inventories fetched successfully.',
            'data' => $inventories,
        ], 200);
    }
    /**
 * Store a newly created inventory
 */
public function store(StoreInventoryRequest $request): JsonResponse
{
    $inventory = Inventory::create([

        'product_id' => $request->product_id,

        'current_stock' => $request->current_stock,

        'minimum_stock' => $request->minimum_stock,

        'maximum_stock' => $request->maximum_stock,

        'status' => $request->status,

    ]);

    return response()->json([

        'success' => true,

        'message' => 'Inventory created successfully.',

        'data' => $inventory,

    ], 201);
}
/**
 * Display the specified inventory
 */
public function show(string $id): JsonResponse
{
    $inventory = Inventory::with('product')->find($id);

    if (!$inventory) {

        return response()->json([
            'success' => false,
            'message' => 'Inventory not found.',
        ], 404);
    }

    return response()->json([
        'success' => true,
        'data' => $inventory,
    ], 200);
}
/**
 * Update the specified inventory
 */
public function update(StoreInventoryRequest $request, string $id): JsonResponse
{
    $inventory = Inventory::find($id);

    if (!$inventory) {

        return response()->json([
            'success' => false,
            'message' => 'Inventory not found.',
        ], 404);
    }

    $inventory->update([

        'product_id' => $request->product_id,

        'current_stock' => $request->current_stock,

        'minimum_stock' => $request->minimum_stock,

        'maximum_stock' => $request->maximum_stock,

        'status' => $request->status,

    ]);

    return response()->json([

        'success' => true,

        'message' => 'Inventory updated successfully.',

        'data' => $inventory,

    ], 200);
}
/**
 * Delete the specified inventory
 */
public function destroy(string $id): JsonResponse
{
    $inventory = Inventory::find($id);

    if (!$inventory) {

        return response()->json([
            'success' => false,
            'message' => 'Inventory not found.',
        ], 404);
    }

    $inventory->delete();

    return response()->json([
        'success' => true,
        'message' => 'Inventory deleted successfully.',
    ], 200);
}

}