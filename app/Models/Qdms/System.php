<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class System extends Model {
    use SoftDeletes;
    protected $table='qdms_systems';
    protected $fillable=['code','name','scope','status','settings','owner_user_id'];
    protected $casts=['settings'=>'array'];
    public function members(){return $this->hasMany(Member::class,'system_id');}
    public function standards(){return $this->belongsToMany(Standard::class,'qdms_system_standards','system_id','standard_id')->withPivot('status')->withTimestamps();}
    public function types(){return $this->hasMany(DocumentType::class,'system_id');}
    public function templates(){return $this->hasMany(Template::class,'system_id');}
    public function documents(){return $this->hasMany(Document::class,'system_id');}
}
