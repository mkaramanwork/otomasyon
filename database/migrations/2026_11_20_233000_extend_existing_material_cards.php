<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('raw_materials', function (Blueprint $table) {
            $table->string('stock_code',80)->nullable()->unique();
            $table->text('description')->nullable();
            $table->string('revision',20)->default('00');
            $table->boolean('is_active')->default(true);
            $table->decimal('density_kg_l',12,6)->nullable();
        });
        Schema::table('physical_parameters', function (Blueprint $table) {
            $table->string('stock_code',80)->nullable()->unique();
            $table->string('revision',20)->default('00');
            $table->boolean('is_active')->default(true);
            $table->string('unit',12)->default('adet');
        });
    }
    public function down(): void {
        Schema::table('physical_parameters', fn(Blueprint $table) => $table->dropColumn(['stock_code','revision','is_active','unit']));
        Schema::table('raw_materials', fn(Blueprint $table) => $table->dropColumn(['stock_code','description','revision','is_active','density_kg_l']));
    }
};
