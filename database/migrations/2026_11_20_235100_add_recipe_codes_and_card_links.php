<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
 public function up(): void {
  Schema::table('formulas', function(Blueprint $table) {
   $table->string('recipe_code',80)->nullable()->unique();
   $table->string('revision',20)->default('00');
   $table->boolean('is_active')->default(true);
  });
  Schema::table('physical_formulas',function(Blueprint $table) {
   $table->string('recipe_code',80)->nullable()->unique();
   $table->string('revision',20)->default('00');
   $table->boolean('is_active')->default(true);
  });
  Schema::table('mkwep_stock_cards', function(Blueprint $table) {
   $table->foreignId('chemical_formula_id')->nullable()->constrained('formulas')->restrictOnDelete();
   $table->foreignId('physical_formula_id')->nullable()->constrained('physical_formulas')->restrictOnDelete();
  });
 }
 public function down(): void {
  Schema::table('mkwep_stock_cards',function(Blueprint $table) {
   $table->dropForeign(['chemical_formula_id']);
   $table->dropForeign(['physical_formula_id']);
   $table->dropColumn(['chemical_formula_id','physical_formula_id']);
  });
  Schema::table('physical_formulas',function(Blueprint $table) {
   $table->dropUnique(['recipe_code']);
   $table->dropColumn(['recipe_code','revision','is_active']);
  });
  Schema::table('formulas',function(Blueprint $table) {
   $table->dropUnique(['recipe_code']);
   $table->dropColumn(['recipe_code','revision','is_active']);
  });
 }
};
