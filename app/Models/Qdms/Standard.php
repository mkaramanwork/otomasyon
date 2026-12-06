<?php
namespace App\Models\Qdms;
use Illuminate\Database\Eloquent\Model;
class Standard extends Model {
    protected $table='qdms_standards';
    protected $fillable=['code','edition','name','publisher','metadata'];
    protected $casts=['metadata'=>'array'];
}
