<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void { Schema::create('vms_technical_reports',function(Blueprint $t){$t->id();$t->foreignId('study_id')->constrained('vms_studies')->restrictOnDelete();$t->unsignedInteger('revision');$t->string('status',20)->default('draft');$t->json('design');$t->json('snapshot');$t->string('source_hash',64);$t->json('workflow');$t->unsignedBigInteger('created_by');$t->timestamps();$t->unique(['study_id','revision']);}); }
 public function down():void {Schema::dropIfExists('vms_technical_reports');}
};
