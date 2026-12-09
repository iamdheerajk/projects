<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_content', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->constrained('users')->restrictOnDelete();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('body');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('reels', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('career_article_id')->unique()->constrained('career_content')->restrictOnDelete();
            $table->foreignId('video_asset_id')->constrained('video_assets')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('opportunities', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description');
            $table->string('status');
            $table->dateTime('deadline')->nullable();
            $table->timestamps();
        });

        Schema::create('internships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('opportunity_id')->unique()->constrained('opportunities')->restrictOnDelete();
            $table->unsignedInteger('duration_weeks');
            $table->string('location')->nullable();
            $table->timestamps();
        });

        Schema::create('career_roadmaps', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('career_roadmap_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('career_roadmap_id')->constrained('career_roadmaps')->restrictOnDelete();
            $table->foreignId('career_article_id')->nullable()->constrained('career_content')->restrictOnDelete();
            $table->string('title');
            $table->unsignedInteger('position');
            $table->unique(['career_roadmap_id', 'position'], 'u_career_roadmap_steps_1812bb6d');
            $table->timestamps();
        });

        Schema::create('career_bookmarks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('opportunity_id')->constrained('opportunities')->restrictOnDelete();
            $table->unique(['user_id', 'opportunity_id'], 'u_career_bookmarks_7af5f598');
            $table->timestamps();
        });

        Schema::create('career_content_bookmarks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('career_article_id')->constrained('career_content')->restrictOnDelete();
            $table->unique(['user_id', 'career_article_id'], 'u_career_content_bookmarks_355e0e73');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('career_content_bookmarks');
        Schema::dropIfExists('career_bookmarks');
        Schema::dropIfExists('career_roadmap_steps');
        Schema::dropIfExists('career_roadmaps');
        Schema::dropIfExists('internships');
        Schema::dropIfExists('opportunities');
        Schema::dropIfExists('reels');
        Schema::dropIfExists('career_content');
    }
};
