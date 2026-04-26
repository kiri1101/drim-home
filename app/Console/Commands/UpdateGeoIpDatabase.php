<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PharData;
use RuntimeException;
use Throwable;

#[Signature('geoip:update')]
#[Description('Download and atomically install the latest MaxMind GeoLite2 database')]
class UpdateGeoIpDatabase extends Command
{
    public function handle(): int
    {
        $accountId = (string) config('geoip.account_id');
        $licenseKey = (string) config('geoip.license_key');
        $editionId = (string) config('geoip.edition_id');
        $finalPath = (string) config('geoip.database_path');
        $downloadUrl = (string) config('geoip.download_url');

        if ($accountId === '' || $licenseKey === '') {
            $this->error('MAXMIND_ACCOUNT_ID and MAXMIND_LICENSE_KEY must be set.');

            return self::FAILURE;
        }

        $this->info("Refreshing GeoIP database: {$editionId}");

        $tmpDir = dirname($finalPath).DIRECTORY_SEPARATOR.'tmp_'.bin2hex(random_bytes(4));

        try {
            if (! is_dir(dirname($finalPath))) {
                mkdir(dirname($finalPath), 0755, true);
            }

            mkdir($tmpDir, 0755, true);

            $tarballPath = $tmpDir.DIRECTORY_SEPARATOR.'db.tar.gz';

            // MaxMind's permalink endpoint accepts the license key as a query
            // parameter; account_id is only used by the geoipupdate binary for
            // request tracking, not by this download endpoint.
            $response = Http::withOptions(['sink' => $tarballPath])
                ->connectTimeout(30)
                ->timeout(180)
                ->get($downloadUrl, [
                    'edition_id' => $editionId,
                    'license_key' => $licenseKey,
                    'suffix' => 'tar.gz',
                ]);

            if ($response->failed()) {
                throw new RuntimeException("Download failed: HTTP {$response->status()}");
            }

            // PharData wants a .tar (or .tar.gz) — extract the archive in place,
            // then walk its contents to find the .mmdb file inside the dated subdir.
            $phar = new PharData($tarballPath);
            $phar->extractTo($tmpDir, null, true);

            $mmdbPath = $this->findMmdb($tmpDir);

            if ($mmdbPath === null) {
                throw new RuntimeException('No .mmdb file found in the extracted archive.');
            }

            // Atomic swap: rename is atomic on the same filesystem on Linux/macOS.
            // On Windows, rename over an existing file fails — unlink first.
            if (PHP_OS_FAMILY === 'Windows' && file_exists($finalPath)) {
                unlink($finalPath);
            }

            if (! rename($mmdbPath, $finalPath)) {
                throw new RuntimeException("Failed to move .mmdb to {$finalPath}");
            }

            $size = filesize($finalPath);
            $this->info("Installed {$editionId} → {$finalPath} (".number_format((float) $size).' bytes)');
            Log::info('GeoIP database updated', ['edition' => $editionId, 'size' => $size, 'path' => $finalPath]);

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('GeoIP database update failed', ['error' => $e->getMessage()]);
            $this->error("Update failed: {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            $this->removeDirectory($tmpDir);
        }
    }

    private function findMmdb(string $directory): ?string
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.mmdb')) {
                return $file->getPathname();
            }
        }

        return null;
    }

    private function removeDirectory(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        // scandir-based recursion. RecursiveDirectoryIterator can hold file handles
        // on Windows that prevent rmdir from succeeding inside the same process.
        $entries = @scandir($directory) ?: [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$entry;

            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
