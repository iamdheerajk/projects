<?php

use App\Services\LegacyCourseImport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('suspended_at')->nullable();
        });
        Schema::table('courses', function (Blueprint $table): void {
            $table->text('description')->nullable();
            $table->string('thumbnail_url', 2048)->nullable();
            $table->string('difficulty', 24)->default('beginner');
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->text('prerequisites')->nullable();
            $table->json('outcomes')->nullable();
            $table->decimal('price', 14, 2)->default(0);
            $table->char('currency', 3)->default('INR');
            $table->unsignedInteger('access_days')->nullable();
            $table->boolean('certificate_eligible')->default(false);
        });
        Schema::create('course_skills', function (Blueprint $table): void {
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained()->restrictOnDelete();
            $table->primary(['course_id', 'skill_id']);
        });
        Schema::table('assignments', function (Blueprint $table): void {
            $table->string('kind', 20)->default('assignment');
        });
        DB::table('public_courses')->orderBy('slug')->chunk(100, function ($projections): void {
            foreach ($projections as $projection) {
                app(LegacyCourseImport::class)->import($projection);
            }
        });
    }

    public function down(): void
    {
        Schema::table('assignments', fn (Blueprint $table) => $table->dropColumn('kind'));
        Schema::dropIfExists('course_skills');
        Schema::table('courses', fn (Blueprint $table) => $table->dropColumn([
            'description', 'thumbnail_url', 'difficulty', 'duration_minutes', 'prerequisites', 'outcomes',
            'price', 'currency', 'access_days', 'certificate_eligible',
        ]));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('suspended_at'));
    }
};
