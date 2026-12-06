<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('supplier_evaluation_questions', function (Blueprint $table) {
            $table->id();
            $table->string('question_text', 500);
            $table->json('options_json');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('supplier_evaluation_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_evaluation_id')->constrained('supplier_evaluations')->restrictOnDelete();
            // Snapshot holds meaning even when a question is edited or deactivated.
            $table->foreignId('supplier_evaluation_question_id')->constrained(table: 'supplier_evaluation_questions', indexName: 'fk_sea_question')->restrictOnDelete();
            $table->string('question_text_snapshot', 500);
            $table->string('answer_text_snapshot', 500);
            $table->unsignedInteger('points_awarded');
            $table->unsignedInteger('max_points_snapshot');
            $table->timestamps();
            $table->unique(['supplier_evaluation_id', 'supplier_evaluation_question_id'], 'supplier_eval_answer_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_evaluation_answers');
        Schema::dropIfExists('supplier_evaluation_questions');
    }
};
