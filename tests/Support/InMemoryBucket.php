<?php

declare(strict_types=1);

namespace Tests\Support;

use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Storage;
use Psr\Http\Message\RequestInterface;

class InMemoryBucket
{
    public array $objects = [];

    public array $acls = [];

    public int $writesAllowed = PHP_INT_MAX;

    public bool $losesAnswers = false;

    public bool $refusesDeletes = false;

    public bool $refusesDetailsAfterReading = false;

    public ?int $bytesSent = null;

    private bool $wasRead = false;

    public static function mount(string $disk): self
    {
        $bucket = new self;

        Storage::set($disk, Storage::build([
            ...config("filesystems.disks.{$disk}"),
            'key' => 'test-key',
            'secret' => 'test-secret',
            'bucket' => $disk,
            'endpoint' => 'https://account.r2.cloudflarestorage.com',
            'retries' => 0,
            'handler' => $bucket->handle(...),
        ]));

        return $bucket;
    }

    public function paths(): array
    {
        return array_keys($this->objects);
    }

    private function handle(CommandInterface $command, RequestInterface $request): PromiseInterface
    {
        $key = (string) $command['Key'];

        return match ($command->getName()) {
            'PutObject' => $this->put($command, $key, (string) $request->getBody()),
            'GetObject' => $this->send($command, $key),
            'HeadObject' => $this->refusesDetailsAfterReading && $this->wasRead ? $this->refuse($command, 503) : $this->read($command, $key),
            'DeleteObject' => $this->refusesDeletes ? $this->refuse($command, 503) : $this->delete($key),
            'ListObjectsV2' => $this->list((string) $command['Prefix']),
            default => $this->refuse($command, 501),
        };
    }

    private function put(CommandInterface $command, string $key, string $body): PromiseInterface
    {
        if ($this->writesAllowed-- <= 0) {
            return $this->refuse($command, 503);
        }

        $this->objects[$key] = $body;
        $this->acls[$key] = $command['ACL'];

        return $this->losesAnswers ? $this->refuse($command, 503) : Create::promiseFor(new Result);
    }

    private function send(CommandInterface $command, string $key): PromiseInterface
    {
        $this->wasRead = true;

        return $this->read($command, $key);
    }

    private function read(CommandInterface $command, string $key): PromiseInterface
    {
        if (! array_key_exists($key, $this->objects)) {
            return $this->refuse($command, 404);
        }

        return Create::promiseFor(new Result([
            'Body' => Utils::streamFor(substr($this->objects[$key], 0, $this->bytesSent)),
            'ContentLength' => strlen($this->objects[$key]),
            'ContentType' => 'application/octet-stream',
        ]));
    }

    private function delete(string $key): PromiseInterface
    {
        unset($this->objects[$key], $this->acls[$key]);

        return Create::promiseFor(new Result);
    }

    private function list(string $prefix): PromiseInterface
    {
        $found = array_filter($this->paths(), fn (string $path): bool => str_starts_with($path, $prefix));

        return Create::promiseFor(new Result($found === [] ? [] : [
            'Contents' => array_map(fn (string $path): array => ['Key' => $path], array_values($found)),
        ]));
    }

    private function refuse(CommandInterface $command, int $status): PromiseInterface
    {
        return Create::rejectionFor(new S3Exception("Refused with {$status}", $command, ['response' => new Response($status)]));
    }
}
