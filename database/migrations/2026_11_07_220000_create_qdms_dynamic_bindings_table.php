<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('qdms_dynamic_bindings')) {
            Schema::create('qdms_dynamic_bindings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('register_id')->unique();
                $table->string('source_key', 100);
                $table->json('field_map');
                $table->timestamp('last_synced_at')->nullable();
                $table->unsignedInteger('last_row_count')->default(0);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
                $table->index('source_key');
            });
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('qdms_dynamic_bindings');
    }
};
