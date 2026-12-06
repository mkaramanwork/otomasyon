<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class RawMaterial extends Model
{
    use HasFactory;

    protected $fillable = [
        'stock_code',
        'name',
        'revision',
        'is_active',
        'unit',
        'stock_kg',
        'description',
        'density_kg_l',
        'unit_price_tl',
        'unit_price_usd',
        'unit_price_eur',
        'currency',
        'added_by',
        'semi_doc',           
        'usage_rate',          
        'performance_level',   
        'competitor_product',  
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function addedBy()
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    // Formül detayları ile ilişki
    public function formulaDetails()
    {
        return $this->hasMany(FormulaDetail::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'added_by');
    }
    public function sdsProfiles()
    {
        return $this->hasMany(RawMaterialSdsProfile::class);
    }

    public function currentSdsProfile()
    {
        return $this->hasOne(RawMaterialSdsProfile::class)
            ->where('is_current', true)
            ->latestOfMany();
    }
}
