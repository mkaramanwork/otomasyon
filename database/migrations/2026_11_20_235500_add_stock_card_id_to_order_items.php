<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // MySQL/Laragon: keep the existing sales_products FK and allow new stock-card-only rows.
        DB::statement('ALTER TABLE `order_items` MODIFY `sales_product_id` BIGINT UNSIGNED NULL');
        Schema::table('order_items', function (Blueprint $table) {
            $table->foreignId('stock_card_id')->nullable()->after('sales_product_id')
                ->constrained('mkwep_stock_cards')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        // Do not silently remove existing stock-card orders on rollback.
        if (DB::table('order_items')->whereNotNull('stock_card_id')->exists()) {
            throw new RuntimeException('Stok kartına bağlı siparişler var; rollback önce veri aktarımı gerektirir.');
        }
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('stock_card_id');
        });
        DB::statement('ALTER TABLE `order_items` MODIFY `sales_product_id` BIGINT UNSIGNED NOT NULL');
    }
};
