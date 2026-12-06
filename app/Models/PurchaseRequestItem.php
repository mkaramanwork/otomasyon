<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PurchaseRequestItem extends Model {
 protected $fillable=['purchase_request_id','inventory_id','quantity','unit','description','supplier_id','qdms_document_id','qdms_document_version_id','qdms_spec_label','qdms_content_hash'];
 public function purchaseRequest(){return $this->belongsTo(PurchaseRequest::class);}
 public function inventory(){return $this->belongsTo(Inventory::class);}
 public function supplier(){return $this->belongsTo(Supplier::class);}
}
