<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Services\AdminAudit;
use App\Services\Video\Objects;
use App\Services\Video\Playback;
use Aws\Exception\AwsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VideoController
{
    public function __construct(private Objects $objects, private AdminAudit $audit) {}

    public function initiate(Request $request): JsonResponse
    {
        abort_unless($this->objects->enabled(), 503, 'Direct video upload is unavailable.');
        $fields = $request->validate([
            'name' => ['required', 'string', 'max:180', 'regex:/\.(mp4|mov|webm)$/i'],
            'bytes' => ['required', 'integer', 'min:1', 'max:'.min(4_000_000_000, config('video.upload_bytes'))],
        ]);
        $extension = strtolower(pathinfo($fields['name'], PATHINFO_EXTENSION));
        $mime = ['mp4' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm'][$extension];
        $id = DB::transaction(function () use ($request, $fields, $mime): int {
            $id = DB::table('video_assets')->insertGetId([
                'storage_key' => 'sources/'.Str::uuid(), 'delivery' => 'hls', 'status' => 'awaiting_upload',
                'original_name' => $fields['name'], 'source_type' => $mime, 'source_bytes' => $fields['bytes'],
                'upload_expires_at' => now()->addMinutes(45), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record($request->user(), 'admin.video.upload_authorized', 'video_asset', $id);

            return $id;
        });

        return $this->authorization($this->asset($id), 201);
    }

    public function complete(Request $request, int $video): JsonResponse
    {
        abort_unless($this->objects->enabled(), 503, 'Direct video upload is unavailable.');
        $asset = $this->asset($video);
        if (in_array($asset->status, ['uploaded', 'queued', 'processing', 'ready', 'failed'], true)) {
            return $this->result(['status' => $asset->status]);
        }
        abort_unless($asset->status === 'awaiting_upload' && Carbon::parse($asset->upload_expires_at)->addHours(2)->isFuture(), 409);

        try {
            $head = $this->objects->client()->headObject($this->objects->location($asset->storage_key));
        } catch (AwsException $error) {
            abort_if($error->getStatusCode() === 404, 409, 'The upload has not arrived in storage.');
            abort(503, 'Video storage could not be checked. Try finalizing again.');
        }
        if ((int) $head['ContentLength'] !== (int) $asset->source_bytes || $head['ContentType'] !== $asset->source_type || ! $head['ETag']) {
            throw ValidationException::withMessages(['file' => ['The uploaded file size or content type does not match the authorization.']]);
        }

        $status = DB::transaction(function () use ($request, $video, $head): string {
            $asset = $this->asset($video, true);
            abort_if($asset->status === 'cancelled', 409);
            if ($asset->status !== 'awaiting_upload') {
                return $asset->status;
            }
            DB::table('video_assets')->where('id', $video)->update([
                'status' => 'uploaded', 'source_etag' => $head['ETag'], 'updated_at' => now(),
            ]);
            $this->audit->record($request->user(), 'admin.video.uploaded', 'video_asset', $video);

            return 'uploaded';
        });

        return $this->result(['status' => $status]);
    }

    public function change(Request $request, int $video): JsonResponse
    {
        $fields = $request->validate(['action' => ['required', 'in:cancel,retry']]);
        $status = DB::transaction(function () use ($request, $video, $fields): string {
            $asset = $this->asset($video, true);
            $action = $fields['action'];
            if ($action === 'cancel') {
                $request->validate(['confirm' => ['required', 'accepted']]);
                abort_unless(in_array($asset->status, ['awaiting_upload', 'cancelled'], true), 409);
                $status = 'cancelled';
            } else {
                abort_unless($asset->status === 'failed' && $asset->source_etag && $asset->attempts < 5, 409, 'The processing retry limit has been reached or the source is unavailable.');
                $status = 'queued';
            }
            if ($status !== $asset->status) {
                DB::table('video_assets')->where('id', $video)->update(['status' => $status, 'processing_error' => null, 'updated_at' => now()]);
                $this->audit->record($request->user(), 'admin.video.'.$action, 'video_asset', $video);
            }

            return $status;
        });

        return $this->result(['status' => $status]);
    }

    public function playback(int $video, Playback $playback): JsonResponse
    {
        $asset = DB::table('video_assets')->find($video);
        abort_unless($asset, 404);

        return $this->result($playback->source($asset, url('/api/v1/admin/videos/'.$video)));
    }

    private function asset(int $id, bool $lock = false): object
    {
        $query = DB::table('video_assets')->where('delivery', 'hls');
        $asset = ($lock ? $query->lockForUpdate() : $query)->find($id);
        abort_unless($asset, 404);

        return $asset;
    }

    private function authorization(object $asset, int $status = 200): JsonResponse
    {
        return $this->result([
            'id' => $asset->id, 'upload_url' => $this->objects->uploadUrl($asset),
            'content_type' => $asset->source_type, 'expires_at' => Carbon::parse($asset->upload_expires_at)->timestamp,
        ], $status);
    }

    private function result(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store');
    }
}
