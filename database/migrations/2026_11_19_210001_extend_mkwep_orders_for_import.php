<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'global_discount')) {
                $table->decimal('global_discount', 5, 2)->default(0);
            }
            if (!Schema::hasColumn('orders', 'customer_reference')) {
                $table->string('customer_reference', 120)->nullable();
            }
            if (!Schema::hasColumn('orders', 'delivery_date')) {
                $table->date('delivery_date')->nullable();
            }
        });
        Schema::table('order_items', function (Blueprint $table) {
            if (!Schema::hasColumn('order_items', 'unit_price_usd')) {
                $table->decimal('unit_price_usd', 15, 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Veri kaybını önlemek için kasıtlı olarak geri alma sırasında sütun silinmez.
        // Özellikle daha önceden mevcut olabilecek alanların silinmesini engeller.
    }
};
