<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VmsMember extends Model {
    protected $fillable = ['user_id','roles','is_active'];
    protected $casts = ['roles'=>'array','is_active'=>'boolean'];
    public function user() { return $this->belongsTo(User::class); }
}
