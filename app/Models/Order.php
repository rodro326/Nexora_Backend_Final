<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_number',
        'customer_id',
        'total_amount',
        'order_status',
        'payment_status',
        'notes',
    ];

    /**
     * Order belongs to the logged-in User
     */
    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    /**
     * Order Items
     */
    public function items()
    {
        return $this->hasMany(OrderItem::class, 'order_id');
    }

    /**
     * Refund Request
     */
    public function refundRequest()
    {
        return $this->hasOne(RefundRequest::class, 'order_id');
    }
}