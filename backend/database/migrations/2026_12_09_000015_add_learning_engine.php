<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_progress', function (Blueprint $table): void {
            $table->foreignId('watched_asset_id')->nullable()->constrained('video_assets')->nullOnDelete();
            $table->json('watched_intervals')->nullable();
            $table->timestamp('reading_confirmed_at')->nullable();
        });
        Schema::table('learning_sessions', function (Blueprint $table): void {
            $table->uuid('client_key')->nullable();
            $table->foreignId('study_video_id')->nullable()->constrained('video_assets')->nullOnDelete();
            $table->unsignedInteger('last_sequence')->default(0);
            $table->unsignedInteger('watched_ms')->default(0);
            $table->timestamp('last_activity_at')->nullable();
            $table->unique(['client_key', 'enrollment_id', 'lesson_id'], 'learning_session_client_unique');
        });
        Schema::create('learning_activity', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('learning_session_id')->constrained()->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->index();
        });
        Schema::create('lesson_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->text('body');
            $table->unsignedInteger('revision');
            $table->timestamps();
            $table->unique(['enrollment_id', 'lesson_id']);
        });
        Schema::table('quiz_attempts', function (Blueprint $table): void {
            $table->uuid('operation_key')->nullable();
            $table->unsignedTinyInteger('score')->nullable();
            $table->unique(['operation_key', 'quiz_id', 'enrollment_id'], 'quiz_submission_operation_unique');
        });
        Schema::table('focus_sessions', function (Blueprint $table): void {
            $table->unsignedInteger('target_seconds')->default(1500);
            $table->unsignedInteger('remaining_seconds')->default(1500);
            $table->unsignedInteger('revision')->default(1);
            $table->string('goal', 180)->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('running_since')->nullable();
            $table->uuid('client_key')->nullable();
            $table->unique(['client_key', 'user_id'], 'focus_session_client_unique');
        });
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $table->uuid('operation_key')->nullable();
            $table->text('reply')->nullable();
            $table->unique(['operation_key', 'user_id'], 'lesson_support_operation_unique');
        });
    }

    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table): void {
            $table->dropUnique('lesson_support_operation_unique');
            $table->dropConstrainedForeignId('lesson_id');
            $table->dropColumn(['operation_key', 'reply']);
        });
        Schema::table('focus_sessions', function (Blueprint $table): void {
            $table->dropUnique('focus_session_client_unique');
            $table->dropColumn(['target_seconds', 'remaining_seconds', 'revision', 'goal', 'paused_at', 'running_since', 'client_key']);
        });
        Schema::table('quiz_attempts', function (Blueprint $table): void {
            $table->dropUnique('quiz_submission_operation_unique');
            $table->dropColumn(['operation_key', 'score']);
        });
        Schema::dropIfExists('lesson_notes');
        Schema::dropIfExists('learning_activity');
        Schema::table('learning_sessions', function (Blueprint $table): void {
            $table->dropUnique('learning_session_client_unique');
            $table->dropConstrainedForeignId('study_video_id');
            $table->dropColumn(['client_key', 'last_sequence', 'watched_ms', 'last_activity_at']);
        });
        Schema::table('lesson_progress', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('watched_asset_id');
            $table->dropColumn(['watched_intervals', 'reading_confirmed_at']);
        });
    }
};
