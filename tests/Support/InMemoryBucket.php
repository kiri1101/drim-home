<?php

declare(strict_types=1);

namespace Tests\Support;

use Aws\CommandInterface;
use Aws\Result;
use Aws\S3\Exception\S3Exception;
use Closure;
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

    public array $types = [];

    public int $requests = 0;

    public ?Closure $beforeWrite = null;

    public ?int $bytesSent = null;

    private array $parts = [];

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
        $this->requests++;
        $key = (string) $command['Key'];

        return match ($command->getName()) {
            'PutObject' => $this->put($command, $key, (string) $request->getBody()),
            'CreateMultipartUpload' => $this->start($command, $key),
            'UploadPart' => $this->addPart($command, $key, (string) $request->getBody()),
            'CompleteMultipartUpload' => $this->finish($command, $key),
            'GetObject' => $this->send($command, $key),
            'HeadObject' => $this->refusesDetailsAfterReading && $this->wasRead ? $this->refuse($command, 503) : $this->read($command, $key),
            'DeleteObject' => $this->refusesDeletes ? $this->refuse($command, 503) : $this->delete($key),
            'ListObjectsV2' => $this->list((string) $command['Prefix']),
            default => $this->refuse($command, 501),
        };
    }

    private function start(CommandInterface $command, string $key): PromiseInterface
    {
        $this->parts[$key] = [];
        $this->acls[$key] = $command['ACL'];
        $this->types[$key] = $command['ContentType'];

        return Create::promiseFor(new Result(['UploadId' => 'upload']));
    }

    private function addPart(CommandInterface $command, string $key, string $body): PromiseInterface
    {
        $this->parts[$key][$command['PartNumber']] = $body;

        return Create::promiseFor(new Result(['ETag' => md5($body)]));
    }

    private function finish(CommandInterface $command, string $key): PromiseInterface
    {
        ksort($this->parts[$key]);
        $this->objects[$key] = implode('', $this->parts[$key]);
        unset($this->parts[$key]);

        return Create::promiseFor(new Result);
    }

    private function put(CommandInterface $command, string $key, string $body): PromiseInterface
    {
        [$before, $this->beforeWrite] = [$this->beforeWrite, null];
        $before?->__invoke();

        if ($this->writesAllowed-- <= 0) {
            return $this->refuse($command, 503);
        }

        $this->objects[$key] = $body;
        $this->acls[$key] = $command['ACL'];
        $this->types[$key] = $command['ContentType'];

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
            'ContentType' => $this->types[$key] ?? 'application/octet-stream',
        ]));
    }

    private function delete(string $key): PromiseInterface
    {
        unset($this->objects[$key], $this->acls[$key], $this->types[$key]);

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
