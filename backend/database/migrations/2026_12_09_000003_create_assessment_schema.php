<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rubrics', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('rubric_criteria', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('rubric_id')->constrained('rubrics')->restrictOnDelete();
            $table->string('name');
            $table->decimal('max_score', 14, 2);
            $table->unsignedInteger('position');
            $table->unique(['rubric_id', 'position'], 'u_rubric_criteria_d47da97e');
            $table->timestamps();
        });

        Schema::create('assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_id')->constrained('lessons')->restrictOnDelete();
            $table->foreignId('rubric_id')->nullable()->constrained('rubrics')->restrictOnDelete();
            $table->string('title');
            $table->text('instructions');
            $table->timestamps();
        });

        Schema::create('submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('assignment_id')->constrained('assignments')->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->string('status');
            $table->dateTime('submitted_at')->nullable();
            $table->unique(['assignment_id', 'enrollment_id', 'attempt_number'], 'u_submissions_ed270f8a');
            $table->timestamps();
        });

        Schema::create('submission_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('submission_id')->constrained('submissions')->restrictOnDelete();
            $table->string('storage_key')->unique();
            $table->string('file_name');
            $table->timestamps();
        });

        Schema::create('submission_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('submission_id')->constrained('submissions')->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->text('feedback')->nullable();
            $table->decimal('score', 14, 2)->nullable();
            $table->unique(['submission_id', 'reviewer_id'], 'u_submission_reviews_9d0239f8');
            $table->timestamps();
        });

        Schema::create('review_scores', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('submission_review_id')->constrained('submission_reviews')->restrictOnDelete();
            $table->foreignId('rubric_criterion_id')->constrained('rubric_criteria')->restrictOnDelete();
            $table->decimal('score', 14, 2);
            $table->unique(['submission_review_id', 'rubric_criterion_id'], 'u_review_scores_e9095437');
            $table->timestamps();
        });

        Schema::create('quizzes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_id')->constrained('lessons')->restrictOnDelete();
            $table->string('title');
            $table->timestamps();
        });

        Schema::create('questions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->restrictOnDelete();
            $table->text('prompt');
            $table->unsignedInteger('position');
            $table->unique(['quiz_id', 'position'], 'u_questions_71f0e201');
            $table->timestamps();
        });

        Schema::create('question_options', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->text('body');
            $table->unsignedInteger('position');
            $table->boolean('is_correct');
            $table->unique(['question_id', 'position'], 'u_question_options_1acd2355');
            $table->timestamps();
        });

        Schema::create('quiz_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quiz_id')->constrained('quizzes')->restrictOnDelete();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->dateTime('started_at');
            $table->dateTime('submitted_at')->nullable();
            $table->unique(['quiz_id', 'enrollment_id', 'attempt_number'], 'u_quiz_attempts_f089c131');
            $table->timestamps();
        });

        Schema::create('quiz_answers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quiz_attempt_id')->constrained('quiz_attempts')->restrictOnDelete();
            $table->foreignId('question_id')->constrained('questions')->restrictOnDelete();
            $table->foreignId('question_option_id')->nullable()->constrained('question_options')->restrictOnDelete();
            $table->text('response')->nullable();
            $table->unique(['quiz_attempt_id', 'question_id'], 'u_quiz_answers_93e5841b');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_answers');
        Schema::dropIfExists('quiz_attempts');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
        Schema::dropIfExists('quizzes');
        Schema::dropIfExists('review_scores');
        Schema::dropIfExists('submission_reviews');
        Schema::dropIfExists('submission_files');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('assignments');
        Schema::dropIfExists('rubric_criteria');
        Schema::dropIfExists('rubrics');
    }
};
