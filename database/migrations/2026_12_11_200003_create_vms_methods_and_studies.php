<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('vms_methods', function(Blueprint $t){
   $t->id(); $t->string('code',80); $t->unsignedInteger('revision')->default(1); $t->string('name'); $t->string('status',20)->default('draft'); $t->json('details'); $t->unsignedBigInteger('created_by'); $t->timestamps(); $t->unique(['code','revision']);
  });
  Schema::create('vms_studies', function(Blueprint $t){
   $t->id(); $t->foreignId('method_id')->constrained('vms_methods')->restrictOnDelete(); $t->string('title'); $t->string('type',30); $t->string('status',20)->default('draft'); $t->json('method_snapshot'); $t->json('details'); $t->unsignedBigInteger('created_by'); $t->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('vms_studies'); Schema::dropIfExists('vms_methods'); }
};
