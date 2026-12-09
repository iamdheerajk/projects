<?php

namespace Tests\Feature;

use App\Models\PublicCourse;
use App\Models\User;
use Database\Seeders\PublicCourseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PublicMarketingTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogue_contains_only_published_courses(): void
    {
        $this->seed(PublicCourseSeeder::class);
        PublicCourse::whereKey('javascript-essentials')->update(['published' => false]);

        $this->getJson('/api/v1/courses')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.slug', 'web-development-foundations');
        $this->getJson('/api/v1/courses/web-development-foundations')->assertOk()
            ->assertJsonPath('data.slug', 'web-development-foundations');
        $this->getJson('/api/v1/courses/javascript-essentials')->assertNotFound();
    }

    public function test_enquiry_and_course_interest_store_expected_attribution(): void
    {
        $this->seed(PublicCourseSeeder::class);

        $this->postJson('/api/v1/enquiries', [
            'name' => 'Example Learner',
            'email' => 'Learner@example.test',
            'topic' => 'Courses',
            'message' => 'Can I start without coding experience?',
            'attribution' => ['landing_path' => '/', 'utm_source' => 'launch', 'ref' => 'campus-a'],
        ])->assertAccepted()->assertExactJson(['data' => ['received' => true]]);

        $enquiry = DB::table('public_enquiries')->where('kind', 'contact')->first();
        $this->assertSame('learner@example.test', $enquiry->email);
        $this->assertSame('campus-a', json_decode($enquiry->attribution, true)['ref']);

        $this->postJson('/api/v1/course-interest', [
            'email' => 'learner@example.test',
            'course_slug' => 'web-development-foundations',
        ])->assertAccepted();
        $this->assertDatabaseHas('public_enquiries', ['kind' => 'course', 'course_slug' => 'web-development-foundations']);
        $this->postJson('/api/v1/course-interest', [
            'email' => 'learner@example.test',
            'course_slug' => 'unknown',
        ])->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['course_slug']]]);
    }

    public function test_newsletter_requires_consent_and_deduplicates_an_address(): void
    {
        $email = ['email' => 'subscriber@example.test'];
        $this->postJson('/api/v1/newsletter', $email)->assertUnprocessable();
        $this->postJson('/api/v1/newsletter', $email + ['consent' => 'yes', 'attribution' => ['unexpected' => 'foo']])
            ->assertUnprocessable();
        $this->postJson('/api/v1/newsletter', $email + ['consent' => 'yes'])->assertAccepted();
        $this->postJson('/api/v1/newsletter', ['email' => 'Subscriber@example.test', 'consent' => 'yes'])->assertAccepted();

        $this->assertDatabaseCount('newsletter_subscriptions', 1);
    }

    public function test_accounts_require_agreement_and_can_sign_in_and_out(): void
    {
        $credentials = [
            'name' => 'Test Learner',
            'email' => 'account@example.test',
            'password' => 'test password 42',
        ];

        $this->getJson('/api/v1/account')->assertUnauthorized();
        $this->getJson('/api/v1/account/csrf')->assertOk()->assertJsonStructure(['data' => ['token']]);
        $this->postJson('/api/v1/account/register', $credentials)->assertUnprocessable();
        $this->postJson('/api/v1/account/register', $credentials + ['terms' => 'yes'])
            ->assertCreated()->assertExactJson(['data' => ['name' => 'Test Learner']]);
        $this->assertTrue(Hash::check($credentials['password'], User::firstOrFail()->password));
        $this->getJson('/api/v1/account')->assertOk()->assertJsonPath('data.name', 'Test Learner');
        $this->postJson('/api/v1/account/logout')->assertOk();
        $this->getJson('/api/v1/account')->assertUnauthorized();
        $this->postJson('/api/v1/account/login', ['email' => $credentials['email'], 'password' => 'bad'])->assertUnauthorized();
        $this->postJson('/api/v1/account/login', $credentials)->assertOk()->assertJsonPath('data.name', 'Test Learner');
    }
}
