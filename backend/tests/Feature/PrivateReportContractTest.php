<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class PrivateReportContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_private_certificate_list_is_owner_scoped_and_uncached(): void
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, 'student');
        $other = User::factory()->create();
        $course = DB::table('courses')->insertGetId(['slug' => 'private', 'title' => 'Private course', 'status' => 'draft', 'summary' => 'Fixture']);
        DB::table('certificates')->insert(['user_id' => $other->id, 'course_id' => $course, 'serial' => (string) Str::uuid(), 'issued_at' => now()]);
        $this->actingAs($user, 'web')->getJson('/api/v1/student/certificates')->assertOk()->assertExactJson(['data' => []])->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/admin/business/enquiries')->assertForbidden();
    }
}
