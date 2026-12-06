<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('physical_formulas', function (Blueprint $table) {
            $table->string('formula_name', 255)->nullable();
        });
    }
    public function down(): void {
        Schema::table('physical_formulas', function (Blueprint $table) {
            $table->dropColumn('formula_name');
        });
    }
};
