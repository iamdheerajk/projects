<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quizzes', function (Blueprint $table): void {
            $table->unsignedSmallInteger('time_limit_seconds')->nullable();
            $table->unsignedTinyInteger('attempt_limit')->nullable();
            $table->unsignedTinyInteger('pass_score')->default(70);
        });
        Schema::table('questions', function (Blueprint $table): void {
            $table->string('kind', 25)->default('multiple_choice');
            $table->json('accepted_answers')->nullable();
            $table->text('explanation')->nullable();
        });
        Schema::table('quiz_attempts', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable();
            $table->json('draft_answers')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->index(['submitted_at', 'score'], 'quiz_review_queue');
        });
        Schema::table('quiz_answers', function (Blueprint $table): void {
            $table->json('selected_options')->nullable();
            $table->boolean('is_correct')->nullable();
            $table->text('feedback')->nullable();
        });
        Schema::table('assignments', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('approval_required')->default(false);
            $table->string('code_language', 25)->nullable();
            $table->mediumText('starter_code')->nullable();
        });
        Schema::create('assignment_skills', function (Blueprint $table): void {
            $table->foreignId('assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->restrictOnDelete();
            $table->primary(['assignment_id', 'skill_id']);
        });
        Schema::table('submissions', function (Blueprint $table): void {
            $table->string('repository_url', 500)->nullable();
            $table->string('project_url', 500)->nullable();
            $table->mediumText('code')->nullable();
            $table->unsignedInteger('revision')->default(0);
            $table->index(['status', 'submitted_at'], 'assignment_review_queue');
        });
        Schema::table('review_scores', fn (Blueprint $table) => $table->text('comment')->nullable());
        Schema::table('submission_files', function (Blueprint $table): void {
            $table->unsignedInteger('size_bytes')->nullable();
            $table->uuid('operation_key')->nullable();
            $table->unique(['operation_key', 'submission_id'], 'submission_file_operation_unique');
        });
        Schema::table('skill_evidence', function (Blueprint $table): void {
            $table->string('level', 20)->default('self_declared');
            $table->foreignId('submission_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->unique(['submission_id', 'skill_id'], 'submission_skill_evidence');
        });
    }

    public function down(): void
    {
        Schema::table('skill_evidence', function (Blueprint $table): void {
            $table->dropForeign(['submission_id']);
            $table->dropForeign(['verified_by']);
            $table->dropUnique('submission_skill_evidence');
            $table->dropColumn(['submission_id', 'verified_by', 'verified_at', 'level']);
        });
        Schema::table('submission_files', function (Blueprint $table): void {
            $table->dropUnique('submission_file_operation_unique');
            $table->dropColumn(['size_bytes', 'operation_key']);
        });
        Schema::table('review_scores', fn (Blueprint $table) => $table->dropColumn('comment'));
        Schema::table('submissions', function (Blueprint $table): void {
            $table->dropIndex('assignment_review_queue');
            $table->dropColumn(['repository_url', 'project_url', 'code', 'revision']);
        });
        Schema::dropIfExists('assignment_skills');
        Schema::table('assignments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
            $table->dropColumn(['approval_required', 'code_language', 'starter_code']);
        });
        Schema::table('quiz_answers', fn (Blueprint $table) => $table->dropColumn(['selected_options', 'is_correct', 'feedback']));
        Schema::table('quiz_attempts', function (Blueprint $table): void {
            $table->dropIndex('quiz_review_queue');
            $table->dropColumn(['expires_at', 'draft_answers', 'revision']);
        });
        Schema::table('questions', fn (Blueprint $table) => $table->dropColumn(['kind', 'accepted_answers', 'explanation']));
        Schema::table('quizzes', fn (Blueprint $table) => $table->dropColumn(['time_limit_seconds', 'attempt_limit', 'pass_score']));
    }
};
