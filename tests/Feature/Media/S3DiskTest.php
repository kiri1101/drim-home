<?php

declare(strict_types=1);

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter as FlysystemS3Adapter;

/*
 * plan/media-pipeline.md promises that moving media to S3-compatible storage
 * (Cloudflare R2 for derivatives) is a config swap: MEDIA_DERIVATIVES_DISK
 * points at an `s3`-driver disk and no code changes.
 *
 * That promise silently depended on league/flysystem-aws-s3-v3, which was not
 * installed until this test was added. Without it, every local test passes and
 * the first upload in an environment configured for R2 throws. Nothing here
 * talks to a network: building the disk only constructs the client.
 */
it('builds an S3-compatible disk from configuration alone', function (): void {
    $disk = Storage::build([
        'driver' => 's3',
        'key' => 'test-key',
        'secret' => 'test-secret',
        'region' => 'auto',
        'bucket' => 'drymhome-media',
        'endpoint' => 'https://account.r2.cloudflarestorage.com',
        'use_path_style_endpoint' => true,
    ]);

    expect($disk)->toBeInstanceOf(AwsS3V3Adapter::class)
        ->and($disk->getAdapter())->toBeInstanceOf(FlysystemS3Adapter::class)
        ->and((string) $disk->getClient()->getEndpoint())->toBe('https://account.r2.cloudflarestorage.com');
});
