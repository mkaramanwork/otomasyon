<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
class Member extends Model {
    protected $table='qdms_members';
    protected $fillable=['system_id','user_id','role','permissions'];
    protected $casts=['permissions'=>'array'];
    public function system(){return $this->belongsTo(System::class,'system_id');}
}
