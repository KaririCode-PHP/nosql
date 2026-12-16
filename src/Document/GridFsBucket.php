<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Document;

use Closure;
use KaririCode\NoSql\Contract\Document\DocumentConnection;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\FileNotFoundException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\ValueObject\FindOptions;
use MongoDB\GridFS\Bucket;
use MongoDB\GridFS\Exception\FileNotFoundException as LibraryFileNotFoundException;
use Psr\EventDispatcher\EventDispatcherInterface;

// ── Document: GridFsBucket ───────────────────────────────────────────
// Files larger than a document, stored in chunks in MongoDB.
// ─────────────────────────────────────────────────────────────────────

/**
 * A GridFS bucket of the connection's database: `upload()` streams a
 * file into chunks under a new id and returns it, `download()` streams
 * it back, `delete()` removes the file and its chunks, `rename()`
 * changes its name, and `find()` lists the file documents (filename,
 * length, uploadDate, metadata). A missing id is FileNotFoundException
 * (6227); other failures map as the client's do, and each operation
 * reports one event (ADR-010).
 *
 * Preconditions: a bucket name of letters, digits, ".", "_" and "-";
 * streams that are open resources.
 *
 * Thread-safety: immutable; one operation at a time per connection.
 *
 * Side effects: network I/O; reads `$source` and writes `$destination`.
 *
 * Example:
 *
 *     $files = new GridFsBucket($connection, 'invoices');
 *     $id = $files->upload('2026-12.pdf', fopen($path, 'rb'), ['customer' => 42]);
 *     $files->download($id, fopen('php://output', 'wb'));
 *
 * References: ADR-010; ADR-017; GridFS specification.
 *
 * @api
 */
final readonly class GridFsBucket
{
    private Operations $operations;

    /**
     * @throws ArgumentException for a bucket name outside the allowed characters
     */
    public function __construct(
        private DocumentConnection $connection,
        private string $name = 'fs',
        ?EventDispatcherInterface $events = null,
    ) {
        Names::bucket('GridFsBucket', $name);
        $this->operations = new Operations($events);
    }

    /**
     * @param mixed                $source   an open stream to read the file from
     * @param array<string, mixed> $metadata
     *
     * @return mixed the id of the new file, an ObjectId
     */
    public function upload(string $filename, mixed $source, array $metadata = []): mixed
    {
        $stream = self::stream('upload', $source);
        $bucket = $this->bucket();
        $options = $metadata === [] ? [] : ['metadata' => $metadata];

        return $this->operations->run('upload', static fn(): mixed => $bucket->uploadFromStream(filename: $filename, source: $stream, options: $options));
    }

    /**
     * @param mixed $destination an open stream to write the file to
     */
    public function download(mixed $id, mixed $destination): void
    {
        $stream = self::stream('download', $destination);
        $bucket = $this->bucket();

        $this->operations->run('download', $this->located('download', static function () use ($bucket, $id, $stream): void {
            $bucket->downloadToStream($id, $stream);
        }));
    }

    public function delete(mixed $id): void
    {
        $bucket = $this->bucket();

        $this->operations->run('delete', $this->located('delete', static function () use ($bucket, $id): void {
            $bucket->delete($id);
        }));
    }

    public function rename(mixed $id, string $filename): void
    {
        $bucket = $this->bucket();

        $this->operations->run('rename', $this->located('rename', static function () use ($bucket, $id, $filename): void {
            $bucket->rename($id, $filename);
        }));
    }

    /**
     * @param array<string, mixed> $filter on the file documents
     *
     * @return list<array<array-key, mixed>> the file documents
     */
    public function find(array $filter = [], ?FindOptions $options = null): array
    {
        $bucket = $this->bucket();
        $settings = $options === null ? [] : array_filter([
            'projection' => $options->projection,
            'sort' => $options->sort,
            'limit' => $options->limit,
            'skip' => $options->skip,
            'maxTimeMS' => $options->maxTimeMs,
        ], static fn(mixed $value): bool => $value !== null && $value !== [] && $value !== 0);

        $files = $this->operations->run('find', fn(): array => iterator_to_array($bucket->find($filter, $settings), false));

        return array_values(array_map(self::file(...), $files));
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws UnexpectedReplyException for a file document that is not an array
     */
    private static function file(mixed $file): array
    {
        return is_array($file) ? $file : throw UnexpectedReplyException::forDocument(command: 'find', expected: 'a file document', reply: $file);
    }

    private function bucket(): Bucket
    {
        return $this->connection->database()->selectGridFSBucket([
            'bucketName' => $this->name,
            'typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array'],
        ]);
    }

    /**
     * @param Closure(): void $operation
     *
     * @return Closure(): void
     */
    private function located(string $command, Closure $operation): Closure
    {
        $name = $this->name;

        return static function () use ($command, $operation, $name): void {
            try {
                $operation();
            } catch (LibraryFileNotFoundException $error) {
                throw FileNotFoundException::inBucket(command: $command, bucket: $name, previous: $error);
            }
        };
    }

    /**
     * @return resource
     *
     * @throws ArgumentException for anything but an open stream
     */
    private static function stream(string $command, mixed $stream): mixed
    {
        return is_resource($stream) && get_resource_type($stream) === 'stream'
            ? $stream
            : throw ArgumentException::invalidDocument($command, 'the file must be an open stream.');
    }
}
