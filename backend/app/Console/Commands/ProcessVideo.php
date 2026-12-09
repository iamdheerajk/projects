<?php

namespace App\Console\Commands;

use App\Services\Video\Objects;
use Aws\Exception\AwsException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Throwable;

class ProcessVideo extends Command
{
    protected $signature = 'video:work {--maintenance-only : Clean expired uploads, stalled jobs and old samples only}'
        .' {--preset=fast : FFmpeg encoding preset} {--threads=2 : FFmpeg threads per encode}';

    protected $description = 'Process one private video from the queue on a dedicated worker';

    public function handle(Objects $objects): int
    {
        $scratch = config('video.scratch');
        if (! config('video.worker_enabled') || ! $objects->enabled() || ! is_string($scratch) || ! is_dir($scratch) || ! is_writable($scratch)) {
            $this->error('Enable the video worker and configure R2 and a writable private scratch directory.');

            return self::FAILURE;
        }

        $this->maintain($objects);
        if ($this->option('maintenance-only')) {
            return self::SUCCESS;
        }
        DB::table('video_assets')->where('delivery', 'hls')->where('status', 'uploaded')
            ->update(['status' => 'queued', 'updated_at' => now()]);
        $asset = $this->claim();
        if (! $asset) {
            return self::SUCCESS;
        }

        $attempt = $asset->processing_attempt;
        $prefix = "streams/{$asset->id}/{$attempt}";
        $directory = rtrim($scratch, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$attempt;
        $phase = 'download';
        $deadline = hrtime(true) + 5 * 3600 * 1_000_000_000;
        try {
            if (! mkdir($directory, 0700)) {
                throw new \RuntimeException('Video scratch directory could not be created.');
            }
            $source = $directory.'/source';
            $output = $directory.'/encoded';
            $client = $objects->client();
            $client->getObject($objects->location($asset->storage_key) + ['IfMatch' => $asset->source_etag, 'SaveAs' => $source]);
            if (! is_file($source) || filesize($source) !== (int) $asset->source_bytes) {
                throw new \RuntimeException('Video source length changed.');
            }
            $phase = 'encode';
            $encoder = new Process([
                'python3', dirname(base_path()).'/video-pipeline/encode.py', $source, $output,
                '--mime', $asset->source_type, '--preset', $this->option('preset'), '--threads', $this->option('threads'),
            ], $directory, timeout: 4 * 3600);
            $encoder->mustRun();
            $metadata = json_decode($encoder->getOutput(), true, flags: JSON_THROW_ON_ERROR);

            $phase = 'publish';
            foreach (File::allFiles($output) as $file) {
                if (hrtime(true) >= $deadline) {
                    throw new \RuntimeException('Video publishing exceeded the worker time budget.');
                }
                $type = match ($file->getExtension()) {
                    'm3u8' => 'application/vnd.apple.mpegurl',
                    'ts' => 'video/mp2t',
                    'vtt' => 'text/vtt; charset=utf-8',
                    'jpg' => 'image/jpeg',
                };
                $key = $prefix.'/'.str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());
                $client->putObject($objects->location($key) + ['SourceFile' => $file->getPathname(), 'ContentType' => $type]);
            }
            if (hrtime(true) >= $deadline) {
                throw new \RuntimeException('Video publishing exceeded the worker time budget.');
            }
            DB::transaction(function () use ($asset, $prefix, $metadata): void {
                $written = $this->attempt($asset)->update([
                    'status' => 'ready', 'output_prefix' => $prefix, 'media_metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
                    'duration_seconds' => $metadata['duration_seconds'], 'processing_attempt' => null, 'processing_until' => null, 'updated_at' => now(),
                ]);
                if ($written !== 1) {
                    throw new \RuntimeException('The video processing lease was lost.');
                }
                DB::table('video_output_cleanup')->where('prefix', $prefix)->delete();
            });
            $this->info("Video {$asset->id} ready.");
        } catch (Throwable $error) {
            $summary = "Video {$phase} failed.";
            $details = [
                'video_id' => $asset->id, 'attempt' => $attempt, 'phase' => $phase, 'exception' => $error::class,
            ];
            if ($error instanceof ProcessFailedException) {
                $details['encoder_error'] = Str::limit(str_replace($directory, '[scratch]', trim($encoder->getErrorOutput())), 1800);
            } elseif ($error instanceof AwsException) {
                $details['storage_status'] = $error->getStatusCode();
                $details['storage_error_code'] = $error->getAwsErrorCode();
            }
            Log::warning($summary, $details);
            DB::transaction(function () use ($asset, $summary, $prefix): void {
                if ($this->attempt($asset)->update([
                    'status' => 'failed', 'processing_error' => $summary, 'processing_attempt' => null,
                    'processing_until' => null, 'updated_at' => now(),
                ])) {
                    DB::table('video_output_cleanup')->where('prefix', $prefix)->update(['eligible_at' => now()]);
                }
            });
            $this->clearOutputs($objects);
            $this->error($summary);

            return self::FAILURE;
        } finally {
            File::deleteDirectory($directory);
        }

        return self::SUCCESS;
    }

