<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AccessControl;
use App\Services\Video\Objects;
use Aws\Result;
use Aws\S3\S3Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class VideoWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_direct_upload_validates_storage_metadata_and_queues_idempotently(): void
    {
        $path = '/api/v1/admin/video-uploads';
        $file = ['name' => 'demo.mp4', 'bytes' => 8000];
        $this->postJson($path, $file)->assertUnauthorized();
        $this->asRole('student');
        $this->postJson($path, $file)->assertForbidden();
        $this->asRole('admin');
        $this->postJson($path, $file)->assertStatus(503);
        config()->set(['video.endpoint' => 'https://storage.example.test', 'video.bucket' => 'private-demo',
            'video.key' => 'synthetic-id', 'video.secret' => 'synthetic-fixture', 'video.upload_bytes' => 9000]);
        $this->postJson($path, ['name' => 'demo.txt', 'bytes' => 8000])->assertUnprocessable();
        $this->postJson($path, ['name' => 'demo.mov', 'bytes' => 10000])->assertUnprocessable();
        $result = $this->postJson($path, $file)->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.content_type', 'video/mp4');
        $id = $result->json('data.id');
        parse_str(parse_url($result->json('data.upload_url'), PHP_URL_QUERY), $params);
        $this->assertStringContainsString('content-length', $params['X-Amz-SignedHeaders']);
        $this->assertStringContainsString('content-type', $params['X-Amz-SignedHeaders']);
        $this->assertDatabaseHas('video_assets', ['id' => $id, 'status' => 'awaiting_upload', 'delivery' => 'hls']);

        $client = $this->createMock(S3Client::class);
        $client->expects($this->exactly(2))->method('__call')->with('headObject')->willReturnOnConsecutiveCalls(
            new Result(['ContentLength' => 1, 'ContentType' => 'video/mp4', 'ETag' => '"etag"']),
            new Result(['ContentLength' => '8000', 'ContentType' => 'video/mp4', 'ETag' => '"etag"']),
        );
        $this->mock(Objects::class)->shouldReceive('enabled')->andReturn(true)->getMock()
            ->shouldReceive('client')->andReturn($client)->getMock()
            ->shouldReceive('location')->andReturn(['Bucket' => 'private-demo', 'Key' => 'sources/example']);
        $this->postJson($path.'/'.$id.'/complete')->assertUnprocessable();
        $this->postJson($path.'/'.$id.'/complete')->assertOk()->assertJsonPath('data.status', 'uploaded');
        $this->postJson($path.'/'.$id.'/complete')->assertOk()->assertJsonPath('data.status', 'uploaded');
        $this->postJson($path.'/'.$id.'/change', ['action' => 'cancel', 'confirm' => true])->assertConflict();
        $this->assertDatabaseHas('video_assets', ['id' => $id, 'status' => 'uploaded', 'source_etag' => '"etag"']);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'admin.video.uploaded')->count());
    }

    public function test_student_playback_grant_is_scoped_and_metrics_are_idempotent(): void
    {
        config()->set(['video.edge' => 'https://video.example.test', 'video.signing_key' => str_repeat('x', 36)]);
        $student = $this->asRole('student');
        $course = DB::table('courses')->insertGetId([
            'title' => 'Video', 'slug' => 'video-course', 'summary' => 'Test fixture.', 'status' => 'published',
            'published_at' => now()->subDay(), 'price' => '0.00', 'currency' => 'USD',
        ]);
        $module = DB::table('modules')->insertGetId(['course_id' => $course, 'title' => 'Video module', 'position' => 1]);
        $asset = DB::table('video_assets')->insertGetId(['storage_key' => 'sources/'.Str::uuid(), 'status' => 'processing', 'delivery' => 'hls']);
        $prefix = 'streams/'.$asset.'/'.Str::uuid();
        $lesson = DB::table('lessons')->insertGetId(['title' => 'Movie', 'module_id' => $module, 'position' => 1, 'video_asset_id' => $asset]);
        $path = '/api/v1/student/lessons/'.$lesson;
        $this->getJson($path.'/playback')->assertForbidden();
        $this->postJson('/api/v1/student/catalogue/video-course/enroll')->assertOk();
        $this->getJson($path.'/playback')->assertConflict();
        DB::table('video_assets')->where('id', $asset)->update([
            'output_prefix' => $prefix, 'status' => 'ready', 'media_metadata' => json_encode(['captions' => 'eng']),
        ]);
        $source = $this->getJson($path.'/playback')->assertOk()->assertJsonPath('data.kind', 'hls')->json('data');
        [$token, $sig] = explode('.', explode('/', parse_url($source['url'], PHP_URL_PATH))[2]);
        $this->assertSame($prefix, json_decode(base64_decode(strtr($token, '-_', '+/')), true)['p']);
        $this->assertSame(hash_hmac('sha256', $token, str_repeat('x', 36), true), base64_decode(strtr($sig, '-_', '+/')));
        $this->assertStringEndsWith('/captions.vtt', $source['captions']);
        $this->getJson($path.'/video')->assertNotFound();
        $sample = ['id' => (string) Str::uuid(), 'startup_ms' => 135, 'played_ms' => 3400, 'buffering_ms' => 83, 'failed' => false];
        $this->postJson($path.'/playback-samples', $sample)->assertOk();
        $this->postJson($path.'/playback-samples', $sample)->assertOk();
        $this->assertDatabaseCount('video_playback_samples', 1);
        DB::table('course_entitlements')->where('user_id', $student->id)->update(['expires_at' => now()->subSecond()]);
        $this->getJson($path.'/playback')->assertForbidden();
        $this->postJson($path.'/playback-samples', $sample)->assertForbidden();
    }

    private function asRole(string $role): User
    {
        $user = User::factory()->create();
        app(AccessControl::class)->grant($user, $role);
        $this->actingAs($user, 'web');

        return $user;
    }
}
