<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RefundRequest extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'customer_id',
        'original_amount',
        'fine_percent',
        'fine_amount',
        'refund_amount',
        'reason',
        'description',
        'status',
        'admin_note',
        'reviewed_at',
    ];

    protected $casts = [
        'original_amount' => 'decimal:2',
        'fine_percent'    => 'decimal:2',
        'fine_amount'    => 'decimal:2',
        'refund_amount'  => 'decimal:2',
        'reviewed_at'    => 'datetime',
    ];

    /**
     * Refund belongs to an Order
     */
    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Refund belongs to a Customer/User
     */
    public function customer()
    {
        return $this->belongsTo(User::class, 'customer_id');
    }
}