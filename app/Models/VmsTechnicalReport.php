<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VmsTechnicalReport extends Model {
 protected $fillable=['study_id','revision','status','design','snapshot','source_hash','workflow','created_by'];
 protected $casts=['design'=>'array','snapshot'=>'array','workflow'=>'array'];
}
