<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierEvaluation extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id','user_id','evaluation_date','title',
        'certification','certification_detail','traceability',
        'complaint_response','pricing_policy','technical_support',
        'score','status'
    ];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function answers()
    {
        return $this->hasMany(SupplierEvaluationAnswer::class, 'supplier_evaluation_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}