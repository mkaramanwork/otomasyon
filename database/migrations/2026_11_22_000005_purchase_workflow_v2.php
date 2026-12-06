<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('users', function(Blueprint $t) { $t->json('purchase_permissions')->nullable(); });
  Schema::create('mkwep_purchase_settings', function(Blueprint $t) {
   $t->id(); $t->unsignedInteger('revision')->unique(); $t->json('assignments');
   $t->foreignId('created_by')->nullable(); $t->text('change_reason')->nullable(); $t->timestamps();
  });
  Schema::table('purchase_requests', function(Blueprint $t) {
   $t->json('assigned_users')->nullable(); $t->unsignedInteger('purchase_settings_revision')->nullable();
   $t->string('offer_reference',120)->nullable(); $t->unsignedBigInteger('offer_id')->nullable()->index();
   $t->unsignedInteger('assignment_revision')->default(1);
   $t->boolean('gm_approval_required')->default(false);
   $t->foreignId('requested_by')->nullable()->index();
   $t->timestamp('submitted_at')->nullable();
   $t->timestamp('lab_approved_at')->nullable();
   $t->timestamp('gm_approved_at')->nullable();
   $t->timestamp('approved_at')->nullable();
   $t->string('rejection_reason',1000)->nullable();
  });
  Schema::table('purchase_request_items', function(Blueprint $t) {
   $t->unsignedBigInteger('qdms_document_id')->nullable()->index();
   $t->unsignedBigInteger('qdms_document_version_id')->nullable()->index();
   $t->string('qdms_spec_label',255)->nullable();
   $t->string('qdms_content_hash',64)->nullable();
  });
  Schema::create('mkwep_purchase_events',function(Blueprint $t){
   $t->id(); $t->foreignId('purchase_request_id')->index();
   $t->foreignId('actor_user_id')->nullable()->index();
   $t->string('action',50); $t->string('from_status',80)->nullable();
   $t->string('to_status',80)->nullable(); $t->text('note')->nullable();
   $t->timestamp('occurred_at');
  });
 }
 public function down(): void {
  Schema::dropIfExists('mkwep_purchase_events');
  Schema::dropIfExists('mkwep_purchase_settings');
  Schema::table('users',fn(Blueprint $t)=>$t->dropColumn('purchase_permissions'));
  Schema::table('purchase_request_items',fn(Blueprint $t)=>$t->dropColumn(['qdms_document_id','qdms_document_version_id','qdms_spec_label','qdms_content_hash']));
  Schema::table('purchase_requests',fn(Blueprint $t)=>$t->dropColumn(['gm_approval_required','requested_by','submitted_at','lab_approved_at','gm_approved_at','approved_at','rejection_reason','assigned_users','purchase_settings_revision','offer_reference','offer_id','assignment_revision']));
 }
};
