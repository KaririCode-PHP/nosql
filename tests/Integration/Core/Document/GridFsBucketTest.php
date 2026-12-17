<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Document;

use KaririCode\NoSql\Core\Document\GridFsBucket;
use KaririCode\NoSql\Core\Document\Names;
use KaririCode\NoSql\Core\Document\Operations;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\FileNotFoundException;
use KaririCode\NoSql\ValueObject\FindOptions;
use MongoDB\BSON\ObjectId;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[CoversClass(GridFsBucket::class)]
#[CoversClass(Operations::class)]
#[CoversClass(Names::class)]
final class GridFsBucketTest extends MongoDbTestCase
{
    #[Test]
    public function aFileLargerThanAChunkGoesInAndComesBackWhole(): void
    {
        $files = new GridFsBucket($this->connection, 'invoices', $this->events);
        $content = random_bytes(600_000);

        $id = $files->upload('2026-12.pdf', self::stream($content), ['customer' => 42]);
        $destination = self::stream('');
        $files->download($id, $destination);
        rewind($destination);

        self::assertSame([CommandExecuted::class . ':upload', CommandExecuted::class . ':download'], $this->eventNames());
        self::assertInstanceOf(ObjectId::class, $id);
        self::assertSame($content, stream_get_contents($destination));
        self::assertSame(3, $this->mongo->countDocuments('invoices.chunks'));
    }

    #[Test]
    public function filesAreFoundRenamedAndDeleted(): void
    {
        $files = new GridFsBucket($this->connection);
        $a = $files->upload('a.txt', self::stream('alpha'));
        $files->upload('b.txt', self::stream('beta'), ['kind' => 'note']);

        $files->rename($a, 'c.txt');
        $found = $files->find(['length' => ['$gt' => 0]], new FindOptions(projection: ['_id' => 0, 'filename' => 1, 'metadata' => 1], sort: ['filename' => 1], limit: 5));

        self::assertSame([['filename' => 'b.txt', 'metadata' => ['kind' => 'note']], ['filename' => 'c.txt']], $found);
        self::assertCount(1, $files->find(['filename' => 'b.txt']));
        self::assertCount(1, $files->find([], new FindOptions(skip: 1)));

        $files->delete($a);

        self::assertSame(['b.txt'], array_column($files->find(), 'filename'));
        self::assertSame(1, $this->mongo->countDocuments('fs.chunks'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMissingIdIsAFileThatIsNotFound(): void
    {
        $files = new GridFsBucket($this->connection, 'invoices', $this->events);
        $missing = new ObjectId();

        foreach ([
            'download' => static fn() => $files->download($missing, self::stream('')),
            'delete' => static fn() => $files->delete($missing),
            'rename' => static fn() => $files->rename($missing, 'x'),
        ] as $command => $call) {
            try {
                $call();
                self::fail($command . ' found the file.');
            } catch (FileNotFoundException $error) {
                self::assertSame("[NS_6227] {$command}: the bucket \"invoices\" holds no file with that id.", $error->getMessage());
            }
        }

        self::assertInstanceOf(CommandFailed::class, $this->events->events[0] ?? null);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFileMustBeAnOpenStreamAndABucketAPlainName(): void
    {
        $files = new GridFsBucket($this->connection);

        foreach (['upload' => static fn() => $files->upload('a', 'not a stream'), 'download' => static fn() => $files->download(new ObjectId(), 'php://output')] as $command => $call) {
            try {
                $call();
                self::fail($command . ' took a string.');
            } catch (ArgumentException $error) {
                self::assertSame("[NS_6226] {$command}: the file must be an open stream.", $error->getMessage());
            }
        }

        $this->expectExceptionMessage('[NS_6226] GridFsBucket: a bucket name must be 1 to 64 letters, digits, ".", "_" or "-".');
        new GridFsBucket($this->connection, 'my files');
    }

    /** @return resource */
    private static function stream(string $content): mixed
    {
        $stream = fopen('php://memory', 'w+b');
        self::assertIsResource($stream);
        fwrite($stream, $content);
        rewind($stream);

        return $stream;
    }
}
