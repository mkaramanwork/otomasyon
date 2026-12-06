<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::table('purchase_requests',function(Blueprint $t){
   $t->softDeletes();
   $t->unsignedBigInteger('qdms_form_document_id')->nullable()->index();
   $t->unsignedBigInteger('qdms_form_version_id')->nullable()->index();
  });
  Schema::create('mkwep_purchase_form_templates',function(Blueprint $t){
   $t->id();$t->unsignedBigInteger('qdms_document_id');$t->unsignedBigInteger('qdms_document_version_id');
   $t->unsignedBigInteger('created_by')->nullable();$t->text('change_reason');$t->timestamp('created_at');
  });
 }
 public function down(): void {
  Schema::dropIfExists('mkwep_purchase_form_templates');
  Schema::table('purchase_requests',function(Blueprint $t){$t->dropColumn(['deleted_at','qdms_form_document_id','qdms_form_version_id']);});
 }
};
