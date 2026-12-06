<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
class DocumentVersion extends Model {
    protected $table='qdms_document_versions';
    protected $fillable=['document_id','template_version_id','revision_no','draft_iteration','status','content','resolved_data_snapshot','brand_snapshot','change_reason','published_at','created_by','content_sha256'];
    protected $casts=['content'=>'array','resolved_data_snapshot'=>'array','brand_snapshot'=>'array','published_at'=>'datetime'];
}
