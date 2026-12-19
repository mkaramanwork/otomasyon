<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VmsProfile extends Model {
 protected $fillable=['code','revision','name','algorithm','status','details','created_by'];
 protected $casts=['details'=>'array'];
}
