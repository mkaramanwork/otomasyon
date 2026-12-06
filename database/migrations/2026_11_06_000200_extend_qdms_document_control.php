<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('qdms_document_types', 'deleted_at')) {
            Schema::table('qdms_document_types', fn (Blueprint $t) => $t->softDeletes());
        }
        if (!Schema::hasTable('qdms_document_distributions')) {
            Schema::create('qdms_document_distributions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('system_id')->constrained('qdms_systems')->restrictOnDelete();
                $t->foreignId('document_id')->constrained('qdms_documents')->restrictOnDelete();
                $t->foreignId('version_id')->constrained('qdms_document_versions')->restrictOnDelete();
                $t->unsignedBigInteger('recipient_user_id')->nullable();
                $t->string('recipient_label', 180)->nullable();
                $t->string('point_of_use', 180); $t->string('channel', 30)->default('digital');
                $t->string('status', 25)->default('active');
                $t->timestamp('delivered_at')->nullable(); $t->timestamp('acknowledged_at')->nullable();
                $t->timestamp('withdrawn_at')->nullable();
                $t->unsignedBigInteger('delivered_by')->nullable(); $t->unsignedBigInteger('withdrawn_by')->nullable();
                $t->text('notes')->nullable(); $t->timestamps();
                $t->index(['system_id','status']); $t->index(['document_id','status']);
            });
        }
        if (!Schema::hasTable('qdms_document_reviews')) {
            Schema::create('qdms_document_reviews', function (Blueprint $t) {
                $t->id();
                $t->foreignId('system_id')->constrained('qdms_systems')->restrictOnDelete();
                $t->foreignId('document_id')->constrained('qdms_documents')->restrictOnDelete();
                $t->foreignId('version_id')->constrained('qdms_document_versions')->restrictOnDelete();
                $t->unsignedBigInteger('assigned_user_id')->nullable();
                $t->date('due_date'); $t->string('status', 25)->default('pending');
                $t->string('decision', 30)->nullable(); $t->text('notes')->nullable();
                $t->unsignedBigInteger('completed_by')->nullable(); $t->timestamp('completed_at')->nullable();
                $t->timestamps(); $t->index(['system_id','status','due_date']);
            });
        }
        if (!Schema::hasTable('qdms_external_documents')) {
            Schema::create('qdms_external_documents', function (Blueprint $t) {
                $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->restrictOnDelete();
                $t->string('reference_no', 100); $t->string('title');
                $t->string('issuer', 180)->nullable(); $t->string('edition', 100)->nullable();
                $t->string('source_url', 2048)->nullable(); $t->date('effective_date')->nullable();
                $t->date('review_due_date')->nullable();
                $t->unsignedBigInteger('owner_user_id')->nullable();
                $t->string('status', 25)->default('pending'); $t->foreignId('asset_id')->nullable()->constrained('qdms_assets')->nullOnDelete();
                $t->unsignedBigInteger('verified_by')->nullable(); $t->timestamp('verified_at')->nullable(); $t->text('notes')->nullable();
                $t->timestamps(); $t->softDeletes();
                $t->unique(['system_id','reference_no']); $t->index(['system_id','status']);
            });
        }
        if (!Schema::hasTable('qdms_external_document_versions')) {
            Schema::create('qdms_external_document_versions', function (Blueprint $t) {
                $t->id();
                $t->foreignId('external_document_id')->constrained('qdms_external_documents')->restrictOnDelete();
                $t->unsignedInteger('version_no'); $t->string('edition',100)->nullable();
                $t->foreignId('asset_id')->nullable()->constrained('qdms_assets')->nullOnDelete();
                $t->string('source_url',2048)->nullable();
                $t->string('status',25)->default('pending');
                $t->unsignedBigInteger('registered_by')->nullable();
                $t->unsignedBigInteger('verified_by')->nullable();
                $t->timestamp('verified_at')->nullable(); $t->text('verification_note')->nullable();
                $t->timestamps(); $t->unique(['external_document_id','version_no'],'qdms_ext_version_unique');
            });
        }
        if (!Schema::hasTable('qdms_retention_policies')) {
            Schema::create('qdms_retention_policies', function (Blueprint $t) {
                $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->restrictOnDelete();
                $t->string('record_class', 120); $t->unsignedInteger('retention_months')->nullable();
                $t->text('basis')->nullable(); $t->string('storage_location', 220)->nullable();
                $t->string('access_class', 40)->default('restricted');
                $t->text('backup_control')->nullable(); $t->text('protection_control')->nullable();
                $t->text('disposal_method')->nullable(); $t->boolean('active')->default(true);
                $t->timestamps(); $t->unique(['system_id','record_class']);
            });
        }
    }
    public function down(): void
    {
        Schema::dropIfExists('qdms_retention_policies');
        Schema::dropIfExists('qdms_external_document_versions');
        Schema::dropIfExists('qdms_external_documents');
        Schema::dropIfExists('qdms_document_reviews');
        Schema::dropIfExists('qdms_document_distributions');
        if (Schema::hasColumn('qdms_document_types','deleted_at')) {
            Schema::table('qdms_document_types', fn (Blueprint $t) => $t->dropSoftDeletes());
        }
    }
};
