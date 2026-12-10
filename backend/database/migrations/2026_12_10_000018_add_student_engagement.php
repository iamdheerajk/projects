<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enrollments', fn (Blueprint $table) => $table->dateTime('completed_at')->nullable());
        DB::table('enrollments')->where('status', 'completed')->select(['id', 'enrolled_at', 'updated_at'])
            ->chunkById(200, function ($enrollments): void {
                foreach ($enrollments as $enrollment) {
                    $completed = DB::table('lesson_progress')->where('enrollment_id', $enrollment->id)->max('completed_at');
                    DB::table('enrollments')->where('id', $enrollment->id)->update([
                        'completed_at' => $completed ?? $enrollment->updated_at ?? $enrollment->enrolled_at,
                    ]);
                }
            });
        Schema::create('student_daily_missions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->string('kind', 24);
            $table->unsignedSmallInteger('target');
            $table->dateTime('completed_at')->nullable();
            $table->unique(['user_id', 'day']);
            $table->timestamps();
        });
        Schema::table('student_onboarding', fn (Blueprint $table) => $table->unsignedTinyInteger('weekly_outcomes')->nullable());
        Schema::table('notifications', fn (Blueprint $table) => $table->string('operation_key', 100)->nullable()->unique());
        foreach ([
            'first-lesson' => 'First lesson completed',
            'first-quiz' => 'Knowledge check passed',
            'first-practical' => 'First work approved',
            'first-skill' => 'First verified skill',
            'first-course' => 'First course completed',
        ] as $slug => $title) {
            DB::table('badges')->insertOrIgnore(['slug' => $slug, 'title' => $title, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropUnique(['operation_key']);
            $table->dropColumn('operation_key');
        });
        Schema::table('student_onboarding', fn (Blueprint $table) => $table->dropColumn('weekly_outcomes'));
        Schema::dropIfExists('student_daily_missions');
        Schema::table('enrollments', fn (Blueprint $table) => $table->dropColumn('completed_at'));
    }
};
