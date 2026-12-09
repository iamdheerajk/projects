<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('summary');
            $table->string('status');
            $table->dateTime('published_at')->nullable();
            $table->index(['status', 'published_at'], 'i_courses_b112ae33');
            $table->timestamps();
        });

        Schema::create('course_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignId('category_id')->constrained('categories')->restrictOnDelete();
            $table->unique(['course_id', 'category_id'], 'u_course_categories_5a45f5c3');
            $table->timestamps();
        });

        Schema::create('course_instructors', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->foreignId('instructor_id')->constrained('users')->restrictOnDelete();
            $table->unique(['course_id', 'instructor_id'], 'u_course_instructors_96c3f958');
            $table->timestamps();
        });

        Schema::create('modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->string('title');
            $table->unsignedInteger('position');
            $table->unique(['course_id', 'position'], 'u_modules_4c330600');
            $table->timestamps();
        });

        Schema::create('video_assets', function (Blueprint $table): void {
            $table->id();
            $table->string('storage_key')->unique();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('lessons', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_id')->constrained('modules')->restrictOnDelete();
            $table->string('title');
            $table->unsignedInteger('position');
            $table->foreignId('video_asset_id')->nullable()->constrained('video_assets')->restrictOnDelete();
            $table->text('body')->nullable();
            $table->unique(['module_id', 'position'], 'u_lessons_b77d9fe5');
            $table->timestamps();
        });

        Schema::create('lesson_resources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lesson_id')->constrained('lessons')->restrictOnDelete();
            $table->string('title');
            $table->string('storage_key');
            $table->unsignedInteger('position');
            $table->unique(['lesson_id', 'position'], 'u_lesson_resources_46f74685');
            $table->timestamps();
        });

        Schema::create('enrollments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->string('status');
            $table->dateTime('enrolled_at');
            $table->unique(['user_id', 'course_id'], 'u_enrollments_61d6bc3f');
            $table->index(['course_id', 'status'], 'i_enrollments_7c0cdcad');
            $table->timestamps();
        });

        Schema::create('course_entitlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->string('status');
            $table->dateTime('expires_at')->nullable();
            $table->unique(['user_id', 'course_id'], 'u_course_entitlements_61d6bc3f');
            $table->timestamps();
        });

        Schema::create('entitlement_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('course_entitlement_id')->constrained('course_entitlements')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->string('reason');
            $table->string('operation_key')->unique();
            $table->dateTime('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('lesson_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('lesson_id')->constrained('lessons')->restrictOnDelete();
            $table->unsignedInteger('position_seconds');
            $table->dateTime('completed_at')->nullable();
            $table->unique(['enrollment_id', 'lesson_id'], 'u_lesson_progress_bca7e0cb');
            $table->timestamps();
        });

        Schema::create('learning_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('enrollment_id')->constrained('enrollments')->restrictOnDelete();
            $table->foreignId('lesson_id')->constrained('lessons')->restrictOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->index(['enrollment_id', 'started_at'], 'i_learning_sessions_08c1119e');
            $table->timestamps();
        });

        Schema::create('learning_goals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->date('target_date')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('learning_paths', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->text('description');
            $table->string('status');
            $table->timestamps();
        });

        Schema::create('learning_path_courses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('learning_path_id')->constrained('learning_paths')->restrictOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->unsignedInteger('position');
            $table->unique(['learning_path_id', 'course_id'], 'u_learning_path_courses_93b45543');
            $table->unique(['learning_path_id', 'position'], 'u_learning_path_courses_d69f5705');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learning_path_courses');
        Schema::dropIfExists('learning_paths');
        Schema::dropIfExists('learning_goals');
        Schema::dropIfExists('learning_sessions');
        Schema::dropIfExists('lesson_progress');
        Schema::dropIfExists('entitlement_events');
        Schema::dropIfExists('course_entitlements');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('lesson_resources');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('video_assets');
        Schema::dropIfExists('modules');
        Schema::dropIfExists('course_instructors');
        Schema::dropIfExists('course_categories');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('categories');
    }
};
