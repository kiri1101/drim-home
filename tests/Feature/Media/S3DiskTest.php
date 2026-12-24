<?php

declare(strict_types=1);

use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter as FlysystemS3Adapter;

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
