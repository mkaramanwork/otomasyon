<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
class Asset extends Model {
    protected $table='qdms_assets';
    protected $fillable=['system_id','kind','disk','path','original_name','mime_type','size_bytes','sha256','visibility','owner_type','owner_id','metadata','uploaded_by'];
    protected $casts=['metadata'=>'array'];
}
