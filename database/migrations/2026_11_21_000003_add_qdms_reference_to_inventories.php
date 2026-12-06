<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            $table->unsignedBigInteger('qdms_system_id')->nullable();
            $table->unsignedBigInteger('qdms_document_id')->nullable();
            $table->index(['qdms_system_id', 'qdms_document_id'], 'idx_inventory_qdms_spec');
        });
    }

    public function down(): void
    {
        Schema::table('inventories', function (Blueprint $table) {
            $table->dropIndex('idx_inventory_qdms_spec');
            $table->dropColumn(['qdms_system_id', 'qdms_document_id']);
        });
    }
};
