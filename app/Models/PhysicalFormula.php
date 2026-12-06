<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhysicalFormula extends Model
{
    protected $fillable = [
        'product_id', 'recipe_code', 'formula_name', 'revision', 'is_active',
        'product_code',
        'product_name',
        'unit',
        'description',
    ];


    protected $casts = ['is_active' => 'boolean'];

    public function details()
    {
        return $this->hasMany(PhysicalFormulaDetail::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
    

}