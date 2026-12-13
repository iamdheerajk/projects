<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificates', function (Blueprint $t) {
            $t->unsignedBigInteger('course_id')->nullable()->change();
            $t->foreignId('project_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('recipient_name')->nullable();
            $t->string('subject_title')->nullable();
        });
        DB::table('certificates')->update([
            'recipient_name' => DB::raw('(select name from users where users.id = certificates.user_id)'),
            'subject_title' => DB::raw('(select title from courses where courses.id = certificates.course_id)'),
        ]);
        Schema::create('professional_profiles', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $t->uuid('public_id')->unique();
            $t->boolean('published')->default(false);
            $t->text('introduction')->nullable();
            $t->text('education')->nullable();
            $t->string('github')->nullable();
            $t->string('linkedin')->nullable();
            $t->json('selection');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('certificates')->whereNull('course_id')->exists()) {
            throw new RuntimeException('Archive project certificates before reverting the identity schema.');
        }
        Schema::dropIfExists('professional_profiles');
        Schema::table('certificates', fn (Blueprint $t) => $t->dropConstrainedForeignId('project_id'));
        Schema::table('certificates', function (Blueprint $t) {
            $t->dropColumn(['recipient_name', 'subject_title']);
            $t->unsignedBigInteger('course_id')->nullable(false)->change();
        });
    }
};
