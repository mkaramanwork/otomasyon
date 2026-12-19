<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VmsResult extends Model {
 protected $fillable=['study_id','profile_id','profile_snapshot','input','output','created_by'];
 protected $casts=['profile_snapshot'=>'array','input'=>'array','output'=>'array'];
}
