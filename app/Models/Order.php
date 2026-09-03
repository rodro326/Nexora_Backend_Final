<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Technician;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'customer_id',
        'technician_id',
        'technician_received',
        'technician_received_at',
        'total_amount',
        'order_status',
        'payment_status',
        'payment_method',
        'transaction_id',
        'notes',
    ];

    protected $casts = [
        'technician_received' => 'boolean',
        'technician_received_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(
            User::class,
            'customer_id'
        );
    }

    public function technician()
    {
        return $this->belongsTo(
            Technician::class,
            'technician_id'
        );
    }

    public function items()
    {
        return $this->hasMany(
            OrderItem::class,
            'order_id'
        );
    }

    public function refundRequest()
    {
        return $this->hasOne(
            RefundRequest::class,
            'order_id'
        );
    }

    public function reviews()
    {
        return $this->hasMany(
            Review::class,
            'order_id'
        );
    }
}