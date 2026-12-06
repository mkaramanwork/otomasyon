<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'production_customer_id', 'production_order_code', 'customer_name', 'customer_email', 'type', 'status',
        'total_price', 'total_price_usd', 'user_id',
        'global_discount', 'customer_reference', 'delivery_date',
    ];

    protected $casts = [
        'delivery_date' => 'date',
    ];

    public function getTrackingCodeAttribute(): string
    {
        // orders.id kullanılır: yeni tablo veya sıra kodu sütunu gerektirmez.
        return $this->production_order_code ?: ('MK-' . str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT));
    }

    public function productionCustomer()
    {
        return $this->belongsTo(ProductionCustomer::class, 'production_customer_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
