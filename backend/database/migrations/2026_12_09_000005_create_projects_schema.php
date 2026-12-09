<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('project_skills', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->restrictOnDelete();
            $table->unique(['project_id', 'skill_id'], 'u_project_skills_92bfe954');
            $table->timestamps();
        });

        Schema::create('project_applications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status');
            $table->text('cover_note')->nullable();
            $table->unique(['project_id', 'user_id'], 'u_project_applications_2c77c815');
            $table->timestamps();
        });

        Schema::create('project_teams', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('name');
            $table->unique(['project_id', 'name'], 'u_project_teams_814ac605');
            $table->timestamps();
        });

        Schema::create('project_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_team_id')->constrained('project_teams')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('role');
            $table->unique(['project_team_id', 'user_id'], 'u_project_members_23ef803d');
            $table->timestamps();
        });

        Schema::create('project_tasks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_team_id')->constrained('project_teams')->restrictOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('project_members')->nullOnDelete();
            $table->string('title');
            $table->string('status');
            $table->dateTime('due_at')->nullable();
            $table->timestamps();
        });

        Schema::create('project_deliverables', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_task_id')->constrained('project_tasks')->restrictOnDelete();
            $table->foreignId('submitter_id')->constrained('project_members')->restrictOnDelete();
            $table->string('storage_key');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('project_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_deliverable_id')->constrained('project_deliverables')->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->decimal('score', 14, 2)->nullable();
            $table->text('feedback')->nullable();
            $table->unique(['project_deliverable_id', 'reviewer_id'], 'u_project_reviews_97697905');
            $table->timestamps();
        });

        Schema::create('project_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('payee_id')->constrained('users')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3);
            $table->string('status');
            $table->string('reference')->unique();
            $table->timestamps();
        });

        Schema::create('project_disputes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->foreignId('opened_by_id')->constrained('users')->restrictOnDelete();
            $table->string('status');
            $table->text('reason');
            $table->dateTime('resolved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_disputes');
        Schema::dropIfExists('project_payments');
        Schema::dropIfExists('project_reviews');
        Schema::dropIfExists('project_deliverables');
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('project_members');
        Schema::dropIfExists('project_teams');
        Schema::dropIfExists('project_applications');
        Schema::dropIfExists('project_skills');
        Schema::dropIfExists('projects');
    }
};
