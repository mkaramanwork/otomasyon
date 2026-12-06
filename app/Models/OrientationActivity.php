<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OrientationActivity extends Model {
    protected $fillable = ['orientation_plan_id','lab_parameter_id','activity','trainer','start_date','end_date','result','activity_status','actual_start_date','actual_end_date','evaluation_notes','is_required','outcome'];
    protected $casts = ['is_required'=>'boolean'];
    public function plan(){return $this->belongsTo(OrientationPlan::class,'orientation_plan_id');}
    public function labParameter(){return $this->belongsTo(LabParameter::class);}
}
