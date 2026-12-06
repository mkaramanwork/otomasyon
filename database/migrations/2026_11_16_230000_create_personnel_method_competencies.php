<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('personnel_method_competencies', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('personnel_id')->index();
            // Lab method + tested parameter are a single catalog record.
            $table->unsignedBigInteger('lab_parameter_id')->index();
            $table->string('status', 32)->default('planned');
            $table->string('level', 32)->nullable();
            $table->date('training_at')->nullable();
            $table->date('evaluated_at')->nullable();
            $table->string('evaluation_result', 16)->nullable();
            $table->unsignedBigInteger('evaluated_by')->nullable();
            $table->text('evidence_reference')->nullable();
            $table->text('evaluation_notes')->nullable();
            $table->date('authorized_at')->nullable();
            $table->unsignedBigInteger('authorized_by')->nullable();
            $table->date('valid_until')->nullable();
            $table->date('last_reviewed_at')->nullable();
            $table->date('next_review_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['personnel_id', 'lab_parameter_id'], 'personnel_method_unique');
            $table->index(['status', 'next_review_on']);
        });

        Schema::create('personnel_method_competency_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_method_competency_id');
            $table->foreign('personnel_method_competency_id', 'pmc_events_parent_fk')
                ->references('id')->on('personnel_method_competencies')->cascadeOnDelete();
            $table->string('action', 32);
            $table->json('details')->nullable();
            $table->unsignedBigInteger('changed_by')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        // Keep existing activities and allow activities without a method.
        Schema::table('orientation_activities', function (Blueprint $table) {
            $table->unsignedBigInteger('lab_parameter_id')->nullable()->after('orientation_plan_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('orientation_activities', function (Blueprint $table) {
            $table->dropColumn('lab_parameter_id');
        });
        Schema::dropIfExists('personnel_method_competency_events');
        Schema::dropIfExists('personnel_method_competencies');
    }
};
