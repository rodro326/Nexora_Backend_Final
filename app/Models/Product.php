<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Inventory;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'brand_id',
        'name',
        'slug',
        'Code',
        'price',
        'discount_price',
        'stock',
        'image',
        'short_description',
        'description',
        'specification',
        'warranty',
        'average_rating',
        'total_reviews',
        'status',
        'is_featured',
        'created_by',
    ];

    public function inventory()
    {
        return $this->hasOne(Inventory::class);
    }

    /**
     * Product belongs to Category
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Product belongs to Brand
     */
    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    /**
     * Product created by User
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}