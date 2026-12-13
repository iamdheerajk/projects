<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discussion_posts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('course_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('parent_id')->nullable()->constrained('discussion_posts');
            $t->string('category');
            $t->text('body');
            $t->boolean('hidden')->default(false);
            $t->boolean('helpful')->default(false);
            $t->timestamps();
            $t->index(['course_id', 'parent_id', 'id']);
        });
        foreach (['discussion_marks', 'discussion_reports'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->foreignId('user_id')->constrained();
                $t->foreignId('post_id')->constrained('discussion_posts');
                $t->primary(['user_id', 'post_id']);
            });
        }
        Schema::create('community_blocks', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained();
            $t->foreignId('blocked_id')->constrained('users');
            $t->primary(['user_id', 'blocked_id']);
        });
        Schema::create('mentor_assignments', function (Blueprint $t) {
            $t->foreignId('student_id')->primary()->constrained('users');
            $t->foreignId('mentor_id')->constrained('users');
        });
        Schema::create('mentor_profiles', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained();
            $t->text('bio');
        });
    }

    public function down(): void
    {
        foreach (['mentor_profiles', 'mentor_assignments', 'community_blocks', 'discussion_reports', 'discussion_marks', 'discussion_posts'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
