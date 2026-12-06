<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProductionOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id', 'production_line_id', 'formula_id', 'customer_id',
        'planned_at', 'quantity_kg', 'notes', 'batch_number', 'unit',
        'created_by', 'status','planned_end_at',
        'order_item_id', 'stock_card_id', 'production_customer_id', 'planned_quantity',
    ];

    protected $casts = [
        'planned_at' => 'datetime',
        'planned_end_at' => 'datetime',
    ];

    // İlişkiler
    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function line()
    {
        return $this->belongsTo(ProductionLine::class, 'production_line_id');
    }

    public function formula()
    {
        return $this->belongsTo(Formula::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function steps()
    {
        return $this->hasMany(ProductionStep::class);
    }

    public function productionFormulaDetails()
    {
        return $this->hasMany(ProductionFormulaDetail::class);
    }

    public function logs()
    {
        return $this->hasMany(ProductionLog::class);
    }

    public function filling()
    {
        return $this->hasOne(Filling::class);
    }
    public function orderItem()
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function stockCard()
    {
        return $this->belongsTo(MkwepStockCard::class, 'stock_card_id');
    }

    public function productionCustomer()
    {
        return $this->belongsTo(ProductionCustomer::class, 'production_customer_id');
    }

    public function fillingRecipe()
    {
        return $this->belongsTo(Formula::class, 'filling_recipe_id');
    }
    public function productionLine()
    {
        return $this->belongsTo(ProductionLine::class, 'production_line_id');
    }



}