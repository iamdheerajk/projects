<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AssessmentEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_mixed_quiz_builder_timing_access_and_manual_review(): void
    {
        $teacher = $this->role('instructor');
        [$course, $lesson] = $this->course($teacher->id);
        $editor = '/api/v1/editor/courses/'.$course;
        $this->postJson($editor, [
            'action' => 'quiz', 'lesson_id' => $lesson, 'title' => 'Mixed quiz',
            'time_minutes' => 1, 'attempt_limit' => 2, 'pass_score' => 90,
            'questions' => [
                ['kind' => 'multiple_choice', 'prompt' => 'Choose one', 'options' => ['A', 'B'], 'correct' => 0, 'explanation' => 'A is the reference option.'],
                ['kind' => 'multiple_select', 'prompt' => 'Choose two', 'options' => ['A', 'B', 'C'], 'correct' => [0, 2]],
                ['kind' => 'true_false', 'prompt' => 'True or false', 'correct' => [1]],
                ['kind' => 'fill_blank', 'prompt' => 'Fill this in', 'accepted_answers' => ['Public Key']],
                ['kind' => 'short_answer', 'prompt' => 'Explain a concept.'],
            ],
        ])->assertOk()->assertJsonPath('data.modules.0.lessons.0.quizzes.0.questions.3.accepted_answers.0', 'Public Key');
        $quiz = DB::table('quizzes')->where('lesson_id', $lesson)->first();
        $this->publish($course);
        $student = $this->role('student');
        $this->enroll();
        $path = "/api/v1/student/lessons/$lesson/quizzes/$quiz->id";
        $questions = $this->getJson($path)->assertOk()->assertJsonPath('data.pass_score', 90)
            ->assertJsonMissingPath('data.questions.0.options.0.is_correct')
            ->assertJsonMissingPath('data.questions.0.explanation')
            ->assertJsonMissingPath('data.questions.3.accepted_answers')->json('data.questions');
        $key = Str::uuid()->toString();
        $first = $this->postJson($path.'/attempts', ['operation_key' => $key])->assertOk()->assertJsonPath('data.status', 'in_progress')->json('data.id');
        $this->postJson($path.'/attempts', ['operation_key' => $key])->assertOk()->assertJsonPath('data.id', $first);
        $answers = [
            ['question_id' => $questions[0]['id'], 'options' => [$questions[0]['options'][0]['id']]],
            ['question_id' => $questions[1]['id'], 'options' => [$questions[1]['options'][2]['id'], $questions[1]['options'][0]['id']]],
            ['question_id' => $questions[2]['id'], 'options' => [$questions[2]['options'][1]['id']]],
            ['question_id' => $questions[3]['id'], 'text' => '  public    KEY  '],
            ['question_id' => $questions[4]['id'], 'text' => 'A learner explanation.'],
        ];
        $firstPath = $path.'/attempts/'.$first;
        $this->postJson($firstPath, ['action' => 'save', 'revision' => 0, 'answers' => [$answers[0]]])->assertOk()->assertJsonPath('data.revision', 1);
        $this->postJson($firstPath, ['action' => 'save', 'revision' => 0, 'answers' => []])->assertConflict();
        $this->travel(62)->seconds();
        $this->postJson($firstPath, ['action' => 'submit', 'revision' => 1, 'answers' => $answers])->assertOk()
            ->assertJsonPath('data.score', 20)->assertJsonPath('data.feedback.0.explanation', 'A is the reference option.');
        $second = $this->postJson($path.'/attempts', ['operation_key' => Str::uuid()->toString()])->assertOk()->json('data.id');
        $secondPath = $path.'/attempts/'.$second;
        $bad = $answers;
        $bad[0]['options'] = [$questions[1]['options'][0]['id']];
        $this->postJson($secondPath, ['action' => 'submit', 'revision' => 0, 'answers' => $bad])->assertUnprocessable();
        $this->postJson($secondPath, ['action' => 'submit', 'revision' => 0, 'answers' => $answers])->assertOk()
            ->assertJsonPath('data.status', 'under_review')->assertJsonPath('data.score', null);
        $this->postJson($path.'/attempts', ['operation_key' => Str::uuid()->toString()])->assertConflict();

        $review = '/api/v1/reviews/quizzes/'.$second;
        $this->getJson($review)->assertForbidden();
        $this->role('instructor');
        $this->getJson('/api/v1/reviews?kind=quizzes')->assertOk()->assertJsonPath('data.total', 0);
        $this->getJson($review)->assertForbidden();
        $this->actingAs($teacher, 'web');
        $pending = $this->getJson($review)->assertOk()->assertJsonPath('data.answers.0.response', 'A learner explanation.')->json('data');
        $this->postJson($review, ['revision' => $pending['revision'], 'answers' => [
            ['id' => $pending['answers'][0]['id'], 'correct' => true, 'feedback' => 'Meets the requirement.'],
        ]])->assertOk()->assertJsonPath('data.score', 100);
        $this->actingAs($student, 'web')->getJson($secondPath)->assertOk()->assertJsonPath('data.passed', true)
            ->assertJsonPath('data.feedback.4.feedback', 'Meets the requirement.');
    }

    public function test_draft_evidence_revision_rubric_and_verified_skill_permissions(): void
    {
        Storage::fake('local');
        $teacher = $this->role('instructor');
        [$course, $lesson] = $this->course($teacher->id);
        $skill = DB::table('skills')->insertGetId(['name' => 'Web accessibility', 'slug' => 'web-accessibility']);
        $otherSkill = DB::table('skills')->insertGetId(['name' => 'Testing', 'slug' => 'testing']);
        $project = DB::table('projects')->insertGetId([
            'owner_id' => $teacher->id, 'title' => 'Fixture project', 'slug' => 'fixture-project', 'description' => 'Synthetic project', 'status' => 'open',
        ]);
        $tags = '/api/v1/admin/project-skill-tags/'.$project;
        $this->postJson($tags, ['skill_ids' => [$otherSkill]])->assertForbidden();
        $this->role('admin');
        $this->postJson($tags, ['skill_ids' => [$otherSkill]])->assertOk();
        $this->actingAs($teacher, 'web');
        $this->postJson('/api/v1/editor/courses/'.$course, [
            'action' => 'assignment', 'lesson_id' => $lesson, 'title' => 'Build a component', 'kind' => 'practical',
            'instructions' => 'Show your reasoning.', 'approval_required' => true, 'code_language' => 'html',
            'starter_code' => '<main></main>', 'skill_ids' => [$skill], 'project_id' => $project,
            'rubric' => [['name' => 'Clarity', 'max_score' => 10], ['name' => 'Semantics', 'max_score' => 20]],
        ])->assertOk()->assertJsonPath('data.modules.0.lessons.0.assignments.0.rubric.rubric_criteria.0.name', 'Clarity');
        $assignment = DB::table('assignments')->where('lesson_id', $lesson)->first();
        $this->publish($course);
        $student = $this->role('student');
        $this->enroll();
        $path = '/api/v1/student/assignments/'.$assignment->id;
        $lessonPath = '/api/v1/student/lessons/'.$lesson;
        $study = $this->postJson($lessonPath.'/start')->assertOk()->json('data.session_id');
        $this->postJson($lessonPath.'/progress', ['session_id' => $study, 'position_seconds' => 0, 'complete' => true])
            ->assertOk()->assertJsonPath('data.progress.completed', 0);
        $this->postJson('/api/v1/student/skills/self-declare', ['skill_id' => $skill])->assertOk();
        $this->postJson($path.'/submit', ['response' => 'Old shortcut'])->assertConflict();
        $entry = $this->postJson($path, ['action' => 'open'])->assertOk()->json('data.submission');
        $this->postJson($path, ['action' => 'submit', 'id' => $entry['id'], 'revision' => 1])->assertUnprocessable();

        $this->post($path.'/files', ['id' => $entry['id'], 'operation_key' => Str::uuid()->toString(),
            'file' => UploadedFile::fake()->createWithContent('index.html', '<script>0</script>')], ['Accept' => 'application/json'])->assertUnprocessable();
        $upload = ['id' => $entry['id'], 'operation_key' => Str::uuid()->toString(),
            'file' => UploadedFile::fake()->createWithContent('evidence.txt', 'A synthetic document.')];
        $file = $this->post($path.'/files', $upload, ['Accept' => 'application/json'])->assertOk()->json('data.submission.files.0');
        $this->post($path.'/files', $upload, ['Accept' => 'application/json'])->assertOk()->assertJsonCount(1, 'data.submission.files');
        $download = "$path/submissions/{$entry['id']}/files/{$file['id']}";
        $this->get($download)->assertDownload('evidence.txt')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->postJson($path, ['action' => 'save', 'id' => $entry['id'], 'revision' => 1, 'code' => '<main>Student code</main>',
            'repository_url' => 'https://github.com/example/demo', 'project_url' => 'https://demo.example.test'])->assertOk()->assertJsonPath('data.submission.revision', 2);
        $this->postJson($path, ['action' => 'save', 'id' => $entry['id'], 'revision' => 1, 'response' => 'Old draft'])->assertConflict();
        $this->postJson($path, ['action' => 'submit', 'id' => $entry['id'], 'revision' => 2])->assertOk()->assertJsonPath('data.submission.status', 'submitted');
        $this->role('student');
        $this->enroll();
        $this->getJson($download)->assertNotFound();
        $this->actingAs($teacher, 'web');
        $reviewPath = '/api/v1/reviews/assignments/'.$entry['id'];
        $this->get('/api/v1/reviews/assignments/'.$entry['id'].'/files/'.$file['id'])->assertDownload('evidence.txt');
        $this->postJson($reviewPath, ['action' => 'review', 'revision' => 3])->assertOk()->assertJsonPath('data.status', 'under_review');
        $this->postJson($reviewPath, ['action' => 'revise', 'revision' => 4, 'feedback' => 'Improve the semantics.'])->assertOk()
            ->assertJsonPath('data.status', 'revision_requested');

        $this->actingAs($student, 'web');
        $this->getJson($path)->assertJsonPath('data.submission.feedback', 'Improve the semantics.');
        $new = $this->postJson($path, ['action' => 'open'])->assertOk()->assertJsonPath('data.submission.attempt_number', 2)
            ->assertJsonCount(0, 'data.submission.files')->json('data.submission');
        $this->postJson($path, ['action' => 'submit', 'id' => $new['id'], 'revision' => 1])->assertOk();
        $this->actingAs($teacher, 'web');
        $reviewPath = '/api/v1/reviews/assignments/'.$new['id'];
        $rubric = $this->getJson($reviewPath)->assertOk()->json('data.rubric');
        $decision = ['action' => 'grade', 'revision' => 2, 'feedback' => 'Good work.', 'verify_skills' => [$skill],
            'scores' => [['criterion_id' => $rubric[0]['id'], 'points' => 9, 'comment' => 'Clear markup.'], ['criterion_id' => $rubric[1]['id'], 'points' => 18]]];
        $over = $decision;
        $over['scores'][0]['points'] = 11;
        $this->postJson($reviewPath, $over)->assertUnprocessable();
        $this->postJson($reviewPath, $decision)->assertOk()->assertJsonPath('data.status', 'graded');
        $this->assertDatabaseHas('submission_reviews', ['submission_id' => $new['id'], 'score' => 90]);
        $this->assertDatabaseHas('enrollments', ['user_id' => $student->id, 'course_id' => $course, 'status' => 'completed']);
        $this->assertDatabaseHas('skill_evidence', ['skill_id' => $skill, 'level' => 'verified', 'verified_by' => $teacher->id]);
        $passport = $this->actingAs($student, 'web')->getJson('/api/v1/student/passport')->assertOk()->assertJsonPath('data.verified_skills', 1);
        $verified = collect($passport->json('data.skills'))->firstWhere('key', 'skill:'.$skill);
        $this->assertSame('Verified', $verified['detail']);
        $review = collect($verified['evidence'])->firstWhere('level', 'verified');
        $this->assertSame(90.0, (float) $review['score']);
        $this->assertSame($decision['feedback'], $review['feedback']);
        $this->assertDatabaseHas('skill_evidence', ['skill_id' => $otherSkill, 'level' => 'assessed', 'verified_by' => null]);
        $this->assertDatabaseHas('skill_evidence', ['skill_id' => $skill, 'level' => 'self_declared', 'submission_id' => null]);
    }

    private function role(string $role): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function course(int $instructor): array
    {
        $course = DB::table('courses')->insertGetId([
            'slug' => 'assessment-fixture', 'title' => 'Assessment fixture', 'summary' => 'Synthetic class',
            'status' => 'draft', 'price' => 0, 'currency' => 'USD',
        ]);
        DB::table('course_instructors')->insert(['course_id' => $course, 'instructor_id' => $instructor]);
        $module = DB::table('modules')->insertGetId(['course_id' => $course, 'position' => 1, 'title' => 'Module']);
        $lesson = DB::table('lessons')->insertGetId(['module_id' => $module, 'position' => 1, 'title' => 'Lesson', 'body' => 'Fixture']);

        return [$course, $lesson];
    }

    private function publish(int $course): void
    {
        DB::table('courses')->where('id', $course)->update(['status' => 'published', 'published_at' => now()->subMinute()]);
    }

    private function enroll(): void
    {
        $this->postJson('/api/v1/student/catalogue/assessment-fixture/enroll')->assertOk();
    }
}
