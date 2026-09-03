<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Brand;
use App\Models\User;
use App\Models\RefundRequest;
use App\Models\ServiceBooking;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Admin Dashboard Statistics
     */
    public function index(Request $request)
    {
        // Only admin can access dashboard
        if (
            !$request->user() ||
            $request->user()->role !== 'admin'
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        /*
        |--------------------------------------------------------------------------
        | Today's Sales
        |--------------------------------------------------------------------------
        */

        $todaySales = Order::whereDate(
                'created_at',
                today()
            )
            ->where(
                'order_status',
                '!=',
                'cancelled'
            )
            ->sum('total_amount');


        /*
        |--------------------------------------------------------------------------
        | Total Orders
        |--------------------------------------------------------------------------
        */

        $totalOrders = Order::where(
            'order_status',
            '!=',
            'cancelled'
        )->count();


        /*
        |--------------------------------------------------------------------------
        | Active Customers
        |--------------------------------------------------------------------------
        */

        $activeCustomers = User::where(
            'role',
            'customer'
        )
            ->where(
                'status',
                'active'
            )
            ->count();


        /*
        |--------------------------------------------------------------------------
        | Refund Requests
        |--------------------------------------------------------------------------
        */

        $refundRequests = RefundRequest::where(
            'status',
            'pending'
        )->count();


        /*
        |--------------------------------------------------------------------------
        | Today's Services
        |--------------------------------------------------------------------------
        |
        | ServiceBooking uses "booking_status", not "status".
        |
        */

        $todaysServices = ServiceBooking::whereDate(
                'created_at',
                today()
            )
            ->where(
                'booking_status',
                '!=',
                'cancelled'
            )
            ->count();


        /*
        |--------------------------------------------------------------------------
        | Total Products
        |--------------------------------------------------------------------------
        */

        $totalProducts = Product::count();


        /*
        |--------------------------------------------------------------------------
        | Total Brands
        |--------------------------------------------------------------------------
        */

        $totalBrands = Brand::count();


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([
            'success' => true,

            'dashboard' => [
                'today_sales' => (float) $todaySales,

                'total_orders' => $totalOrders,

                'active_customers' => $activeCustomers,

                'refund_requests' => $refundRequests,

                'todays_services' => $todaysServices,

                'total_products' => $totalProducts,

                'total_brands' => $totalBrands,
            ],
        ]);
    }
}