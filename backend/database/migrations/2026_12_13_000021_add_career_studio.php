<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['career_content', 'opportunities', 'career_roadmaps'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('studio')->default(false);
                $table->string('audience', 24)->default('all');
                $table->dateTime('publish_at')->nullable();
                $table->index(['status', 'publish_at'], $table->getTable().'_release');
            });
        }
        Schema::table('career_content', function (Blueprint $table): void {
            $table->string('category', 32)->default('industry');
            $table->string('collection', 100)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
        });
        Schema::table('opportunities', function (Blueprint $table): void {
            $table->string('kind', 24)->default('internship');
            $table->string('source_name', 160)->nullable();
            $table->string('source_url', 500)->nullable();
            $table->text('eligibility')->nullable();
            $table->string('location', 180)->nullable();
            $table->string('compensation', 180)->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
        });
        Schema::table('career_roadmap_steps', function (Blueprint $table): void {
            $table->text('instructions')->nullable();
            $table->string('kind', 24)->default('milestone');
            $table->unsignedBigInteger('resource_id')->nullable();
        });
        Schema::create('career_step_progress', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('career_roadmap_step_id')->constrained()->cascadeOnDelete();
            $table->dateTime('completed_at');
            $table->primary(['user_id', 'career_roadmap_step_id']);
        });
        $roadmap = DB::table('career_roadmaps')->insertGetId([
            'slug' => 'build-your-first-technical-portfolio', 'title' => 'Build your first technical portfolio',
            'description' => 'Plan one learning cycle and finish with work you can explain in a portfolio or interview.',
            'status' => 'published', 'audience' => 'all', 'studio' => true, 'publish_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([
            ['course', 'Choose a foundation course', 'Pick a course for one skill you can use in a small project. Write down the outcome you want to demonstrate.'],
            ['skill', 'Identify your evidence', 'Find the skill in My Skills. Write down what you can already demonstrate and what still needs practice.'],
            ['assessment', 'Complete a practical assessment', 'Use an assignment from your course to test the skill. Save your feedback and revise one part of your work.'],
            ['project', 'Apply the skill to a project', 'Choose a suitable Academy project or make a small personal project. Agree what counts as finished before you start.'],
            ['milestone', 'Prepare a portfolio walkthrough', 'Write a short summary of the problem, your contribution, and a decision you made. Share only material you have permission to publish.'],
        ] as $index => [$kind, $title, $instructions]) {
            DB::table('career_roadmap_steps')->insert(['career_roadmap_id' => $roadmap, 'kind' => $kind, 'title' => $title,
                'instructions' => $instructions, 'position' => $index + 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (['career_guide' => 'A new career guide is available', 'career_opportunity' => 'A new career opportunity is available', 'career_roadmap' => 'A new career roadmap is available'] as $key => $subject) {
            DB::table('automation_scenarios')->insertOrIgnore(['key' => $key, 'subject' => $subject, 'body' => 'Open Career Studio to see the latest resources and opportunities.',
                'segment' => 'students', 'enabled' => false, 'channels' => '["in_app"]', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('automation_scenarios')->whereIn('key', ['career_guide', 'career_opportunity', 'career_roadmap'])->delete();
        Schema::dropIfExists('career_step_progress');
        $roadmap = DB::table('career_roadmaps')->where('slug', 'build-your-first-technical-portfolio');
        DB::table('career_roadmap_steps')->whereIn('career_roadmap_id', (clone $roadmap)->select('id'))->delete();
        $roadmap->delete();

        Schema::table('career_roadmap_steps', fn (Blueprint $table) => $table->dropColumn(['instructions', 'kind', 'resource_id']));
        Schema::table('career_content', fn (Blueprint $table) => $table->dropColumn(['category', 'collection', 'position']));
        Schema::table('opportunities', fn (Blueprint $table) => $table->dropColumn(['kind', 'source_name', 'source_url', 'eligibility', 'location', 'compensation', 'verified_at', 'verified_by']));
        foreach (['career_content', 'opportunities', 'career_roadmaps'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropIndex($table->getTable().'_release');
                $table->dropColumn(['studio', 'audience', 'publish_at']);
            });
        }
    }
};
