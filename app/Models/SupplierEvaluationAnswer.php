<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SupplierEvaluationAnswer extends Model
{
    protected $fillable = [
        'supplier_evaluation_id', 'supplier_evaluation_question_id',
        'question_text_snapshot', 'answer_text_snapshot',
        'points_awarded', 'max_points_snapshot',
    ];

    public function evaluation()
    {
        return $this->belongsTo(SupplierEvaluation::class, 'supplier_evaluation_id');
    }

    public function question()
    {
        return $this->belongsTo(SupplierEvaluationQuestion::class, 'supplier_evaluation_question_id');
    }
}
