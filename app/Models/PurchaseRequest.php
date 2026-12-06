<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class PurchaseRequest extends Model {
 use SoftDeletes;
 protected $fillable=['request_code','status','ordered_at','accepted_at','reviewer_name','lab_manager_name','general_manager_name','procurement_name','order_name','control_name','acceptance_name','gm_approval_required','requested_by','submitted_at','reviewed_at','lab_approved_at','gm_approved_at','approved_at','rejection_reason','assigned_users','purchase_settings_revision','offer_reference','offer_id','assignment_revision','qdms_form_document_id','qdms_form_version_id'];
 protected $casts=['assigned_users'=>'array','gm_approval_required'=>'boolean','ordered_at'=>'datetime','accepted_at'=>'datetime','submitted_at'=>'datetime','reviewed_at'=>'datetime','lab_approved_at'=>'datetime','gm_approved_at'=>'datetime','approved_at'=>'datetime'];
 public function items(){return $this->hasMany(PurchaseRequestItem::class);}
}