    private function attempt(object $asset)
    {
        return DB::table('video_assets')->where('id', $asset->id)->where('status', 'processing')
            ->where('processing_attempt', $asset->processing_attempt)->where('processing_until', '>', now());
    }

    private function claim(): ?object
    {
        return DB::transaction(function (): ?object {
            $query = DB::table('video_assets')->where('delivery', 'hls')->where('status', 'queued');
            $asset = $query->orderBy('id')->lockForUpdate()->first();
            if (! $asset) {
                return null;
            }
            $asset->processing_attempt = (string) Str::uuid();
            $until = now()->addHours(6);
            DB::table('video_assets')->where('id', $asset->id)->update([
                'status' => 'processing', 'processing_attempt' => $asset->processing_attempt, 'attempts' => $asset->attempts + 1,
                'processing_until' => $until, 'updated_at' => now(),
            ]);
            DB::table('video_output_cleanup')->insert([
                'prefix' => "streams/{$asset->id}/{$asset->processing_attempt}", 'eligible_at' => $until->copy()->addHour(),
            ]);

            return $asset;
        }, attempts: 3);
    }

    private function maintain(Objects $objects): void
    {
        DB::table('video_assets')->where('delivery', 'hls')->where('status', 'processing')->where('processing_until', '<=', now())
            ->update(['status' => 'failed', 'processing_error' => 'Video processing stopped before completion.',
                'processing_attempt' => null, 'processing_until' => null, 'updated_at' => now()]);
        DB::table('video_assets')->where('delivery', 'hls')->where('status', 'awaiting_upload')->where('upload_expires_at', '<=', now()->subHours(2))
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
        $abandoned = DB::table('video_assets')->where('delivery', 'hls')->where('status', 'cancelled')->whereNull('source_purged_at')
            ->where('upload_expires_at', '<=', now()->subHours(2))->limit(20)->get();
        foreach ($abandoned as $asset) {
            try {
                $objects->client()->deleteObject($objects->location($asset->storage_key));
                DB::table('video_assets')->where('id', $asset->id)->update(['source_purged_at' => now()]);
            } catch (Throwable $error) {
                Log::warning('Cancelled video source cleanup failed.', ['video_id' => $asset->id, 'exception' => $error::class]);
            }
        }
        DB::table('video_playback_samples')->where('created_at', '<', now()->subDays(30))->delete();
        $this->clearOutputs($objects);
    }

    private function clearOutputs(Objects $objects): void
    {
        foreach (DB::table('video_output_cleanup')->where('eligible_at', '<=', now())->limit(20)->pluck('prefix') as $prefix) {
            try {
                $objects->removePrefix($prefix);
                DB::table('video_output_cleanup')->where('prefix', $prefix)->delete();
            } catch (Throwable $error) {
                Log::warning('Incomplete video output cleanup failed.', ['prefix' => $prefix, 'exception' => $error::class]);
            }
        }
    }
}
