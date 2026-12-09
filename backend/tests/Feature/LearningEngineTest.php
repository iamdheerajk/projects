<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LearningEngineTest extends TestCase
{
    use RefreshDatabase;

    public function test_video_requires_elapsed_coverage_and_stale_checkpoints_never_move_the_resume_position(): void
    {
        $this->role('student');
        $lesson = $this->lesson(true);
        $path = '/api/v1/student/lessons/'.$lesson;
        $key = Str::uuid()->toString();
        $first = $this->postJson($path.'/start', ['client_key' => $key])->assertOk()->json('data.session_id');
        $update = fn ($session, $sequence, $position, $intervals = []) => $this->postJson($path.'/progress', [
            'session_id' => $session, 'sequence' => $sequence, 'position_seconds' => $position, 'intervals' => $intervals,
            'complete' => true, 'active_seconds' => 23,
        ]);
        $update($first, 1, 90, [[0, 90000]])->assertUnprocessable();
        $update($first, 2, 98)->assertOk()->assertJsonPath('data.progress.completed', 0);
        $update($first, 1, 2)->assertOk()->assertJsonPath('data.accepted', false);
        $this->getJson($path)->assertOk()->assertJsonPath('data.position_seconds', 98);
        $this->travel(30)->seconds();
        $update($first, 3, 60, [[0, 30000], [20000, 60000]])->assertOk()->assertJsonPath('data.completion.video_percent', 60);
        $second = $this->postJson($path.'/start', ['client_key' => Str::uuid()->toString()])->assertOk()->json('data.session_id');
        $this->postJson($path.'/start', ['client_key' => $key])->assertOk()->assertJsonPath('data.closed', true);
        $update($first, 4, 20)->assertOk()->assertJsonPath('data.closed', true);
        $this->travel(20)->seconds();
        $update($second, 1, 80, [[50000, 80000]])->assertOk()->assertJsonPath('data.completion.video_percent', 80)
            ->assertJsonPath('data.progress.completed', 0);
        $this->travel(12)->seconds();
        $update($second, 2, 90, [[80000, 90000]])->assertOk()->assertJsonPath('data.progress.completed', 1);
        $this->getJson($path)->assertOk()->assertJsonPath('data.position_seconds', 90);
        $this->assertDatabaseHas('enrollments', ['status' => 'completed']);
        $this->assertDatabaseCount('learning_activity', 3);
    }

    public function test_reading_quiz_and_practical_requirements_work_together_and_notes_are_private(): void
    {
        $student = $this->role('student');
        $lesson = $this->lesson();
        $path = '/api/v1/student/lessons/'.$lesson;
        $quiz = DB::table('quizzes')->insertGetId(['lesson_id' => $lesson, 'title' => 'Knowledge check']);
        $question = DB::table('questions')->insertGetId(['quiz_id' => $quiz, 'position' => 1, 'prompt' => 'Which one?']);
        $right = DB::table('question_options')->insertGetId(['question_id' => $question, 'position' => 1, 'is_correct' => true, 'body' => 'A']);
        $wrong = DB::table('question_options')->insertGetId(['question_id' => $question, 'position' => 2, 'is_correct' => false, 'body' => 'B']);
        $task = DB::table('assignments')->insertGetId(['lesson_id' => $lesson, 'title' => 'Build it', 'kind' => 'practical', 'instructions' => 'Do the work.']);
        $session = $this->postJson($path.'/start')->assertOk()->json('data.session_id');
        $this->postJson($path.'/progress', ['session_id' => $session, 'position_seconds' => 0, 'complete' => true])
            ->assertOk()->assertJsonPath('data.completion.content_done', true)->assertJsonPath('data.progress.completed', 0);

        $route = $path.'/quizzes/'.$quiz;
        $this->getJson($route)->assertOk()->assertJsonMissingPath('data.questions.0.options.0.is_correct');
        $data = fn ($answers) => ['operation_key' => Str::uuid()->toString(), 'answers' => $answers];
        $this->postJson($route, $data([$right, $wrong]))->assertUnprocessable();
        $this->postJson($route, $data([$wrong]))->assertOk()->assertJsonPath('data.passed', false);
        $correct = $data([$right]);
        $this->postJson($route, $correct)->assertOk()->assertJsonPath('data.passed', true)->assertJsonPath('data.progress.completed', 0);
        $this->postJson($route, $correct)->assertOk()->assertJsonPath('data.score', 100);
        $this->assertDatabaseCount('quiz_attempts', 2);
        $this->postJson('/api/v1/student/assignments/'.$task.'/submit', ['response' => 'Synthetic task response'])
            ->assertOk()->assertJsonPath('data.progress.completed', 1);

        $this->postJson($path.'/notes', ['revision' => 0, 'body' => 'First note'])->assertOk()->assertJsonPath('data.revision', 1);
        $this->postJson($path.'/notes', ['revision' => 0, 'body' => 'Old tab'])->assertConflict();
        $other = $this->role('student');
        $this->getJson($path.'/notes')->assertForbidden();
        $this->postJson('/api/v1/student/catalogue/study-course/enroll')->assertOk();
        $this->getJson($path.'/notes')->assertOk()->assertJsonPath('data.body', '');
        $this->actingAs($student, 'web')->getJson($path.'/notes')->assertJsonPath('data.body', 'First note');
        $this->assertNotSame($student->id, $other->id);
    }

    public function test_focus_timer_handles_pause_expiry_and_stale_commands(): void
    {
        $this->role('student');
        $path = '/api/v1/student/focus';
        $payload = ['action' => 'start', 'minutes' => 2, 'goal' => 'Solve one exercise', 'client_key' => Str::uuid()->toString()];
        $id = $this->postJson($path, $payload)->assertOk()->assertJsonPath('data.session.remaining_seconds', 120)->json('data.session.id');
        $this->travel(30)->seconds();
        $this->postJson($path, ['action' => 'pause', 'id' => $id, 'revision' => 1])
            ->assertOk()->assertJsonPath('data.session.remaining_seconds', 90);
        $this->travel(4)->minutes();
        $this->getJson($path)->assertOk()->assertJsonPath('data.session.remaining_seconds', 90);
        $this->postJson($path, ['action' => 'stop', 'id' => $id, 'revision' => 1])->assertConflict();
        $this->postJson($path, ['action' => 'resume', 'id' => $id, 'revision' => 2])->assertOk()->assertJsonPath('data.session.paused', false);
        $this->travel(95)->seconds();
        $this->getJson($path)->assertOk()->assertJsonPath('data.session', null)->assertJsonPath('data.summary.focus_seconds', 120);
        $this->postJson($path, $payload)->assertOk()->assertJsonPath('data.session', null);
        $this->assertDatabaseCount('focus_sessions', 1);
    }

    public function test_lesson_support_is_scoped_to_the_student_and_answering_mentor(): void
    {
        $student = $this->role('student');
        $lesson = $this->lesson();
        $path = '/api/v1/student/lessons/'.$lesson.'/support';
        $data = ['body' => 'I need help with this lesson.', 'operation_key' => Str::uuid()->toString()];
        $ticket = $this->postJson($path, $data)->assertOk()->json('data.0.id');
        $this->postJson($path, $data)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/mentor/tickets')->assertForbidden();
        $mentor = $this->role('mentor');
        $this->getJson('/api/v1/mentor/tickets')->assertOk()->assertJsonPath('data.data.0.id', $ticket);
        $this->postJson('/api/v1/mentor/tickets/'.$ticket.'/reply', ['reply' => 'Review the worked example.'])->assertOk();
        $this->role('mentor');
        $this->postJson('/api/v1/mentor/tickets/'.$ticket.'/reply', ['reply' => 'Replace reply.'])->assertNotFound();
        $this->actingAs($student, 'web')->getJson($path)->assertOk()->assertJsonPath('data.0.reply', 'Review the worked example.');
        $this->assertDatabaseHas('support_tickets', ['assignee_id' => $mentor->id, 'status' => 'answered']);
    }

    private function lesson(bool $video = false): int
    {
        $course = DB::table('courses')->insertGetId([
            'slug' => 'study-course', 'title' => 'Study Course', 'summary' => 'Learning fixture', 'status' => 'published',
            'published_at' => now()->subDay(), 'price' => '0.00', 'currency' => 'USD',
        ]);
        $module = DB::table('modules')->insertGetId(['course_id' => $course, 'position' => 1, 'title' => 'Study Module']);
        $asset = $video ? DB::table('video_assets')->insertGetId(['storage_key' => 'course-videos/video.mp4', 'status' => 'ready', 'duration_seconds' => 100]) : null;
        $lesson = DB::table('lessons')->insertGetId(['module_id' => $module, 'position' => 1, 'title' => 'Study Lesson', 'body' => 'Lesson text', 'video_asset_id' => $asset]);
        $this->postJson('/api/v1/student/catalogue/study-course/enroll')->assertOk();

        return $lesson;
    }

    private function role(string $role): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }
}
