<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VmsStudy extends Model {
 protected $table = 'vms_studies';
 protected $fillable = ['method_id','title','type','status','method_snapshot','details','created_by'];
 protected $casts = ['details'=>'array','method_snapshot'=>'array'];
}
