<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id', 'sales_product_id', 'stock_card_id', 'quantity',
        'unit_price', 'unit_price_usd', 'total_price', 'discount', 'status',
    ];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function stockCard()
    {
        return $this->belongsTo(MkwepStockCard::class, 'stock_card_id');
    }

    public function product()
    {
        return $this->belongsTo(SalesProduct::class, 'sales_product_id');
    }
}
