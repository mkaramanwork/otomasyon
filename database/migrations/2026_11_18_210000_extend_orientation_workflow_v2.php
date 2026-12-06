<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('orientation_plans',function(Blueprint $t){
            if(!Schema::hasColumn('orientation_plans','workflow_status'))$t->string('workflow_status',24)->nullable();
            if(!Schema::hasColumn('orientation_plans','responsible_person'))$t->string('responsible_person')->nullable();
            if(!Schema::hasColumn('orientation_plans','planned_start_date'))$t->date('planned_start_date')->nullable();
            if(!Schema::hasColumn('orientation_plans','planned_end_date'))$t->date('planned_end_date')->nullable();
        });
        Schema::table('orientation_activities',function(Blueprint $t){
            if(!Schema::hasColumn('orientation_activities','activity_status'))$t->string('activity_status',24)->nullable();
            if(!Schema::hasColumn('orientation_activities','actual_start_date'))$t->date('actual_start_date')->nullable();
            if(!Schema::hasColumn('orientation_activities','actual_end_date'))$t->date('actual_end_date')->nullable();
            if(!Schema::hasColumn('orientation_activities','evaluation_notes'))$t->text('evaluation_notes')->nullable();
            if(!Schema::hasColumn('orientation_activities','outcome'))$t->string('outcome',20)->nullable();
            if(!Schema::hasColumn('orientation_activities','is_required'))$t->boolean('is_required')->default(true);
        });
    }
    public function down(): void {
        // Intentional no-op: never discard personnel training evidence on rollback.
    }
};
