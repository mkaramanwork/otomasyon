<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('inventories', function (Blueprint $table) {
            $table->string('stock_unit', 20)->nullable();
            $table->decimal('planning_stock_quantity', 15, 3)->nullable();
            $table->decimal('minimum_stock_quantity', 15, 3)->nullable();
            $table->string('planning_stock_status', 16)->default('unknown');
            $table->index('planning_stock_status', 'idx_inventory_planning_status');
        });
    }
    public function down(): void {
        Schema::table('inventories', function (Blueprint $table) {
            $table->dropIndex('idx_inventory_planning_status');
            $table->dropColumn(['stock_unit', 'planning_stock_quantity', 'minimum_stock_quantity', 'planning_stock_status']);
        });
    }
};
