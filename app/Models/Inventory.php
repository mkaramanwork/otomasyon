<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    use HasFactory;
    protected $fillable = [
        'product_code','product_name','type','type_other','description',
        'stock_unit','planning_stock_quantity','minimum_stock_quantity','planning_stock_status',
    ];
    protected $casts = ['planning_stock_quantity'=>'decimal:3', 'minimum_stock_quantity'=>'decimal:3'];
    public function technicalSpecification() { return $this->hasOne(TechnicalSpecification::class); }
    public function purchaseRequestItems() { return $this->hasMany(PurchaseRequestItem::class, 'inventory_id'); }
}
