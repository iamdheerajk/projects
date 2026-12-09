<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('missions', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description');
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('mission_completions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mission_id')->constrained('missions')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->dateTime('completed_at');
            $table->unique(['mission_id', 'user_id'], 'u_mission_completions_cffe25b2');
            $table->timestamps();
        });

        Schema::create('streaks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('current_days');
            $table->unsignedInteger('longest_days');
            $table->date('last_active_on')->nullable();
            $table->timestamps();
        });

        Schema::create('xp_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->integer('points');
            $table->string('reason');
            $table->string('operation_key')->unique();
            $table->index(['user_id', 'created_at'], 'i_xp_transactions_e6ce4f04');
            $table->timestamps();
        });

        Schema::create('achievements', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description');
            $table->timestamps();
        });

        Schema::create('user_achievements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('achievement_id')->constrained('achievements')->restrictOnDelete();
            $table->dateTime('achieved_at');
            $table->unique(['user_id', 'achievement_id'], 'u_user_achievements_d766289c');
            $table->timestamps();
        });

        Schema::create('badges', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('image_key')->nullable();
            $table->timestamps();
        });

        Schema::create('user_badges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('badge_id')->constrained('badges')->restrictOnDelete();
            $table->dateTime('awarded_at');
            $table->unique(['user_id', 'badge_id'], 'u_user_badges_cad77cc6');
            $table->timestamps();
        });

        Schema::create('focus_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('lesson_id')->nullable()->constrained('lessons')->restrictOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->index(['user_id', 'started_at'], 'i_focus_sessions_879c0583');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('focus_sessions');
        Schema::dropIfExists('user_badges');
        Schema::dropIfExists('badges');
        Schema::dropIfExists('user_achievements');
        Schema::dropIfExists('achievements');
        Schema::dropIfExists('xp_transactions');
        Schema::dropIfExists('streaks');
        Schema::dropIfExists('mission_completions');
        Schema::dropIfExists('missions');
    }
};
