<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ServiceBooking extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_number',
        'customer_id',
        'service_type',
        'problem_description',
        'service_fee',
        'phone',
        'address',
        'payment_method',
        'payment_status',
        'booking_status',
        'technician_id',
        'admin_notes',
        'technician_notes',
    ];

    protected $casts = [
        'service_fee' => 'decimal:2',
    ];

    /**
     * Customer who created the service booking.
     */
    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * Assigned technician.
     */
    public function technician()
    {
        return $this->belongsTo(Technician::class, 'technician_id');
    }
}