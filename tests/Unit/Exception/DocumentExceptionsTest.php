<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Exception;

use Closure;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\BulkWriteFailedException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\Exception\FileNotFoundException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\TransactionException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Exception\WriteConcernException;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ArgumentException::class)]
#[CoversClass(BulkWriteFailedException::class)]
#[CoversClass(CommandFailedException::class)]
#[CoversClass(ConnectionException::class)]
#[CoversClass(DuplicateKeyException::class)]
#[CoversClass(FileNotFoundException::class)]
#[CoversClass(OperationTimedOutException::class)]
#[CoversClass(TransactionException::class)]
#[CoversClass(UnexpectedReplyException::class)]
#[CoversClass(WriteConcernException::class)]
final class DocumentExceptionsTest extends TestCase
{
    /**
     * @param Closure(): NoSqlException $build built inside the test, so coverage and mutation testing attribute it
     * @param class-string              $family
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureOfTheDocumentFamilyHasItsCodeFamilyAndMessage(Closure $build, NoSqlCode $code, string $family, string $message): void
    {
        $error = $build();

        self::assertSame($code, $error->errorCode);
        self::assertSame($code->value, $error->getCode());
        self::assertInstanceOf($family, $error);
        self::assertSame("[NS_{$code->value}] {$message}", $error->getMessage());
    }

    /** @return iterable<string, array{Closure(): NoSqlException, NoSqlCode, class-string, string}> */
    public static function failures(): iterable
    {
        $cause = new RuntimeException('E11000 duplicate key error collection: shop.users index: email_1 dup key: { email: "ana@example.com" }', 11000);

        yield 'a connection that failed' => [
            static fn(): NoSqlException => ConnectionException::documentConnectionFailed('mongodb://db1:27017/', $cause),
            NoSqlCode::ConnectionFailed, Runtime::class,
            'Could not connect to MongoDB at "mongodb://db1:27017/" through mongodb/mongodb.',
        ];
        yield 'a server that cannot be reached' => [
            static fn(): NoSqlException => ConnectionException::documentUnreachable('insertOne', $cause),
            NoSqlCode::ConnectionFailed, Runtime::class,
            'insertOne could not reach MongoDB: no server was selected in time, or the credentials or TLS were refused.',
        ];
        yield 'a connection that broke' => [
            static fn(): NoSqlException => ConnectionException::documentConnectionLost('find', $cause),
            NoSqlCode::ConnectionLost, Runtime::class,
            'The connection to MongoDB broke while find ran; the server may or may not have run it.',
        ];
        yield 'a server error with its name' => [
            static fn(): NoSqlException => CommandFailedException::forServerError('ping', 'CommandNotFound', new RuntimeException('no such command', 59)),
            NoSqlCode::DocumentCommandFailed, Runtime::class,
            'ping failed: the server answered with error 59 (CommandNotFound).',
        ];
        yield 'a server error without a name' => [
            static fn(): NoSqlException => CommandFailedException::forServerError('insertOne', '', new RuntimeException('Invalid collection name', 73)),
            NoSqlCode::DocumentCommandFailed, Runtime::class,
            'insertOne failed: the server answered with error 73.',
        ];
        yield 'a malformed error name' => [
            static fn(): NoSqlException => CommandFailedException::forServerError('find', "Bad Name\n[NS_0000]", new RuntimeException('x', 2)),
            NoSqlCode::DocumentCommandFailed, Runtime::class,
            'find failed: the server answered with error 2.',
        ];
        yield 'a failure of the driver' => [
            static fn(): NoSqlException => CommandFailedException::forDriverError('download', $cause),
            NoSqlCode::DocumentCommandFailed, Runtime::class,
            'download failed in the MongoDB driver.',
        ];
        yield 'a duplicate key' => [
            static fn(): NoSqlException => DuplicateKeyException::forCommand('insertOne', 'E11000 duplicate key error', $cause),
            NoSqlCode::DuplicateKey, Conflict::class,
            'insertOne failed: the write would repeat a value of a unique index.',
        ];
        yield 'a write concern that failed' => [
            static fn(): NoSqlException => WriteConcernException::forCommand('insertOne', 100, 'Not enough data-bearing nodes', $cause),
            NoSqlCode::WriteConcernFailed, Runtime::class,
            'insertOne ran on the primary, but its write concern failed with error 100; the write may still replicate.',
        ];
        yield 'a bulk write with refusals' => [
            static fn(): NoSqlException => BulkWriteFailedException::forFailures('bulkWrite', new BulkWriteResult(2, 0, 0, 0, 0), [1 => 11000, 3 => 11000], $cause),
            NoSqlCode::BulkWriteFailed, Runtime::class,
            'bulkWrite failed for 2 of its operations; the counts of the result say what took effect.',
        ];
        yield 'a time limit' => [
            static fn(): NoSqlException => OperationTimedOutException::forCommand('aggregate', $cause),
            NoSqlCode::OperationTimedOut, DeadlineExceeded::class,
            'aggregate ran past its time limit on the server.',
        ];
        yield 'a commit with an unknown outcome' => [
            static fn(): NoSqlException => TransactionException::commitUnknown($cause),
            NoSqlCode::TransactionCommitUnknown, Runtime::class,
            'The transaction ran, but MongoDB did not confirm its commit after the retries; it may or may not have been applied.',
        ];
        yield 'an invalid document argument' => [
            static fn(): NoSqlException => ArgumentException::invalidDocument('insertMany', 'the documents must be a list of at least one.'),
            NoSqlCode::InvalidDocumentArgument, Validation::class,
            'insertMany: the documents must be a list of at least one.',
        ];
        yield 'a missing file' => [
            static fn(): NoSqlException => FileNotFoundException::inBucket('download', 'invoices', $cause),
            NoSqlCode::FileNotFound, NotFound::class,
            'download: the bucket "invoices" holds no file with that id.',
        ];
        yield 'a document that is not an array' => [
            static fn(): NoSqlException => UnexpectedReplyException::forDocument(command: 'findOne', expected: 'a document', reply: 'secret'),
            NoSqlCode::UnexpectedDocumentReply, Protocol::class,
            'The reply to findOne is not a document: it is a string of 6 bytes.',
        ];
    }

