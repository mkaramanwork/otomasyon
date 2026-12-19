<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VmsMethod extends Model {
 protected $table = 'vms_methods';
 protected $fillable = ['code','revision','name','status','details','created_by'];
 protected $casts = ['details'=>'array'];
}
