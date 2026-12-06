<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('mkwep_stock_cards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('stock_code', 80)->unique();
            $table->string('stock_name', 255);
            $table->string('stock_type', 30)->default('finished');
            $table->string('base_unit', 10)->default('L');
            $table->decimal('density_kg_l', 12, 6)->nullable();
            $table->decimal('packaging_liters', 12, 3)->nullable();
            $table->string('gtip', 32)->nullable();
            $table->string('currency', 3)->default('TRY');
            $table->decimal('unit_price', 18, 4)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['product_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mkwep_stock_cards');
    }
};
