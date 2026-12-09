<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skill_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->restrictOnDelete();
            $table->string('title');
            $table->string('storage_key')->nullable();
            $table->string('url')->nullable();
            $table->index(['user_id', 'skill_id'], 'i_skill_evidence_ba170b9f');
            $table->timestamps();
        });

        Schema::create('certificates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('course_id')->constrained('courses')->restrictOnDelete();
            $table->string('serial')->unique();
            $table->dateTime('issued_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('portfolios', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('visibility');
            $table->timestamps();
        });

        Schema::create('portfolio_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('portfolio_id')->constrained('portfolios')->restrictOnDelete();
            $table->foreignId('skill_evidence_id')->nullable()->constrained('skill_evidence')->restrictOnDelete();
            $table->string('title');
            $table->text('description');
            $table->unsignedInteger('position');
            $table->unique(['portfolio_id', 'position'], 'u_portfolio_items_134f8e1b');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portfolio_items');
        Schema::dropIfExists('portfolios');
        Schema::dropIfExists('certificates');
        Schema::dropIfExists('skill_evidence');
    }
};
