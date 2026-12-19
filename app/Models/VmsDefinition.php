<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VmsDefinition extends Model {
    protected $fillable = ['type','code','name','source_key','source_snapshot','metadata','is_active','created_by'];
    protected $casts = ['source_snapshot'=>'array','metadata'=>'array','is_active'=>'boolean'];
}
