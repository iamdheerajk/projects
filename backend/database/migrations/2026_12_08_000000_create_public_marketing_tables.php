<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('public_courses', function (Blueprint $table): void {
            $table->string('slug', 100)->primary();
            $table->json('content');
            $table->boolean('published')->default(false);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('public_enquiries', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 24);
            $table->string('name', 100)->nullable();
            $table->string('email');
            $table->string('topic', 40)->nullable();
            $table->string('course_slug', 100)->nullable();
            $table->text('message')->nullable();
            $table->json('attribution');
            $table->timestamps();
        });

        Schema::create('newsletter_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->unique();
            $table->json('attribution');
            $table->timestamp('subscribed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscriptions');
        Schema::dropIfExists('public_enquiries');
        Schema::dropIfExists('public_courses');
    }
};
