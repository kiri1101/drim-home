<?php

declare(strict_types=1);

use App\Services\Security\StorageSafety;

function productionStorage(array $overrides = []): void
{
    $bucket = fn (string $name): array => [
        'driver' => 's3',
        'key' => "{$name}-key",
        'secret' => "{$name}-secret",
        'bucket' => "drymhome-{$name}",
        'endpoint' => 'https://account.r2.cloudflarestorage.com',
        'url' => null,
        'throw' => true,
    ];

    config([
        'filesystems.disks.r2_public' => [...$bucket('public'), 'url' => 'https://media.example.com'],
        'filesystems.disks.r2_private' => $bucket('private'),
        'filesystems.disks.r2_identity' => $bucket('identity'),
        'media.disks.uploads' => 'r2_private',
        'media.disks.originals' => 'r2_private',
        'media.disks.derivatives' => 'r2_public',
        'chat.disk' => 'r2_private',
        'verification.disk' => 'r2_identity',
        ...$overrides,
    ]);
}

it('accepts one public bucket, one private bucket and one for identity documents', function () {
    productionStorage();

    expect(app(StorageSafety::class)->problems())->toBe([]);
});

it('refuses storage that would lose, expose or mix files', function (array $overrides, string $expected) {
    productionStorage($overrides);

    expect(app(StorageSafety::class)->problems())->toHaveCount(1)
        ->and(app(StorageSafety::class)->problems()[0])->toContain($expected);
})->with([
    'uploads on the server' => [['media.disks.uploads' => 'local'], 'MEDIA_UPLOADS_DISK'],
    'originals on the server' => [['media.disks.originals' => 'local'], 'MEDIA_ORIGINALS_DISK'],
    'photos on the server' => [['media.disks.derivatives' => 'public'], 'MEDIA_DERIVATIVES_DISK'],
    'chat on the server' => [['chat.disk' => 'local'], 'CHAT_DISK'],
    'identity on the server' => [['verification.disk' => 'local'], 'VERIFICATION_DISK'],
    'a disk that does not exist' => [['chat.disk' => 'typo'], 'CHAT_DISK'],
    'no bucket name' => [['filesystems.disks.r2_identity.bucket' => ''], 'VERIFICATION_DISK'],
    'no key' => [['filesystems.disks.r2_identity.key' => null], 'VERIFICATION_DISK'],
    'no secret' => [['filesystems.disks.r2_identity.secret' => null], 'VERIFICATION_DISK'],
    'no endpoint' => [['filesystems.disks.r2_identity.endpoint' => null], 'VERIFICATION_DISK'],
    'silent failures' => [['filesystems.disks.r2_identity.throw' => false], 'VERIFICATION_DISK'],
    'no public address' => [['filesystems.disks.r2_public.url' => null], 'R2_PUBLIC_URL'],
    'the rate-limited test address' => [['filesystems.disks.r2_public.url' => 'https://pub-1.r2.dev'], 'R2_PUBLIC_URL'],
    'a plain http address' => [['filesystems.disks.r2_public.url' => 'http://media.example.com'], 'R2_PUBLIC_URL'],
    'the private S3 address as the public one' => [['filesystems.disks.r2_public.url' => 'https://account.r2.cloudflarestorage.com/drymhome-public'], 'R2_PUBLIC_URL'],
    'a bucket name inside the endpoint' => [['filesystems.disks.r2_identity.endpoint' => 'https://account.r2.cloudflarestorage.com/drymhome-public'], 'R2_ENDPOINT'],
    'an endpoint without https' => [['filesystems.disks.r2_identity.endpoint' => 'http://account.r2.cloudflarestorage.com'], 'R2_ENDPOINT'],
    'a private file kind in the public bucket' => [['chat.disk' => 'r2_public'], 'CHAT_DISK'],
    'identity in the public bucket, under another disk' => [['filesystems.disks.r2_identity.bucket' => 'drymhome-public'], 'VERIFICATION_DISK'],
    'identity mixed with other private files' => [['verification.disk' => 'r2_private'], 'VERIFICATION_DISK shares its bucket'],
    'identity in the private bucket, with its own key' => [['filesystems.disks.r2_identity.bucket' => 'drymhome-private'], 'VERIFICATION_DISK shares its bucket'],
    'one key for identity and public files' => [['filesystems.disks.r2_identity.key' => 'public-key'], 'VERIFICATION_DISK shares its access key with the public bucket'],
    'one key for identity and other files' => [['filesystems.disks.r2_identity.key' => 'private-key'], 'VERIFICATION_DISK'],
    'one key for public and private files' => [['filesystems.disks.r2_public.key' => 'private-key'], 'MEDIA_DERIVATIVES_DISK'],
]);

it('fails the deployment check while files stay on the server', function () {
    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[FAIL] MEDIA_UPLOADS_DISK')
        ->assertFailed();
});

it('passes the storage part of the deployment check with R2 set up', function () {
    productionStorage();

    $this->artisan('app:verify-production-safety')
        ->expectsOutputToContain('[PASS] Files go to separate buckets');
});
