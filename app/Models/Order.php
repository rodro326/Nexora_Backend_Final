<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;


    /**
     * =====================================================
     * MASS ASSIGNMENT
     * =====================================================
     */
    protected $fillable = [
        'order_number',
        'customer_id',
        'total_amount',
        'order_status',
        'payment_status',
        'payment_method',
        'transaction_id',
        'notes',
    ];


    /**
     * =====================================================
     * CUSTOMER
     * =====================================================
     *
     * orders.customer_id
     * ->
     * users.id
     */
    public function customer()
    {
        return $this->belongsTo(
            User::class,
            'customer_id'
        );
    }


    /**
     * =====================================================
     * ORDER ITEMS
     * =====================================================
     */
    public function items()
    {
        return $this->hasMany(
            OrderItem::class,
            'order_id'
        );
    }


    /**
     * =====================================================
     * REFUND REQUEST
     * =====================================================
     */
    public function refundRequest()
    {
        return $this->hasOne(
            RefundRequest::class,
            'order_id'
        );
    }
}