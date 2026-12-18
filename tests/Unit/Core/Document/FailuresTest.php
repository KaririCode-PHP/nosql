<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Document;

use KaririCode\NoSql\Core\Document\Failures;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\TransactionException;
use MongoDB\Driver\Exception\AuthenticationException;
use MongoDB\Driver\Exception\ConnectionException as DriverConnectionException;
use MongoDB\Driver\Exception\ConnectionTimeoutException;
use MongoDB\Driver\Exception\ExecutionTimeoutException;
use MongoDB\Driver\Exception\InvalidArgumentException;
use MongoDB\Driver\Exception\LogicException;
use MongoDB\Driver\Exception\RuntimeException;
use MongoDB\Driver\Exception\ServerException;
use MongoDB\Driver\Exception\UnexpectedValueException;
use MongoDB\Exception\UnsupportedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Throwable;

#[CoversClass(Failures::class)]
#[RequiresPhpExtension('mongodb')]
final class FailuresTest extends TestCase
{
    /** @param class-string $expected */
    #[Test]
    #[DataProvider('driverFailures')]
    public function eachDriverFailureBecomesItsCodedException(Throwable $error, string $expected, NoSqlCode $code): void
    {
        $failure = Failures::of(command: 'find', error: $error, bulk: false);

        self::assertInstanceOf($expected, $failure);
        self::assertSame($code, $failure->errorCode);
        self::assertSame($error, $failure->getPrevious());
    }

    /** @return iterable<string, array{Throwable, class-string, NoSqlCode}> */
    public static function driverFailures(): iterable
    {
        yield 'a time limit' => [new ExecutionTimeoutException('operation exceeded time limit', 50), OperationTimedOutException::class, NoSqlCode::OperationTimedOut];
        yield 'a server error' => [new ServerException('Invalid collection name', 73), CommandFailedException::class, NoSqlCode::DocumentCommandFailed];
        yield 'no server selected' => [new ConnectionTimeoutException('No suitable servers found', 13053), ConnectionException::class, NoSqlCode::ConnectionFailed];
        yield 'refused credentials' => [new AuthenticationException('Authentication failed.', 11), ConnectionException::class, NoSqlCode::ConnectionFailed];
        yield 'a socket that timed out' => [new ConnectionTimeoutException('Failed to read 4 bytes: socket error or timeout', 4), ConnectionException::class, NoSqlCode::ConnectionLost];
        yield 'a socket that broke' => [new DriverConnectionException('connection closed', 6), ConnectionException::class, NoSqlCode::ConnectionLost];
        yield 'an argument the driver refused' => [new InvalidArgumentException('bad option'), ArgumentException::class, NoSqlCode::InvalidDocumentArgument];
        yield 'a value BSON cannot encode' => [new UnexpectedValueException('unsupported PHP type'), ArgumentException::class, NoSqlCode::InvalidDocumentArgument];
        yield 'an option the server does not support' => [new UnsupportedException('collation is not supported'), ArgumentException::class, NoSqlCode::InvalidDocumentArgument];
        yield 'a misuse of the driver' => [new LogicException('session ended'), CommandFailedException::class, NoSqlCode::DocumentCommandFailed];
    }

    #[Test]
    public function aFailureOfThePackagePassesThroughUnchanged(): void
    {
        $failure = InvalidDocumentArgumentException::emptyHint();

        self::assertSame($failure, Failures::of(command: 'find', error: $failure, bulk: true));
    }

    #[Test]
    public function theCodeOfAServerErrorGoesInTheMessage(): void
    {
        self::assertSame('[NS_6220] insertOne failed: the server answered with error 73.', Failures::of(command: 'insertOne', error: new ServerException('Invalid collection name', 73), bulk: false)->getMessage());
        self::assertSame('[NS_6220] download failed in the MongoDB driver.', Failures::of(command: 'download', error: new LogicException('x'), bulk: false)->getMessage());
    }

    #[Test]
    public function aCommitWithAnUnknownResultIsItsOwnFailure(): void
    {
        // The driver sets the labels from the server's reply; the test sets
        // the one with_transaction gives up on.
        $unknown = new RuntimeException('commit result unknown', 91);
        (new ReflectionProperty($unknown, 'errorLabels'))->setValue($unknown, ['UnknownTransactionCommitResult']);
        $plain = new ServerException('refused', 2);

        $failure = Failures::ofTransaction($unknown);

        self::assertInstanceOf(TransactionException::class, $failure);
        self::assertSame(NoSqlCode::TransactionCommitUnknown, $failure->errorCode);
        self::assertSame($unknown, $failure->getPrevious());
        self::assertSame('[NS_6220] transaction failed: the server answered with error 2.', Failures::ofTransaction($plain)->getMessage());
        self::assertInstanceOf(ConnectionException::class, Failures::ofTransaction(new ConnectionTimeoutException('x', 13053)));
    }
}