    #[Test]
    #[Group('fail-closed')]
    public function theServersTextStaysOutOfTheMessageAndInTheProperties(): void
    {
        $cause = new RuntimeException('E11000 dup key: { email: "ana@example.com" }', 11000);

        $duplicate = DuplicateKeyException::forCommand('insertOne', $cause->getMessage(), $cause);
        $concern = WriteConcernException::forCommand('updateOne', 64, 'waiting for replication timed out', $cause);
        $server = CommandFailedException::forServerError('updateOne', 'BadValue', new RuntimeException('unknown operator: $nope ana@example.com', 2));

        self::assertStringNotContainsString('ana@example.com', $duplicate->getMessage() . $concern->getMessage() . $server->getMessage());
        self::assertSame(['insertOne', $cause->getMessage(), $cause], [$duplicate->command, $duplicate->reply, $duplicate->getPrevious()]);
        self::assertSame(['updateOne', 'waiting for replication timed out', 64, $cause], [$concern->command, $concern->reply, $concern->serverCode, $concern->getPrevious()]);
        self::assertSame(['updateOne', 'unknown operator: $nope ana@example.com', 2], [$server->command, $server->reply, $server->serverCode]);
    }

    #[Test]
    public function theCauseIsKeptSoItsErrorLabelsStayReadable(): void
    {
        $cause = new RuntimeException('boom', 50);
        $result = new BulkWriteResult(1, 2, 3, 4, 5, [0 => 'a'], [7 => 'b']);
        $bulk = BulkWriteFailedException::forFailures('insertMany', $result, [1 => 11000], $cause);
        $driver = CommandFailedException::forDriverError('rename', $cause);

        self::assertSame($cause, OperationTimedOutException::forCommand('find', $cause)->getPrevious());
        self::assertSame('find', OperationTimedOutException::forCommand('find', $cause)->command);
        self::assertSame($cause, TransactionException::commitUnknown($cause)->getPrevious());
        self::assertSame($cause, FileNotFoundException::inBucket('delete', 'fs', $cause)->getPrevious());
        self::assertSame($cause, ArgumentException::invalidDocument('find', 'x', $cause)->getPrevious());
        self::assertNull(ArgumentException::invalidDocument('find', 'x')->getPrevious());
        self::assertSame(['insertMany', $result, [1 => 11000], $cause], [$bulk->command, $bulk->result, $bulk->failures, $bulk->getPrevious()]);
        self::assertSame(['rename', 'boom', 0, $cause], [$driver->command, $driver->reply, $driver->serverCode, $driver->getPrevious()]);
        self::assertSame(0, CommandFailedException::forReply('GET', 'ERR')->serverCode);
    }

    #[Test]
    public function aCodeThatIsNotAnIntegerIsReportedAsZero(): void
    {
        $pdo = new \PDOException('SQLSTATE[HY000]');
        (new \ReflectionProperty(\Exception::class, 'code'))->setValue($pdo, 'HY000');

        $error = CommandFailedException::forServerError('ping', '', $pdo);

        self::assertSame(0, $error->serverCode);
        self::assertSame('[NS_6220] ping failed: the server answered with error 0.', $error->getMessage());
    }
}
