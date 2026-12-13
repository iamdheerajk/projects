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

class ProjectHubTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/project-hub';

    public function test_manager_student_project_deliverable_payment_and_permission_workflow(): void
    {
        Storage::fake('local');
        $manager = $this->account('project-manager');
        $skill = DB::table('skills')->insertGetId(['slug' => 'design-systems', 'name' => 'Design systems']);
        $draft = $this->draft($skill);
        $id = $this->postJson(self::API.'/manage', $draft)->assertOk()->json('data.id');
        $path = self::API.'/'.$id;
        $this->getJson('/api/v1/account/access/projects')->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'draft');
        $this->postJson($path.'/draft', array_replace($draft, ['title' => 'Build a design system']))->assertOk();
        $this->postJson($path.'/manage/publish', ['confirm' => true])->assertOk();
        $milestone = $this->getJson($path)->assertOk()->json('data.milestones.0.id');
        $this->postJson($path.'/draft', $draft)->assertConflict();
        $team = $this->postJson($path.'/manage/team', ['name' => 'Design team'])->assertOk()->json('data.id');
        $otherTeam = $this->postJson($path.'/manage/team', ['name' => 'Review team'])->assertOk()->json('data.id');

        $student = $this->account('student');
        $this->getJson(self::API.'/marketplace?q=design&category=client&compensation=paid&skill='.$skill)->assertOk()
            ->assertJsonPath('data.projects.total', 1)->assertJsonPath('data.projects.data.0.eligible', false);
        $this->getJson(self::API.'/marketplace?compensation=unpaid')->assertOk()->assertJsonPath('data.projects.total', 0);
        $this->getJson($path)->assertOk()->assertJsonPath('data.repository_url', null);
        $applicationData = ['cover_note' => 'I can build and document the components.', 'portfolio_url' => 'https://example.test/portfolio', 'accept_terms' => true];
        DB::table('skill_evidence')->insert(['user_id' => $student->id, 'skill_id' => $skill, 'title' => 'Relevant assessment', 'level' => 'assessed']);
        $this->postJson($path.'/apply', $applicationData)->assertForbidden();
        DB::table('skill_evidence')->insert(['user_id' => $student->id, 'skill_id' => $skill, 'title' => 'Verified assessment', 'level' => 'verified', 'verified_at' => now()]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.can_apply', true);
        $application = $this->postJson($path.'/apply', $applicationData)->assertOk()->json('data.id');
        $this->postJson($path.'/apply', $applicationData)->assertOk()->assertJsonPath('data.id', $application);
        $this->getJson($path.'/workspace')->assertNotFound();

        $this->actingAs($manager, 'web');
        $this->postJson($path.'/manage/application', ['application_id' => $application, 'decision' => 'reviewing'])->assertOk();
        $this->postJson($path.'/manage/application', ['application_id' => $application, 'decision' => 'selected', 'team_id' => $team])->assertOk();
        $member = $this->getJson($path.'/workspace')->assertOk()->json('data.members.0.id');
        $taskData = ['title' => 'Build sample components', 'description' => 'Implement the component variants.', 'project_team_id' => $team,
            'assignee_id' => $member, 'project_milestone_id' => $milestone, 'repository_url' => 'https://github.com/f5/demo'];
        $task = $this->postJson($path.'/manage/task', $taskData)->assertOk()->json('data.id');
        $this->postJson($path.'/manage/task', $taskData)->assertConflict();
        $this->postJson($path.'/manage/task', ['title' => 'Team-only task', 'description' => 'Private', 'project_team_id' => $otherTeam])->assertOk();
        $this->postJson($path.'/manage/pay', ['task_id' => $task, 'reference' => 'external-438', 'confirm' => true])->assertConflict();

        $taskPath = $path.'/tasks/'.$task;
        $this->actingAs($student, 'web');
        $this->getJson($path)->assertOk()->assertJsonPath('data.repository_url', 'https://github.com/f5/demo');
        $this->getJson($path.'/workspace')->assertOk()->assertJsonCount(1, 'data.tasks')->assertJsonCount(1, 'data.teams');
        $this->postJson($taskPath.'/move', ['status' => 'in_progress'])->assertOk();
        $this->postJson($taskPath.'/comment', ['body' => 'I am documenting the variants.'])->assertOk();
        $revision = $this->postJson($taskPath.'/submit', ['body' => 'Initial work', 'operation_key' => (string) Str::uuid()])->assertOk()->json('data.id');
        $this->postJson($taskPath.'/review', ['deliverable_id' => $revision, 'decision' => 'approved', 'feedback' => 'Work'])->assertForbidden();
        $this->actingAs($manager, 'web')->postJson($taskPath.'/review', ['deliverable_id' => $revision, 'decision' => 'revision', 'feedback' => 'Cover keyboard access.'])->assertOk();
        $this->actingAs($student, 'web');
        $operation = (string) Str::uuid();
        $deliverable = $this->post($taskPath.'/submit', ['body' => 'Revised components', 'operation_key' => $operation,
            'files' => [UploadedFile::fake()->createWithContent('evidence.txt', 'Synthetic evidence for the project hub.')]], ['Accept' => 'application/json'])->assertOk()->json('data.id');
        $this->postJson($taskPath.'/submit', ['body' => 'Revised components', 'operation_key' => $operation])->assertOk()->assertJsonPath('data.id', $deliverable);
        $file = $this->getJson($path.'/workspace')->assertOk()->json('data.deliverables.0.attachments.0.id');
        $this->get($path.'/files/'.$file)->assertDownload('evidence.txt');
        $other = $this->account('student');
        $this->get($path.'/files/'.$file)->assertNotFound();
        $this->getJson($path.'/workspace')->assertNotFound();
        $this->actingAs($manager, 'web')->postJson($taskPath.'/review', [
            'deliverable_id' => $deliverable, 'decision' => 'approved', 'feedback' => 'Approved against the project criteria.',
        ])->assertOk();
        $this->assertDatabaseCount('portfolio_items', 0);
        $this->postJson($path.'/manage/portfolio', ['deliverable_id' => $deliverable, 'summary' => 'Built approved components.', 'permission_reference' => 'Client approval REF-17', 'confirm' => true])->assertOk();
        $this->assertDatabaseHas('portfolios', ['user_id' => $student->id, 'visibility' => 'private']);
        $this->actingAs($student, 'web')->getJson(self::API.'/mine')->assertOk()->assertJsonPath('data.applications.data.0.status', 'selected')
            ->assertJsonPath('data.portfolio.0.description', 'Built approved components.');
        $dispute = $this->postJson($path.'/disputes', ['reason' => 'Please clarify the external payment reference.'])->assertOk()->json('data.id');
        $this->actingAs($other, 'web')->getJson(self::API.'/mine')->assertOk()->assertJsonCount(0, 'data.portfolio');
        $this->actingAs($manager, 'web');
        $pay = ['task_id' => $task, 'reference' => 'external-438', 'confirm' => true];
        $this->postJson($path.'/manage/pay', $pay)->assertConflict();
        $this->postJson($path.'/manage/resolve-dispute', ['dispute_id' => $dispute, 'resolution' => 'Shared the reference with the participant.', 'confirm' => true])->assertOk();
        $payment = $this->postJson($path.'/manage/pay', $pay)->assertOk()->json('data.id');
        $this->postJson($path.'/manage/pay', $pay)->assertOk()->assertJsonPath('data.id', $payment);
        $this->assertDatabaseCount('project_payments', 1);
        $this->assertDatabaseHas('project_payments', ['payee_id' => $student->id, 'amount' => '125.00', 'currency' => 'USD', 'status' => 'paid']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'projects.pay', 'actor_id' => $manager->id]);
        $this->assertDatabaseHas('automation_events', ['event_type' => 'project.published']);
        $this->assertDatabaseHas('automation_events', ['event_type' => 'project.selected']);
        $this->postJson($path.'/manage/complete', ['confirm' => true])->assertConflict(); // Another team still has unfinished work.
    }

    public function test_manager_ownership_closed_terms_and_unpaid_completion_are_enforced(): void
    {
        $owner = $this->account('project-manager');
        $draft = $this->draft();
        $draft['category'] = 'practice';
        $draft['currency'] = null;
        $draft['milestones'][0]['amount_minor'] = 0;
        $id = $this->postJson(self::API.'/manage', $draft)->assertOk()->json('data.id');
        $path = self::API.'/'.$id;
        $this->account('project-manager');
        $this->postJson($path.'/manage/publish', ['confirm' => true])->assertNotFound();
        $this->getJson($path)->assertNotFound();
        $this->actingAs($owner, 'web');
        $this->postJson($path.'/manage/publish', ['confirm' => true])->assertOk();
        $milestone = $this->getJson($path)->assertOk()->json('data.milestones.0.id');
        $student = $this->account('student');
        DB::table('projects')->insert(['owner_id' => $owner->id, 'slug' => 'previous-opportunity', 'title' => 'Previous opportunity',
            'description' => 'Published before Project Hub.', 'status' => 'published']);
        $this->getJson(self::API.'/marketplace')->assertOk()->assertJsonPath('data.has_legacy_projects', true)->assertJsonPath('data.projects.total', 1);
        $this->getJson('/api/v1/student/panels/projects?legacy=1')->assertOk()->assertJsonPath('data.entries.total', 1)
            ->assertJsonPath('data.entries.data.0.title', 'Previous opportunity');
        $app = $this->postJson($path.'/apply', ['cover_note' => 'Practice project application.', 'accept_terms' => true])->assertOk()->json('data.id');
        $this->actingAs($owner, 'web');
        $team = $this->postJson($path.'/manage/team', ['name' => 'Studio'])->assertOk()->json('data.id');
        $this->postJson($path.'/manage/close-applications', ['confirm' => true])->assertOk();
        $this->postJson($path.'/manage/application', ['application_id' => $app, 'decision' => 'selected', 'team_id' => $team])->assertOk();
        $member = $this->getJson($path.'/workspace')->assertOk()->json('data.members.0.id');
        $task = $this->postJson($path.'/manage/task', ['title' => 'Exercise', 'description' => 'Build the exercise.', 'project_team_id' => $team,
            'project_milestone_id' => $milestone, 'assignee_id' => $member])->assertOk()->json('data.id');
        $this->account('student');
        $this->postJson($path.'/apply', ['cover_note' => 'New applicant for practice.', 'accept_terms' => true])->assertConflict();
        $this->actingAs($student, 'web');
        $work = $this->postJson($path.'/tasks/'.$task.'/submit', ['body' => 'Exercise work', 'operation_key' => (string) Str::uuid()])->assertOk()->json('data.id');
        $this->actingAs($owner, 'web');
        $this->postJson($path.'/tasks/'.$task.'/review', ['deliverable_id' => $work, 'decision' => 'approved', 'feedback' => 'Complete.'])->assertOk();
        $item = $this->postJson($path.'/manage/portfolio', ['deliverable_id' => $work, 'summary' => 'Approved public summary', 'permission_reference' => 'Client release', 'confirm' => true])->assertOk()->json('data.id');
        $this->account('admin');
        $issue = ['operation' => 'issue', 'subject' => 'project', 'id' => $item];
        $this->postJson('/api/v1/admin/records/certificates', $issue)->assertUnprocessable();
        $this->actingAs($owner, 'web')->postJson($path.'/manage/complete', ['confirm' => true])->assertOk();
        $this->account('admin');
        $certificate = $this->postJson('/api/v1/admin/records/certificates', $issue)->assertOk()->json('data.id');
        $this->postJson('/api/v1/admin/records/certificates', $issue)->assertOk()->assertJsonPath('data.id', $certificate);
        $this->actingAs($student, 'web');
        $public = $this->postJson('/api/v1/student/portfolio', ['published' => true, 'selection' => ['project:'.$item]])->assertOk()->json('data.profile.public_id');
        $this->getJson('/api/v1/portfolios/'.$public)->assertOk()->assertJsonPath('data.items.0.detail', 'Approved public summary')->assertDontSee('Client release')->assertDontSee('Exercise work');
        $this->actingAs($owner, 'web');
        $this->postJson($path.'/manage/pay', ['task_id' => $task, 'reference' => 'unsafe-unpaid', 'confirm' => true])->assertConflict();
        $this->assertDatabaseHas('automation_events', ['event_type' => 'project.completed', 'operation_key' => 'project.completed:'.$id]);
    }

    private function account(string $role): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }

    private function draft(?int $skill = null): array
    {
        return [
            'title' => 'Design system project', 'description' => 'A synthetic project.', 'category' => 'client',
            'requirements' => 'Build accessible components.', 'terms' => 'Review work before external payment. Keep client work private.',
            'applications_close_at' => now()->addDays(3)->toISOString(), 'due_at' => now()->addDays(21)->toISOString(),
            'currency' => 'USD', 'repository_url' => 'https://github.com/f5/demo',
            'skills' => $skill ? [['id' => $skill, 'required' => true]] : [],
            'milestones' => [['title' => 'Prototype', 'criteria' => 'Submit accessible component variants.', 'due_at' => now()->addDays(12)->toISOString(), 'amount_minor' => 12500]],
        ];
    }
}
