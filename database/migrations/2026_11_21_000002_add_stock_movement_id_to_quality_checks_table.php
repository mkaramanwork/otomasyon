<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('quality_checks', function (Blueprint $table) {
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
        });
    }
    public function down(): void {
        Schema::table('quality_checks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_movement_id');
        });
    }
};
