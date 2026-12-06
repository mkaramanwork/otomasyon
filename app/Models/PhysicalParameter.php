<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhysicalParameter extends Model
{
        protected $fillable = [
        'stock_code',
        'name',
        'revision',
        'is_active',
        'group',
        'unit',
        'description',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function details()
    {
        return $this->hasMany(PhysicalFormulaDetail::class);
    }


}