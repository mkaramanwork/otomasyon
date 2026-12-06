<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('production_orders', function (Blueprint $table) {
            // Legacy customer_id points at laboratory customers; preserve existing values.
            // New production-customer jobs have no lab customer.
            $table->unsignedBigInteger('customer_id')->nullable()->change();
            $table->foreignId('order_item_id')->nullable()->after('id')->constrained('order_items')->restrictOnDelete();
            $table->foreignId('stock_card_id')->nullable()->after('order_item_id')->constrained('mkwep_stock_cards')->restrictOnDelete();
            $table->foreignId('production_customer_id')->nullable()->after('stock_card_id')->constrained('production_customers')->restrictOnDelete();
            $table->unsignedInteger('planned_quantity')->nullable()->after('quantity_kg');
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('production_orders')->whereNotNull('order_item_id')->exists()) {
            throw new \RuntimeException('Siparise bagli is emirleri var. Baglantilar silinmeden migration geri alinamaz.');
        }
        Schema::table('production_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_item_id');
            $table->dropConstrainedForeignId('stock_card_id');
            $table->dropConstrainedForeignId('production_customer_id');
            $table->dropColumn('planned_quantity');
            // Do not force customer_id back to NOT NULL: older rows may legitimately have null.
        });
    }
};
