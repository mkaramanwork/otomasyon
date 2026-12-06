<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $tables = [
        'qdms_audit_logs','qdms_publication_logs','qdms_assets','qdms_manuals',
        'qdms_entity_links','qdms_entities','qdms_workflow_actions','qdms_workflow_steps',
        'qdms_workflows','qdms_records','qdms_data_sources','qdms_fields',
        'qdms_document_references','qdms_document_sections','qdms_document_versions',
        'qdms_documents','qdms_template_versions','qdms_templates',
        'qdms_document_types','qdms_system_standards','qdms_standard_clauses',
        'qdms_standards','qdms_members','qdms_systems',
    ];

    public function up(): void
    {
        // All tables use their own prefix; pre-existing MKWeP tables are untouched.
        Schema::create('qdms_systems', function (Blueprint $t) {
            $t->id(); $t->string('code', 40)->unique(); $t->string('name');
            $t->text('scope')->nullable(); $t->string('status', 24)->default('active');
            $t->json('settings')->nullable(); $t->unsignedBigInteger('owner_user_id')->nullable();
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('qdms_members', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->unsignedBigInteger('user_id'); $t->string('role', 40)->default('viewer');
            $t->json('permissions')->nullable(); $t->timestamps();
            $t->unique(['system_id', 'user_id']); $t->index('user_id');
        });
        Schema::create('qdms_standards', function (Blueprint $t) {
            $t->id(); $t->string('code', 80); $t->string('edition', 40);
            $t->string('name'); $t->string('publisher')->nullable(); $t->json('metadata')->nullable();
            $t->timestamps(); $t->unique(['code','edition']);
        });
        Schema::create('qdms_standard_clauses', function (Blueprint $t) {
            $t->id(); $t->foreignId('standard_id')->constrained('qdms_standards')->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('qdms_standard_clauses')->nullOnDelete();
            $t->string('clause_code', 70); $t->string('title');
            $t->text('summary')->nullable(); $t->unsignedInteger('sort_order')->default(0);
            $t->json('metadata')->nullable(); $t->timestamps();
            $t->unique(['standard_id','clause_code']);
        });
        Schema::create('qdms_system_standards', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->foreignId('standard_id')->constrained('qdms_standards')->restrictOnDelete();
            $t->string('status', 24)->default('active'); $t->timestamps();
            $t->unique(['system_id','standard_id']);
        });
        Schema::create('qdms_document_types', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->string('code', 30); $t->string('name'); $t->string('number_prefix', 30)->nullable();
            $t->json('settings')->nullable(); $t->timestamps();
            $t->unique(['system_id','code']);
        });
        Schema::create('qdms_templates', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->foreignId('type_id')->nullable()->constrained('qdms_document_types')->nullOnDelete();
            $t->string('code', 80); $t->string('name'); $t->string('status', 24)->default('draft');
            $t->unsignedInteger('current_version')->default(1); $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps(); $t->softDeletes(); $t->unique(['system_id','code']);
        });
        Schema::create('qdms_template_versions', function (Blueprint $t) {
            $t->id(); $t->foreignId('template_id')->constrained('qdms_templates')->cascadeOnDelete();
            $t->unsignedInteger('version_no'); $t->json('header_schema')->nullable();
            $t->json('body_schema')->nullable(); $t->json('footer_schema')->nullable();
            $t->json('page_schema')->nullable(); $t->json('field_schema')->nullable();
            $t->string('state', 24)->default('draft'); $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps(); $t->unique(['template_id','version_no']);
        });
        Schema::create('qdms_documents', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->foreignId('type_id')->nullable()->constrained('qdms_document_types')->nullOnDelete();
            $t->foreignId('template_id')->nullable()->constrained('qdms_templates')->nullOnDelete();
            $t->string('doc_no', 100); $t->string('title'); $t->string('status', 30)->default('draft');
            $t->unsignedInteger('current_revision')->default(0);
            $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps(); $t->softDeletes();
            $t->unique(['system_id','doc_no']); $t->index(['system_id','status']);
        });
        Schema::create('qdms_document_versions', function (Blueprint $t) {
            $t->id(); $t->foreignId('document_id')->constrained('qdms_documents')->cascadeOnDelete();
            $t->foreignId('template_version_id')->nullable()->constrained('qdms_template_versions')->nullOnDelete();
            $t->unsignedInteger('revision_no'); $t->unsignedInteger('draft_iteration')->default(1);
            $t->string('status', 30)->default('draft');
            $t->json('content')->nullable(); $t->json('resolved_data_snapshot')->nullable();
            $t->json('brand_snapshot')->nullable(); $t->text('change_reason')->nullable();
            $t->timestamp('published_at')->nullable(); $t->unsignedBigInteger('created_by')->nullable();
            $t->string('content_sha256', 64)->nullable(); $t->timestamps();
            $t->unique(['document_id','revision_no','draft_iteration'], 'qdms_doc_rev_iteration_unique');
            $t->index(['document_id','status']);
        });
        Schema::create('qdms_document_sections', function (Blueprint $t) {
            $t->id(); $t->foreignId('version_id')->constrained('qdms_document_versions')->cascadeOnDelete();
            $t->uuid('section_uid'); $t->uuid('parent_uid')->nullable();
            $t->string('title'); $t->unsignedTinyInteger('level')->default(1);
            $t->unsignedInteger('sort_order')->default(0); $t->json('content')->nullable(); $t->timestamps();
            $t->unique(['version_id','section_uid']); $t->index(['version_id','sort_order']);
        });
        Schema::create('qdms_document_references', function (Blueprint $t) {
            $t->id(); $t->foreignId('source_version_id')->constrained('qdms_document_versions')->cascadeOnDelete();
            $t->foreignId('target_document_id')->nullable()->constrained('qdms_documents')->nullOnDelete();
            $t->foreignId('target_version_id')->nullable()->constrained('qdms_document_versions')->nullOnDelete();
            $t->string('external_source', 40)->nullable(); $t->unsignedBigInteger('external_id')->nullable();
            $t->uuid('section_uid')->nullable(); $t->string('reference_mode', 24)->default('latest');
            $t->string('display_label')->nullable(); $t->timestamps();
            $t->index(['source_version_id','target_document_id'], 'qdms_refs_source_target_idx');
        });
        Schema::create('qdms_fields', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->string('entity_type', 60); $t->string('field_key', 100); $t->string('label');
            $t->string('field_type', 40); $t->boolean('required')->default(false);
            $t->json('validation_rules')->nullable(); $t->json('options')->nullable();
            $t->json('display_rules')->nullable(); $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps(); $t->unique(['system_id','entity_type','field_key'], 'qdms_fields_scope_unique');
        });
        Schema::create('qdms_data_sources', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->string('key', 100); $t->string('name'); $t->string('driver', 40)->default('approved_provider');
            $t->json('config')->nullable(); $t->json('column_schema')->nullable();
            $t->string('status', 24)->default('inactive'); $t->timestamps();
            $t->unique(['system_id','key']);
        });
        Schema::create('qdms_records', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->string('record_type', 80); $t->string('record_no', 100)->nullable();
            $t->string('title')->nullable(); $t->string('status', 30)->default('draft');
            $t->json('payload')->nullable(); $t->json('data_snapshot')->nullable();
            $t->foreignId('document_version_id')->nullable()->constrained('qdms_document_versions')->nullOnDelete();
            $t->unsignedBigInteger('owner_user_id')->nullable(); $t->timestamps(); $t->softDeletes();
            $t->index(['system_id','record_type','status'], 'qdms_records_scope_index');
        });
        Schema::create('qdms_workflows', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->string('name'); $t->string('entity_type', 50)->default('document');
            $t->boolean('is_active')->default(true); $t->json('settings')->nullable(); $t->timestamps();
        });
        Schema::create('qdms_workflow_steps', function (Blueprint $t) {
            $t->id(); $t->foreignId('workflow_id')->constrained('qdms_workflows')->cascadeOnDelete();
            $t->unsignedInteger('step_order'); $t->string('name'); $t->string('action_type', 40);
            $t->string('assignee_mode', 40)->default('role'); $t->json('assignee_config')->nullable();
            $t->json('rules')->nullable(); $t->timestamps(); $t->unique(['workflow_id','step_order']);
        });
        Schema::create('qdms_workflow_actions', function (Blueprint $t) {
            $t->id(); $t->foreignId('workflow_id')->constrained('qdms_workflows')->restrictOnDelete();
            $t->foreignId('step_id')->nullable()->constrained('qdms_workflow_steps')->nullOnDelete();
            $t->string('subject_type', 40); $t->unsignedBigInteger('subject_id');
            $t->string('decision', 30); $t->text('comment')->nullable();
            $t->unsignedBigInteger('actor_user_id'); $t->timestamp('acted_at')->useCurrent();
            $t->json('metadata')->nullable(); $t->timestamps();
            $t->index(['subject_type','subject_id']);
        });
        Schema::create('qdms_entities', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->string('entity_type', 60); $t->string('name');
            $t->string('workspace_key', 100)->default('default');
            $t->decimal('position_x', 12, 3)->default(0); $t->decimal('position_y', 12, 3)->default(0);
            $t->string('target_type', 60)->nullable(); $t->unsignedBigInteger('target_id')->nullable();
            $t->json('payload')->nullable(); $t->timestamps();
            $t->index(['system_id','workspace_key']);
        });
        Schema::create('qdms_entity_links', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->foreignId('source_entity_id')->constrained('qdms_entities')->cascadeOnDelete();
            $t->foreignId('target_entity_id')->constrained('qdms_entities')->cascadeOnDelete();
            $t->string('relation_type', 60)->default('related');
            $t->json('payload')->nullable(); $t->timestamps();
            $t->index(['system_id','relation_type']);
        });
        Schema::create('qdms_manuals', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->foreignId('document_id')->nullable()->constrained('qdms_documents')->nullOnDelete();
            $t->string('manual_type', 40); $t->string('name');
            $t->json('build_schema')->nullable(); $t->json('source_version_map')->nullable();
            $t->string('status', 30)->default('draft'); $t->timestamps();
        });
        Schema::create('qdms_assets', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->constrained('qdms_systems')->cascadeOnDelete();
            $t->string('kind', 40); $t->string('disk', 40)->default('local');
            $t->string('path', 1024); $t->string('original_name')->nullable();
            $t->string('mime_type', 120)->nullable(); $t->unsignedBigInteger('size_bytes')->nullable();
            $t->string('sha256', 64)->nullable(); $t->string('visibility', 20)->default('private');
            $t->string('owner_type', 60)->nullable(); $t->unsignedBigInteger('owner_id')->nullable();
            $t->json('metadata')->nullable(); $t->unsignedBigInteger('uploaded_by')->nullable();
            $t->timestamps(); $t->index(['owner_type','owner_id']);
        });
        Schema::create('qdms_publication_logs', function (Blueprint $t) {
            $t->id(); $t->foreignId('document_version_id')->constrained('qdms_document_versions')->restrictOnDelete();
            $t->foreignId('asset_id')->nullable()->constrained('qdms_assets')->nullOnDelete();
            $t->string('event', 40); $t->unsignedInteger('page_count')->nullable();
            $t->string('file_sha256', 64)->nullable(); $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->timestamp('event_at')->useCurrent(); $t->json('metadata')->nullable();
            $t->timestamps();
        });
        Schema::create('qdms_audit_logs', function (Blueprint $t) {
            $t->id(); $t->foreignId('system_id')->nullable()->constrained('qdms_systems')->nullOnDelete();
            $t->string('subject_type', 70); $t->unsignedBigInteger('subject_id')->nullable();
            $t->string('action', 80); $t->unsignedBigInteger('actor_user_id')->nullable();
            $t->json('before')->nullable(); $t->json('after')->nullable();
            $t->string('request_id', 100)->nullable(); $t->string('ip_address', 45)->nullable();
            $t->timestamp('occurred_at')->useCurrent();
            $t->index(['subject_type','subject_id']); $t->index(['system_id','occurred_at']);
        });
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::dropIfExists($table);
        }
    }
};
