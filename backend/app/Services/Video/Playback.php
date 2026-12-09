<?php

namespace App\Services\Video;

class Playback
{
    public function source(object $asset, string $legacyUrl): array
    {
        abort_unless($asset->status === 'ready', 409, 'This video is still being prepared.');
        if ($asset->delivery === 'local') {
            return ['kind' => 'file', 'url' => $legacyUrl];
        }

        $origin = config('video.edge');
        $key = config('video.signing_key');
        $prefix = $asset->output_prefix;
        abort_unless($origin && strlen((string) $key) >= 32 && $prefix, 503, 'Video delivery is unavailable.');
        $expires = now()->addMinutes(30)->timestamp;
        $payload = $this->base64(json_encode(['p' => $prefix, 'exp' => $expires], JSON_THROW_ON_ERROR));
        $signature = $this->base64(hash_hmac('sha256', $payload, $key, true));
        $base = rtrim($origin, '/').'/hls/'.$payload.'.'.$signature;
        $metadata = json_decode($asset->media_metadata ?? '{}', true);

        return [
            'kind' => 'hls', 'url' => $base.'/master.m3u8', 'poster' => $base.'/poster.jpg',
            'captions' => isset($metadata['captions']) ? $base.'/captions.vtt' : null,
            'caption_language' => $metadata['captions'] ?? null, 'expires_at' => $expires,
        ];
    }

    private function base64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
