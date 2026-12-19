<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up():void {
  Schema::create('vms_tests',function(Blueprint $t){$t->id();$t->foreignId('study_id')->constrained('vms_studies')->restrictOnDelete();$t->string('characteristic',80);$t->json('plan');$t->unsignedInteger('revision')->default(1);$t->timestamps();$t->unique(['study_id','characteristic']);});
  Schema::create('vms_observations',function(Blueprint $t){$t->id();$t->foreignId('test_id')->constrained('vms_tests')->restrictOnDelete();$t->unsignedInteger('revision');$t->json('data');$t->unsignedBigInteger('created_by');$t->timestamps();$t->unique(['test_id','revision']);});
  Schema::create('vms_evidence',function(Blueprint $t){$t->id();$t->foreignId('study_id')->constrained('vms_studies')->restrictOnDelete();$t->foreignId('observation_id')->nullable()->constrained('vms_observations')->restrictOnDelete();$t->string('original_name');$t->string('path');$t->string('sha256',64);$t->unsignedBigInteger('created_by');$t->string('note',500)->nullable();$t->timestamps();});
 }
 public function down():void {Schema::dropIfExists('vms_evidence');Schema::dropIfExists('vms_observations');Schema::dropIfExists('vms_tests');}
};
