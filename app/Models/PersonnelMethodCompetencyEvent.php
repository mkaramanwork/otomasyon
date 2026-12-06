<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonnelMethodCompetencyEvent extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'personnel_method_competency_id', 'action', 'details', 'changed_by', 'created_at',
    ];

    protected $casts = [
        'details' => 'array', 'created_at' => 'datetime',
    ];

    public function competency()
    {
        return $this->belongsTo(PersonnelMethodCompetency::class, 'personnel_method_competency_id');
    }

    public function changedBy()
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
