<?php

namespace App\Services\Video;

use Aws\Signature\S3SignatureV4;

class UploadSignature extends S3SignatureV4
{
    protected function getHeaderBlacklist(): array
    {
        // A browser PUT of a File has a known length and must match the authorized size.
        return array_diff_key(parent::getHeaderBlacklist(), ['content-length' => true]);
    }

    protected function getPresignHeaderDenyList(): array
    {
        return array_diff_key(parent::getPresignHeaderDenyList(), ['content-type' => true]);
    }
}
