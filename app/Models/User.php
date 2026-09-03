<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'status',
        'otp',
        'otp_expire_at',
        'reset_otp',
        'reset_otp_expire_at',
        'email_verified_at',
        'google_id',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'otp',
        'otp_expire_at',
        'reset_otp',
        'reset_otp_expire_at',
    ];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'otp_expire_at' => 'datetime',
        'reset_otp_expire_at' => 'datetime',
        'password' => 'hashed',
    ];

    public function orders()
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    public function reviews()
    {
        return $this->hasMany(Review::class);
    }
}