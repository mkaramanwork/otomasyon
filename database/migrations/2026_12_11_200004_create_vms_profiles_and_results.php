<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('vms_profiles',function(Blueprint $t){$t->id();$t->string('code',80);$t->unsignedInteger('revision');$t->string('name');$t->string('algorithm',80);$t->string('status',20)->default('draft');$t->json('details');$t->unsignedBigInteger('created_by');$t->timestamps();$t->unique(['code','revision']);});
  Schema::create('vms_results',function(Blueprint $t){$t->id();$t->foreignId('study_id')->nullable()->constrained('vms_studies')->restrictOnDelete();$t->foreignId('profile_id')->constrained('vms_profiles')->restrictOnDelete();$t->json('profile_snapshot');$t->json('input');$t->json('output');$t->unsignedBigInteger('created_by');$t->timestamps();});
 }
 public function down(): void {Schema::dropIfExists('vms_results');Schema::dropIfExists('vms_profiles');}
};
