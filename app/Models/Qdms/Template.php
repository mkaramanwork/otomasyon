<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Template extends Model {
    use SoftDeletes;
    protected $table='qdms_templates';
    protected $fillable=['system_id','type_id','code','name','status','current_version','created_by'];
    public function system(){return $this->belongsTo(System::class,'system_id');}
    public function type(){return $this->belongsTo(DocumentType::class,'type_id')->withTrashed();}
    public function versions(){return $this->hasMany(TemplateVersion::class,'template_id');}
}
