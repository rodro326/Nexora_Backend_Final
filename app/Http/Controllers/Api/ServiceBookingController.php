<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ServiceBookingController extends Controller
{
    /**
     * Customer: create service booking
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'service_type' => [
                'required',
                'string',
                'max:255',
            ],

            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],

            'address' => [
                'required',
                'string',
                'max:2000',
            ],

            'problem_description' => [
                'nullable',
                'string',
                'max:3000',
            ],

            'service_fee' => [
                'required',
                'numeric',
                'min:0',
            ],

            'payment_method' => [
                'required',
                'in:card,cod',
            ],

            'payment_status' => [
                'nullable',
                'in:pending,paid,failed,refunded',
            ],
        ]);

        // =====================================================
        // CREATE UNIQUE BOOKING NUMBER
        // =====================================================

        do {
            $bookingNumber =
                'SR-' .
                now()->format('Ymd') .
                '-' .
                strtoupper(Str::random(6));

        } while (
            ServiceBooking::where(
                'booking_number',
                $bookingNumber
            )->exists()
        );

        // =====================================================
        // CREATE SERVICE BOOKING
        // =====================================================

        $booking = ServiceBooking::create([
            'booking_number' =>
                $bookingNumber,

            'customer_id' =>
                $request->user()->id,

            'service_type' =>
                $validated['service_type'],

            'problem_description' =>
                $validated['problem_description'] ?? null,

            'service_fee' =>
                $validated['service_fee'],

            'phone' =>
                $validated['phone'] ?? null,

            'address' =>
                $validated['address'],

            'payment_method' =>
                $validated['payment_method'],

            'payment_status' =>
                $validated['payment_status'] ?? 'pending',

            'booking_status' =>
                'pending',

            'technician_id' =>
                null,

            'admin_notes' =>
                null,

            'technician_notes' =>
                null,
        ]);

        // =====================================================
        // RETURN CREATED BOOKING
        // =====================================================

        return response()->json([
            'success' => true,

            'message' =>
                'Service booking created successfully.',

            'booking' =>
                $booking->load([
                    'customer',
                    'technician',
                ]),
        ], 201);
    }


    /**
     * Customer: view own active service bookings
     *
     * Cancelled bookings are intentionally excluded
     * from the customer booking list.
     */
    public function index(Request $request)
    {
        $bookings = ServiceBooking::with([
            'technician',
        ])
            ->where(
                'customer_id',
                $request->user()->id
            )
            ->where(
                'booking_status',
                '!=',
                'cancelled'
            )
            ->latest()
            ->get();

        return response()->json([
            'success' => true,

            'bookings' =>
                $bookings,
        ]);
    }


    /**
     * Customer: view one own service booking
     *
     * Cancelled booking is not returned here either.
     */
    public function show(
        Request $request,
        string $id
    ) {
        $booking = ServiceBooking::with([
            'customer',
            'technician',
        ])
            ->where(
                'customer_id',
                $request->user()->id
            )
            ->where(
                'booking_status',
                '!=',
                'cancelled'
            )
            ->findOrFail($id);

        return response()->json([
            'success' => true,

            'booking' =>
                $booking,
        ]);
    }


    /**
     * Customer: cancel own service booking
     *
     * Customer can cancel only:
     *
     * 1. Their own booking
     * 2. While booking status is pending
     * 3. Within 30 minutes of creation
     */
    public function cancel(
        Request $request,
        string $id
    ) {
        // =====================================================
        // FIND CUSTOMER'S OWN BOOKING
        // =====================================================

        $booking = ServiceBooking::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);


        // =====================================================
        // ALREADY CANCELLED
        // =====================================================

        if (
            $booking->booking_status === 'cancelled'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'This service request has already been cancelled.',

                'eligible' =>
                    false,
            ], 422);
        }


        // =====================================================
        // ONLY PENDING CAN BE CANCELLED
        // =====================================================

        if (
            $booking->booking_status !== 'pending'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'This service request can no longer be cancelled because it is already ' .
                    $booking->booking_status . '.',

                'eligible' =>
                    false,
            ], 422);
        }


        // =====================================================
        // CHECK CREATED TIME
        // =====================================================

        $elapsedSeconds =
            $booking->created_at->diffInSeconds(now());


        // =====================================================
        // 30 MINUTE CANCELLATION LIMIT
        // =====================================================

        if (
            $elapsedSeconds > 1800
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'The 30-minute cancellation period has expired.',

                'eligible' =>
                    false,
            ], 422);
        }


        // =====================================================
        // CANCEL BOOKING
        // =====================================================

        $booking->update([
            'booking_status' =>
                'cancelled',
        ]);


        // =====================================================
        // RETURN SUCCESS
        // =====================================================

        return response()->json([
            'success' => true,

            'message' =>
                'Service request cancelled successfully.',

            'eligible' =>
                false,

            'booking' =>
                $booking->load([
                    'customer',
                    'technician',
                ]),
        ]);
    }


    // =========================================================
    // ADMIN SERVICE BOOKINGS
    // =========================================================


    /**
     * Admin: view all service bookings
     *
     * Cancelled bookings remain visible to admin
     * for history and record keeping.
     */
    public function adminIndex(Request $request)
    {
        // =====================================================
        // ADMIN CHECK
        // =====================================================

        if (
            $request->user()->role !== 'admin'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Unauthorized.',
            ], 403);
        }


        // =====================================================
        // GET ALL BOOKINGS
        // =====================================================

        $bookings = ServiceBooking::with([
            'customer',
            'technician',
        ])
            ->latest()
            ->get();


        return response()->json([
            'success' => true,

            'bookings' =>
                $bookings,
        ]);
    }


    /**
     * Admin: assign technician to service booking
     */
    public function assignTechnician(
        Request $request,
        string $id
    ) {
        // =====================================================
        // ADMIN CHECK
        // =====================================================

        if (
            $request->user()->role !== 'admin'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Unauthorized.',
            ], 403);
        }


        // =====================================================
        // VALIDATE TECHNICIAN
        // =====================================================

        $validated = $request->validate([
            'technician_id' => [
                'required',
                'integer',
                'exists:technicians,id',
            ],
        ]);


        // =====================================================
        // FIND BOOKING
        // =====================================================

        $booking =
            ServiceBooking::findOrFail($id);


        // =====================================================
        // DO NOT ASSIGN CANCELLED BOOKING
        // =====================================================

        if (
            $booking->booking_status === 'cancelled'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'A cancelled service booking cannot be assigned.',
            ], 422);
        }


        // =====================================================
        // FIND TECHNICIAN
        // =====================================================

        $technician =
            Technician::find(
                $validated['technician_id']
            );


        // =====================================================
        // CHECK TECHNICIAN STATUS
        // =====================================================

        if (
            !$technician ||
            $technician->status !== 'active'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Selected technician is not active.',
            ], 422);
        }


        // =====================================================
        // ASSIGN TECHNICIAN
        // =====================================================

        $booking->update([
            'technician_id' =>
                $validated['technician_id'],

            'booking_status' =>
                'assigned',
        ]);


        // =====================================================
        // RETURN UPDATED BOOKING
        // =====================================================

        return response()->json([
            'success' => true,

            'message' =>
                'Technician assigned successfully.',

            'booking' =>
                $booking->load([
                    'customer',
                    'technician',
                ]),
        ]);
    }


    /**
     * Admin: update service booking status
     */
    public function updateStatus(
        Request $request,
        string $id
    ) {
        // =====================================================
        // ADMIN CHECK
        // =====================================================

        if (
            $request->user()->role !== 'admin'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'Unauthorized.',
            ], 403);
        }


        // =====================================================
        // VALIDATE STATUS
        // =====================================================

        $validated = $request->validate([
            'status' => [
                'required',
                'in:pending,confirmed,assigned,processing,on_the_way,working,completed,cancelled',
            ],

            'admin_notes' => [
                'nullable',
                'string',
                'max:3000',
            ],
        ]);


        // =====================================================
        // FIND BOOKING
        // =====================================================

        $booking =
            ServiceBooking::findOrFail($id);


        // =====================================================
        // PREVENT PROCESSING WITHOUT TECHNICIAN
        // =====================================================

        if (
            in_array(
                $validated['status'],
                [
                    'processing',
                    'on_the_way',
                    'working',
                    'completed',
                ]
            )
            &&
            !$booking->technician_id
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'A technician must be assigned before starting or completing the service.',
            ], 422);
        }


        // =====================================================
        // PREVENT CHANGING COMPLETED BOOKING
        // =====================================================

        if (
            $booking->booking_status === 'completed'
            &&
            $validated['status'] !== 'completed'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'A completed service booking cannot be changed.',
            ], 422);
        }


        // =====================================================
        // PREVENT CHANGING CANCELLED BOOKING
        // =====================================================

        if (
            $booking->booking_status === 'cancelled'
            &&
            $validated['status'] !== 'cancelled'
        ) {
            return response()->json([
                'success' => false,

                'message' =>
                    'A cancelled service booking cannot be changed.',
            ], 422);
        }


        // =====================================================
        // UPDATE BOOKING
        // =====================================================

        $booking->update([
            'booking_status' =>
                $validated['status'],

            'admin_notes' =>
                array_key_exists(
                    'admin_notes',
                    $validated
                )
                    ? $validated['admin_notes']
                    : $booking->admin_notes,
        ]);


        // =====================================================
        // RETURN UPDATED BOOKING
        // =====================================================

        return response()->json([
            'success' => true,

            'message' =>
                'Service booking status updated successfully.',

            'booking' =>
                $booking->load([
                    'customer',
                    'technician',
                ]),
        ]);
    }
}