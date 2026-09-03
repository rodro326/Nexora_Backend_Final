<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ServiceBooking;
use App\Models\Technician;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ServiceBookingController extends Controller
{
    // =========================================================
    // CUSTOMER: CREATE SERVICE BOOKING
    // =========================================================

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

        /*
        |--------------------------------------------------------------------------
        | Create Booking Number
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Create Booking
        |--------------------------------------------------------------------------
        */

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


    // =========================================================
    // CUSTOMER: VIEW OWN SERVICE BOOKINGS
    // =========================================================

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


    // =========================================================
    // CUSTOMER: VIEW ONE SERVICE BOOKING
    // =========================================================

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


    // =========================================================
    // CUSTOMER: CANCEL SERVICE BOOKING
    // =========================================================

    public function cancel(
        Request $request,
        string $id
    ) {

        $booking = ServiceBooking::where(
            'customer_id',
            $request->user()->id
        )->findOrFail($id);


        /*
        |--------------------------------------------------------------------------
        | Already Cancelled
        |--------------------------------------------------------------------------
        */

        if (
            $booking->booking_status ===
            'cancelled'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'This service request has already been cancelled.',

                'eligible' =>
                    false,

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Only Pending Booking Can Be Cancelled
        |--------------------------------------------------------------------------
        */

        if (
            $booking->booking_status !==
            'pending'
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


        /*
        |--------------------------------------------------------------------------
        | Check Cancellation Time
        |--------------------------------------------------------------------------
        */

        $elapsedSeconds =
            $booking->created_at
                ->diffInSeconds(now());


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


        /*
        |--------------------------------------------------------------------------
        | Cancel Booking
        |--------------------------------------------------------------------------
        */

        $booking->update([

            'booking_status' =>
                'cancelled',

        ]);


        return response()->json([

            'success' => true,

            'message' =>
                'Service request cancelled successfully.',

            'eligible' =>
                true,

            'booking' =>
                $booking->load([
                    'customer',
                    'technician',
                ]),

        ]);
    }


    // =========================================================
    // TECHNICIAN: VIEW OWN ASSIGNED BOOKINGS
    // =========================================================

    public function technicianIndex(
        Request $request
    ) {

        /*
        |--------------------------------------------------------------------------
        | Get Logged In User
        |--------------------------------------------------------------------------
        */

        $user = $request->user();


        /*
        |--------------------------------------------------------------------------
        | Find Technician Profile By Email
        |--------------------------------------------------------------------------
        |
        | Technician login is authenticated through Sanctum.
        | The authenticated user may not be an instance of
        | the Technician model, so we find the technician
        | using the logged-in user's email.
        |
        */

        $technician = Technician::where(
            'email',
            $user->email
        )->first();


        /*
        |--------------------------------------------------------------------------
        | Technician Profile Not Found
        |--------------------------------------------------------------------------
        */

        if (!$technician) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Technician profile not found.',

                'bookings' =>
                    [],

            ], 404);
        }


        /*
        |--------------------------------------------------------------------------
        | Get Assigned Service Bookings
        |--------------------------------------------------------------------------
        */

        $bookings = ServiceBooking::with([
            'customer',
            'technician',
        ])
            ->where(
                'technician_id',
                $technician->id
            )
            ->where(
                'booking_status',
                '!=',
                'cancelled'
            )
            ->latest()
            ->get();


        /*
        |--------------------------------------------------------------------------
        | Statistics
        |--------------------------------------------------------------------------
        */

        $totalAssignments =
            $bookings->count();


        $pending =
            $bookings->where(
                'booking_status',
                'pending'
            )->count();


        $inProgress =
            $bookings->whereIn(
                'booking_status',
                [
                    'confirmed',
                    'assigned',
                    'processing',
                    'on_the_way',
                    'working',
                ]
            )->count();


        $completed =
            $bookings->where(
                'booking_status',
                'completed'
            )->count();


        /*
        |--------------------------------------------------------------------------
        | Response
        |--------------------------------------------------------------------------
        */

        return response()->json([

            'success' => true,

            'message' =>
                'Technician assignments retrieved successfully.',

            'technician' => [

                'id' =>
                    $technician->id,

                'name' =>
                    $technician->name,

                'email' =>
                    $technician->email,

                'phone' =>
                    $technician->phone,

                'specialization' =>
                    $technician->specialization,

                'status' =>
                    $technician->status,

                'picture' =>
                    $technician->picture,

            ],

            'statistics' => [

                'total' =>
                    $totalAssignments,

                'pending' =>
                    $pending,

                'in_progress' =>
                    $inProgress,

                'completed' =>
                    $completed,

            ],

            'bookings' =>
                $bookings,

        ]);
    }


    // =========================================================
    // ADMIN: VIEW ALL SERVICE BOOKINGS
    // =========================================================

    public function adminIndex(
        Request $request
    ) {

        if (
            $request->user()->role !==
            'admin'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Unauthorized.',

            ], 403);
        }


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


    // =========================================================
    // ADMIN: ASSIGN TECHNICIAN
    // =========================================================

    public function assignTechnician(
        Request $request,
        string $id
    ) {

        if (
            $request->user()->role !==
            'admin'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Unauthorized.',

            ], 403);
        }


        $validated =
            $request->validate([

                'technician_id' => [

                    'required',

                    'integer',

                    'exists:technicians,id',

                ],

            ]);


        $booking =
            ServiceBooking::findOrFail($id);


        /*
        |--------------------------------------------------------------------------
        | Do Not Assign Cancelled Booking
        |--------------------------------------------------------------------------
        */

        if (
            $booking->booking_status ===
            'cancelled'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'A cancelled service booking cannot be assigned.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Find Technician
        |--------------------------------------------------------------------------
        */

        $technician =
            Technician::find(
                $validated['technician_id']
            );


        /*
        |--------------------------------------------------------------------------
        | Technician Must Be Active
        |--------------------------------------------------------------------------
        */

        if (
            !$technician ||
            $technician->status !==
            'active'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Selected technician is not active.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Assign Technician
        |--------------------------------------------------------------------------
        */

        $booking->update([

            'technician_id' =>
                $technician->id,

            'booking_status' =>
                'assigned',

        ]);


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


    // =========================================================
    // ADMIN: UPDATE SERVICE BOOKING STATUS
    // =========================================================

    public function updateStatus(
        Request $request,
        string $id
    ) {

        if (
            $request->user()->role !==
            'admin'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Unauthorized.',

            ], 403);
        }


        $validated =
            $request->validate([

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


        $booking =
            ServiceBooking::findOrFail($id);


        /*
        |--------------------------------------------------------------------------
        | Technician Required For Service Progress
        |--------------------------------------------------------------------------
        */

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


        /*
        |--------------------------------------------------------------------------
        | Completed Booking Cannot Be Changed
        |--------------------------------------------------------------------------
        */

        if (
            $booking->booking_status ===
            'completed'
            &&
            $validated['status'] !==
            'completed'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'A completed service booking cannot be changed.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Cancelled Booking Cannot Be Changed
        |--------------------------------------------------------------------------
        */

        if (
            $booking->booking_status ===
            'cancelled'
            &&
            $validated['status'] !==
            'cancelled'
        ) {

            return response()->json([

                'success' => false,

                'message' =>
                    'A cancelled service booking cannot be changed.',

            ], 422);
        }


        /*
        |--------------------------------------------------------------------------
        | Update Booking
        |--------------------------------------------------------------------------
        */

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