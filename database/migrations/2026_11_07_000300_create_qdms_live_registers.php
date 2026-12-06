<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('qdms_live_registers')) {
            Schema::create('qdms_live_registers', function (Blueprint $t) {
                $t->id();
                $t->foreignId('system_id')->constrained('qdms_systems')->restrictOnDelete();
                $t->string('type_code', 3); // LS or PL
                $t->string('source_key', 50)->default('manual');
                $t->string('code', 100);
                $t->string('title', 255);
                $t->json('columns');
                $t->unsignedBigInteger('controlled_document_id')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->unique(['system_id', 'code'], 'qdms_live_register_code_unique');
                $t->index(['system_id', 'type_code']);
            });
        }
        if (!Schema::hasTable('qdms_live_register_rows')) {
            Schema::create('qdms_live_register_rows', function (Blueprint $t) {
                $t->id();
                $t->foreignId('register_id')->constrained('qdms_live_registers')->restrictOnDelete();
                $t->json('row_data');
                $t->unsignedInteger('sort_order')->default(0);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index(['register_id', 'sort_order']);
            });
        }
    }

    public function down(): void
    {
        // Explicit rollback only. Never use migrate:fresh or rollback on live QDMS data.
        Schema::dropIfExists('qdms_live_register_rows');
        Schema::dropIfExists('qdms_live_registers');
    }
};
