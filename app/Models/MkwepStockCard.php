<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MkwepStockCard extends Model
{
    protected $table = 'mkwep_stock_cards';

    protected $fillable = [
        'product_id', 'stock_code', 'stock_name', 'stock_type', 'base_unit',
        'density_kg_l', 'packaging_liters', 'gtip', 'currency', 'unit_price',
        'description', 'is_active', 'created_by', 'chemical_formula_id', 'physical_formula_id',
    ];

    protected $casts = [
        'density_kg_l' => 'decimal:6',
        'packaging_liters' => 'decimal:3',
        'unit_price' => 'decimal:4',
        'is_active' => 'boolean',
    ];

    public function chemicalFormula() { return $this->belongsTo(Formula::class, 'chemical_formula_id'); }
    public function physicalFormula() { return $this->belongsTo(PhysicalFormula::class, 'physical_formula_id'); }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
