<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('credential_epoch')->default(0);
        });
        Schema::create('student_onboarding', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->json('interests')->nullable();
            $table->string('career_goal', 240)->nullable();
            $table->string('skill_level', 24)->nullable();
            $table->string('schedule', 24)->nullable();
            $table->unsignedSmallInteger('daily_minutes')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_onboarding');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('credential_epoch'));
    }
};
