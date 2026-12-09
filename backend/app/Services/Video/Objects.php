<?php

namespace App\Services\Video;

use Aws\S3\S3Client;

class Objects
{
    private ?S3Client $client = null;

    public function enabled(): bool
    {
        return config('video.endpoint') && config('video.bucket') && config('video.key') && config('video.secret');
    }

    public function client(): S3Client
    {
        return $this->client ??= new S3Client([
            'version' => 'latest', 'region' => 'auto', 'endpoint' => config('video.endpoint'),
            'credentials' => ['key' => config('video.key'), 'secret' => config('video.secret')],
            'use_path_style_endpoint' => true,
            'request_checksum_calculation' => 'when_required', 'response_checksum_validation' => 'when_required',
            'http' => ['connect_timeout' => 10, 'timeout' => 180], 'retries' => 2,
        ]);
    }

    public function location(string $key): array
    {
        return ['Bucket' => config('video.bucket'), 'Key' => $key];
    }

    public function uploadUrl(object $asset): string
    {
        $client = $this->client();
        $command = $client->getCommand('PutObject', $this->location($asset->storage_key) + [
            'ContentType' => $asset->source_type, 'ContentLength' => $asset->source_bytes,
        ]);

        $command->getHandlerList()->remove('signer');
        $request = \Aws\serialize($command);
        $expiry = new \DateTimeImmutable($asset->upload_expires_at, new \DateTimeZone('UTC'));

        return (string) (new UploadSignature('s3', 'auto'))->presign($request, $client->getCredentials()->wait(), $expiry)->getUri();
    }

    public function removePrefix(string $prefix): void
    {
        $client = $this->client();
        foreach ($client->getPaginator('ListObjectsV2', ['Bucket' => config('video.bucket'), 'Prefix' => $prefix.'/']) as $page) {
            $keys = array_column($page['Contents'] ?? [], 'Key');
            if ($keys) {
                $result = $client->deleteObjects(['Bucket' => config('video.bucket'), 'Delete' => [
                    'Objects' => array_map(fn ($key) => ['Key' => $key], $keys), 'Quiet' => true,
                ]]);
                if (! empty($result['Errors'])) {
                    throw new \RuntimeException('Some incomplete video objects could not be removed.');
                }
            }
        }
    }
}
