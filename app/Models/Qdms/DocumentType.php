<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class DocumentType extends Model {
    use SoftDeletes;
    protected $table='qdms_document_types';
    protected $fillable=['system_id','code','name','number_prefix','settings'];
    protected $casts=['settings'=>'array'];
    public function system(){return $this->belongsTo(System::class,'system_id');}
}
