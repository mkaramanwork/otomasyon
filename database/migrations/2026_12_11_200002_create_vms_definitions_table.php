<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('vms_definitions', function (Blueprint $t) {
            $t->id(); $t->string('type',32); $t->string('code',80); $t->string('name',200);
            $t->string('source_key',150)->nullable()->unique(); $t->json('source_snapshot')->nullable();
            $t->json('metadata'); $t->boolean('is_active')->default(true); $t->unsignedBigInteger('created_by'); $t->timestamps();
            $t->unique(['type','code']); $t->index(['type','is_active']);
        });
    }
    public function down(): void { Schema::dropIfExists('vms_definitions'); }
};
