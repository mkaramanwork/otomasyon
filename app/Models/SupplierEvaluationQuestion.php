<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierEvaluationQuestion extends Model
{
    protected $fillable = ['question_text', 'options_json', 'sort_order', 'is_active'];

    protected $casts = [
        'options_json' => 'array',
        'is_active' => 'boolean',
    ];

    public function answers()
    {
        return $this->hasMany(SupplierEvaluationAnswer::class);
    }
}
