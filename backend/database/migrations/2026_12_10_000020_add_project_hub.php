<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->boolean('hub_enabled')->default(false);
            $table->string('category', 24)->default('practice');
            $table->text('requirements')->nullable();
            $table->text('terms')->nullable();
            $table->dateTime('applications_close_at')->nullable();
            $table->dateTime('due_at')->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('repository_url', 500)->nullable();
            $table->index(['status', 'category'], 'project_hub_discovery');
        });
        Schema::table('project_skills', fn (Blueprint $table) => $table->boolean('requires_verified')->default(false));
        Schema::table('project_applications', function (Blueprint $table): void {
            $table->string('portfolio_url', 500)->nullable();
            $table->json('skill_match')->nullable();
            $table->dateTime('terms_accepted_at')->nullable();
        });
        Schema::create('project_milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->text('criteria');
            $table->dateTime('due_at');
            $table->unsignedInteger('amount_minor')->default(0);
            $table->timestamps();
        });
        Schema::table('project_tasks', function (Blueprint $table): void {
            $table->foreignId('project_milestone_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('description')->nullable();
            $table->string('repository_url', 500)->nullable();
        });
        Schema::table('project_deliverables', function (Blueprint $table): void {
            $table->text('body')->nullable();
            $table->string('submission_url', 500)->nullable();
            $table->uuid('operation_key')->nullable()->unique();
        });
        Schema::create('project_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_deliverable_id')->constrained()->restrictOnDelete();
            $table->string('storage_key')->unique();
            $table->string('name', 180);
            $table->timestamps();
        });
        Schema::create('project_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_task_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->timestamps();
        });
        Schema::table('project_payments', function (Blueprint $table): void {
            $table->foreignId('project_milestone_id')->nullable()->constrained()->restrictOnDelete();
            $table->unique(['project_milestone_id', 'payee_id'], 'project_payment_milestone_payee');
        });
        Schema::table('project_disputes', fn (Blueprint $table) => $table->text('resolution')->nullable());
        Schema::create('project_portfolio_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_deliverable_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('portfolio_item_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('authorized_by')->constrained('users')->restrictOnDelete();
            $table->string('permission_reference', 160);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_portfolio_evidence');
        Schema::table('project_disputes', fn (Blueprint $table) => $table->dropColumn('resolution'));
        Schema::table('project_payments', function (Blueprint $table): void {
            $table->dropForeign(['project_milestone_id']);
            $table->dropUnique('project_payment_milestone_payee');
            $table->dropColumn('project_milestone_id');
        });
        Schema::dropIfExists('project_comments');
        Schema::dropIfExists('project_attachments');
        Schema::table('project_deliverables', function (Blueprint $table): void {
            $table->dropUnique(['operation_key']);
            $table->dropColumn(['body', 'submission_url', 'operation_key']);
        });
        Schema::table('project_tasks', function (Blueprint $table): void {
            $table->dropForeign(['project_milestone_id']);
            $table->dropColumn(['project_milestone_id', 'description', 'repository_url']);
        });
        Schema::dropIfExists('project_milestones');
        Schema::table('project_applications', fn (Blueprint $table) => $table->dropColumn(['portfolio_url', 'skill_match', 'terms_accepted_at']));
        Schema::table('project_skills', fn (Blueprint $table) => $table->dropColumn('requires_verified'));
        Schema::table('projects', function (Blueprint $table): void {
            $table->dropIndex('project_hub_discovery');
            $table->dropColumn(['hub_enabled', 'category', 'requirements', 'terms', 'applications_close_at', 'due_at', 'currency', 'repository_url']);
        });
    }
};
