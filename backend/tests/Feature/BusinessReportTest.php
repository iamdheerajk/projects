<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_reporting_requires_admin_and_excludes_test_captures(): void
    {
        $path = '/api/v1/admin/business?from='.now()->subDay()->toDateString().'&to='.now()->toDateString();
        $user = User::factory()->create();
        $this->actingAs($user, 'web')->getJson($path)->assertForbidden();
        app(AccessControl::class)->grant($user, 'admin');
        $c = DB::table('courses')->insertGetId(['slug' => 'reporting', 'title' => 'Reporting', 'summary' => 'Fixture', 'status' => 'published']);
        foreach (['live', 'test'] as $mode) {
            $o = DB::table('orders')->insertGetId(['user_id' => $user->id, 'currency' => 'INR', 'status' => 'paid', 'total' => 12, 'gateway_mode' => $mode, 'created_at' => now()]);
            DB::table('order_items')->insert(['order_id' => $o, 'course_id' => $c, 'unit_price' => 12, 'quantity' => 1]);
            DB::table('payments')->insert(['order_id' => $o, 'provider' => 'razorpay', 'external_id' => 'fixture-'.$mode, 'amount' => 12, 'status' => 'captured', 'created_at' => now()]);
        }
        $lead = DB::table('public_enquiries')->insertGetId(['kind' => 'course', 'email' => $user->email, 'attribution' => json_encode(['utm_campaign' => 'launch', 'utm_source' => 'newsletter', 'ref' => 'demo']), 'created_at' => now()->subHour()]);
        $this->postJson('/api/v1/admin/business/enquiries/'.$lead, ['crm_status' => 'qualified', 'follow_up_at' => now()->subMinute()->toDateTimeString()])->assertOk();
        $this->getJson('/api/v1/admin/business/enquiries?due=1&source=newsletter')->assertOk()->assertJsonPath('data.data.0.crm_status', 'qualified');
        $rows = collect($this->getJson($path)->assertOk()->json('data.rows'));
        $this->assertEquals(1, $rows->firstWhere('metric', 'launch / demo')['value']);
        $this->assertEquals(12, $rows->firstWhere('metric', 'Gross revenue INR')['value']);
        $this->assertEquals(1, $rows->firstWhere('metric', 'Course sales')['value']);
        $this->getJson($path.'&course='.$c)->assertOk();
    }
}
