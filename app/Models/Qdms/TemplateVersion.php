<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
class TemplateVersion extends Model {
    protected $table='qdms_template_versions';
    protected $fillable=['template_id','version_no','header_schema','body_schema','footer_schema','page_schema','field_schema','state','created_by'];
    protected $casts=['header_schema'=>'array','body_schema'=>'array','footer_schema'=>'array','page_schema'=>'array','field_schema'=>'array'];
    public function template(){return $this->belongsTo(Template::class,'template_id');}
}
