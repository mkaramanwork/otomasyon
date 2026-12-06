<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrientationPlan extends Model {
    protected $fillable = ['personnel_id','department','purpose','evaluation_date','approval_date','is_completed','workflow_status','responsible_person','planned_start_date','planned_end_date'];
    protected $casts = ['is_completed'=>'boolean'];
    public function personnel(){return $this->belongsTo(Personnel::class);}
    public function activities(){return $this->hasMany(OrientationActivity::class);}
}
