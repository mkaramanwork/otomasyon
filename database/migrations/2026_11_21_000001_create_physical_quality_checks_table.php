<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('physical_quality_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('physical_parameter_id')->constrained('physical_parameters')->restrictOnDelete();
            $table->string('batch_number')->nullable();
            $table->string('delivery_note_number')->nullable();
            $table->date('received_at');
            $table->string('supplier_name')->nullable();
            $table->decimal('amount', 18, 4);
            $table->string('unit', 10);
            $table->text('notes')->nullable();
            $table->string('status', 20);
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('stock_movement_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('physical_quality_checks');
    }
};
