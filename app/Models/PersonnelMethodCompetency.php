<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PersonnelMethodCompetency extends Model
{
    protected $fillable = [
        'personnel_id', 'lab_parameter_id', 'status', 'level', 'training_at',
        'evaluated_at', 'evaluation_result', 'evaluated_by', 'evidence_reference',
        'evaluation_notes', 'authorized_at', 'authorized_by', 'valid_until',
        'last_reviewed_at', 'next_review_on', 'notes',
    ];

    protected $casts = [
        'training_at' => 'date', 'evaluated_at' => 'date', 'authorized_at' => 'date',
        'valid_until' => 'date', 'last_reviewed_at' => 'date', 'next_review_on' => 'date',
    ];

    public function personnel()
    {
        return $this->belongsTo(Personnel::class);
    }

    public function labParameter()
    {
        return $this->belongsTo(LabParameter::class);
    }

    public function events()
    {
        return $this->hasMany(PersonnelMethodCompetencyEvent::class)->latest('id');
    }

    public function isActive(): bool
    {
        return $this->status === 'authorized'
            && ($this->valid_until === null || $this->valid_until->endOfDay()->isFuture());
    }
}
