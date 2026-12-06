<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ProductionCustomer extends Model {
 protected $fillable=['customer_code','name','contact_person','phone','mobile','email','tax_office','tax_number','country','city','address','currency','notes','is_active'];
 protected $casts=['is_active'=>'boolean'];
 public function orders(){return $this->hasMany(Order::class,'production_customer_id');}
}
