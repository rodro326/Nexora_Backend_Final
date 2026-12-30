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
use Carbon\Carbon;

class DashboardController extends Controller
{
    /**
     * Admin Dashboard Summary
     */
    public function index(Request $request)
    {
        if (!$request->user() || $request->user()->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        $todaySales = Order::whereDate('created_at', today())
            ->where('order_status', '!=', 'cancelled')
            ->sum('total_amount');

        $totalOrders = Order::where('order_status', '!=', 'cancelled')
            ->count();

        $activeCustomers = User::where('role', 'customer')
            ->where('status', 'active')
            ->count();

        $refundRequests = RefundRequest::where('status', 'pending')
            ->count();

        $todaysServices = ServiceBooking::whereDate('created_at', today())
            ->where('booking_status', '!=', 'cancelled')
            ->count();

        $totalProducts = Product::count();

        $totalBrands = Brand::count();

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

    /**
     * Admin Sales Report
     * Supports Last 7 Days and Custom Date Range
     */
    public function salesReport(Request $request)
    {
        // Admin authorization
        if (!$request->user() || $request->user()->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized.',
            ], 403);
        }

        // Default date range: Last 7 days including today
        $defaultStartDate = now()->subDays(6)->toDateString();
        $defaultEndDate = now()->toDateString();

        // Validate date filters
        $validated = $request->validate([
            'start_date' => [
                'nullable',
                'date',
            ],
            'end_date' => [
                'nullable',
                'date',
                'after_or_equal:start_date',
            ],
        ]);

        $startDate = $validated['start_date'] ?? $defaultStartDate;
        $endDate = $validated['end_date'] ?? $defaultEndDate;

        // Get orders within selected date range
        $orders = Order::with(['items.product'])
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->latest()
            ->get();

        // Total orders
        $totalOrders = $orders->count();

        // Completed and non-refunded orders
        $completedOrders = $orders->filter(function ($order) {
            return $order->order_status === 'completed'
                && $order->payment_status !== 'refunded';
        });

        // Order status counts
        $pendingOrders = $orders
            ->where('order_status', 'pending')
            ->count();

        $cancelledOrders = $orders
            ->where('order_status', 'cancelled')
            ->count();

        $refundedOrders = $orders
            ->where('payment_status', 'refunded')
            ->count();

        // Revenue calculation
        $totalRevenue = (float) $completedOrders->sum('total_amount');

        $completedCount = $completedOrders->count();

        $averageOrderValue = $completedCount > 0
            ? $totalRevenue / $completedCount
            : 0;

        // Daily sales calculation
        $dailySales = [];

        $currentDate = Carbon::parse($startDate);
        $lastDate = Carbon::parse($endDate);

        while ($currentDate->lte($lastDate)) {
            $date = $currentDate->toDateString();

            $dailyOrders = $completedOrders->filter(function ($order) use ($date) {
                return $order->created_at->toDateString() === $date;
            });

            $dailySales[] = [
                'date' => $date,
                'orders' => $dailyOrders->count(),
                'sales' => (float) $dailyOrders->sum('total_amount'),
            ];

            $currentDate->addDay();
        }

        // Product-wise sales calculation
        $productSales = [];

        foreach ($completedOrders as $order) {
            foreach ($order->items as $item) {
                $productId = $item->product_id;

                $productName = $item->product?->name ?? 'Unknown Product';

                if (!isset($productSales[$productId])) {
                    $productSales[$productId] = [
                        'product_id' => $productId,
                        'product_name' => $productName,
                        'total_quantity' => 0,
                        'total_sales' => 0,
                    ];
                }

                $productSales[$productId]['total_quantity'] += (int) $item->quantity;

                $productSales[$productId]['total_sales'] += (float) $item->subtotal;
            }
        }

        // Sort products by total sales (highest first)
        $productSales = array_values($productSales);

        usort($productSales, function ($a, $b) {
            return $b['total_sales'] <=> $a['total_sales'];
        });

        // Final response
        return response()->json([
            'success' => true,

            'filters' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],

            'summary' => [
                'total_revenue' => round($totalRevenue, 2),
                'total_orders' => $totalOrders,
                'completed_orders' => $completedCount,
                'pending_orders' => $pendingOrders,
                'cancelled_orders' => $cancelledOrders,
                'refunded_orders' => $refundedOrders,
                'average_order_value' => round($averageOrderValue, 2),
            ],

            'daily_sales' => $dailySales,

            'product_sales' => $productSales,
        ]);
    }
}