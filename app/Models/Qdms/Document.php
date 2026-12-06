<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Document extends Model {
    use SoftDeletes;
    protected $table='qdms_documents';
    protected $fillable=['system_id','type_id','template_id','doc_no','title','status','current_revision','created_by'];
    public function type(){return $this->belongsTo(DocumentType::class,'type_id')->withTrashed();}
    public function template(){return $this->belongsTo(Template::class,'template_id')->withTrashed();}
    public function versions(){return $this->hasMany(DocumentVersion::class,'document_id');}
    public function latestVersion(){return $this->hasOne(DocumentVersion::class,'document_id')->latestOfMany();}
}
