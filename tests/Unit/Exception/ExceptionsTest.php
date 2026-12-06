<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Exception\ErrorCodeTable;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\ConnectionNotFoundException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\TransactionException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Closure;

#[CoversClass(ArgumentException::class)]
#[CoversClass(CommandFailedException::class)]
#[CoversClass(ConfigurationException::class)]
#[CoversClass(ConnectionException::class)]
#[CoversClass(ConnectionNotFoundException::class)]
#[CoversClass(NoSqlCode::class)]
#[CoversClass(TransactionException::class)]
#[CoversClass(UnexpectedReplyException::class)]
final class ExceptionsTest extends TestCase
{
    /**
     * @param Closure(): NoSqlException $build built inside the test, so coverage and mutation testing attribute it
     * @param class-string              $family
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureHasItsCodeFamilyAndMessage(Closure $build, NoSqlCode $code, string $family, string $message): void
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
        yield 'a connection that failed' => [
            static fn(): NoSqlException => ConnectionException::connectionFailed(driver: 'phpredis', endpoint: '10.0.0.5:6379', previous: new RuntimeException('Connection refused')),
            NoSqlCode::ConnectionFailed, Runtime::class,
            'Could not connect to the key-value store at "10.0.0.5:6379" through phpredis.',
        ];
        yield 'a connection that broke' => [
            static fn(): NoSqlException => ConnectionException::connectionLost(driver: 'Predis', command: 'XREADGROUP', previous: new RuntimeException('Connection refused')),
            NoSqlCode::ConnectionLost, Runtime::class,
            'The connection through Predis broke while XREADGROUP ran; the store may or may not have run it.',
        ];
        yield 'no master' => [
            static fn(): NoSqlException => ConnectionException::masterNotResolved(service: 'mymaster', sentinels: 3),
            NoSqlCode::MasterNotResolved, Runtime::class,
            'None of the 3 Sentinels named a master for "mymaster".',
        ];
        yield 'an error reply' => [
            static fn(): NoSqlException => CommandFailedException::forReply('INCR', 'ERR value is not an integer or out of range'),
            NoSqlCode::CommandFailed, Runtime::class,
            'INCR failed: the server answered with an error reply of kind ERR.',
        ];
        yield 'an unexpected reply' => [
            static fn(): NoSqlException => UnexpectedReplyException::forCommand(command: 'GET', expected: 'a string or nil', reply: 7),
            NoSqlCode::UnexpectedReply, Protocol::class,
            'The reply to GET is not a string or nil: it is int.',
        ];
        yield 'a failed transaction' => [
            static fn(): NoSqlException => TransactionException::commandFailed(3, CommandFailedException::forReply('EXEC', 'ERR')),
            NoSqlCode::TransactionFailed, Runtime::class,
            'A command queued in the transaction failed; EXEC ran the other commands of the 3, and Redis does not roll them back.',
        ];
        yield 'an aborted transaction' => [
            static fn(): NoSqlException => TransactionException::aborted(),
            NoSqlCode::TransactionAborted, Runtime::class,
            'The transaction did not run: a watched key changed before EXEC.',
        ];
        yield 'an invalid argument' => [
            static fn(): NoSqlException => ArgumentException::invalid('SET', 'the TTL must be at least 1 second.'),
            NoSqlCode::InvalidArgument, Validation::class,
            'SET: the TTL must be at least 1 second.',
        ];
        yield 'a command refused under a prefix' => [
            static fn(): NoSqlException => ArgumentException::refusedUnderPrefix('FLUSHDB', 'acme:'),
            NoSqlCode::RefusedUnderPrefix, Validation::class,
            'FLUSHDB is refused while the client works under the key prefix "acme:": it reaches every key of the database, not only the prefixed ones.',
        ];
        yield 'an invalid option' => [
            static fn(): NoSqlException => ConfigurationException::invalidOption('port', 'must be between 1 and 65535'),
            NoSqlCode::InvalidOption, Configuration::class,
            'The option "port" must be between 1 and 65535.',
        ];
        yield 'a missing driver' => [
            static fn(): NoSqlException => ConfigurationException::driverUnavailable('Predis', 'predis/predis 3.0 or later'),
            NoSqlCode::DriverUnavailable, Configuration::class,
            'The Predis driver needs predis/predis 3.0 or later, which is not installed.',
        ];
        yield 'a connection of the wrong kind' => [
            static fn(): NoSqlException => ConfigurationException::wrongConnectionType(name: 'documents', expected: 'a key-value connection', actual: 'App\\MongoConnection'),
            NoSqlCode::WrongConnectionType, Configuration::class,
            'The connection "documents" is App\\MongoConnection, not a key-value connection.',
        ];
        yield 'an unknown connection' => [
            static fn(): NoSqlException => ConnectionNotFoundException::forName('cahce'),
            NoSqlCode::ConnectionNotRegistered, NotFound::class,
            'No connection is registered as "cahce".',
        ];
    }

    #[Test]
    public function theCauseIsKeptAsThePreviousException(): void
    {
        $cause = new RuntimeException('Connection refused');

        self::assertSame($cause, ConnectionException::connectionFailed(driver: 'phpredis', endpoint: 'h:1', previous: $cause)->getPrevious());
        self::assertSame($cause, ConnectionException::masterNotResolved(service: 's', sentinels: 1, previous: $cause)->getPrevious());
        self::assertNull(ConnectionException::connectionFailed(driver: 'phpredis', endpoint: 'h:1')->getPrevious());
    }

    #[Test]
    public function anErrorReplyKeepsTheCommandAndTheServersText(): void
    {
        $error = CommandFailedException::forReply('XGROUP', 'BUSYGROUP Consumer Group name already exists');

        self::assertSame('XGROUP', $error->command);
        self::assertSame('BUSYGROUP Consumer Group name already exists', $error->reply);
    }

    #[Test]
    #[DataProvider('errorReplies')]
    #[Group('fail-closed')]
    public function anErrorReplyIsNamedByItsKindAndItsTextStaysOutOfTheMessage(string $reply, string $kind): void
    {
        $error = CommandFailedException::forReply('EVAL', $reply);

        self::assertSame("[NS_6260] EVAL failed: the server answered with an error reply{$kind}.", $error->getMessage());
        self::assertSame($reply, $error->reply);
    }

    /** @return iterable<string, array{string, string}> */
    public static function errorReplies(): iterable
    {
        yield 'an unknown command repeats its first arguments' => ["ERR unknown command 'JSON.SET', with args beginning with: 'user:1' '\$' '{\"email\":\"ana@example.com\"}' ", ' of kind ERR'];
        yield 'NOGROUP repeats the key' => ["NOGROUP No such key 'orders' or consumer group 'billing'", ' of kind NOGROUP'];
        yield 'a type error' => ['WRONGTYPE Operation against a key holding the wrong kind of value', ' of kind WRONGTYPE'];
        yield 'a kind and nothing else' => ['ERR', ' of kind ERR'];
        yield 'a kind with an underscore' => ['BUSY_SCRIPT a script is running', ' of kind BUSY_SCRIPT'];
        yield 'a kind with a digit' => ['E2BIG too large', ' of kind E2BIG'];
        yield 'a script error without a kind' => ['the value ana@example.com is refused', ''];
        yield 'a first word in mixed case' => ['Err value refused', ''];
        yield 'a space before the first word' => [' ERR value refused', ''];
        yield 'a first word joined to its text' => ["ERR:value refused", ''];
        yield 'a first word over 32 characters' => [str_repeat('A', 33) . ' value', ''];
        yield 'control characters' => ["ERR boom\r\n[NS_0000] forged line", ' of kind ERR'];
        yield 'an empty reply' => ['', ''];
    }

    #[Test]
    public function aLongReplyIsDescribedBySizeNotRepeated(): void
    {
        $error = UnexpectedReplyException::forCommand(command: 'GET', expected: 'a string or nil', reply: [str_repeat('secret', 100)]);

        self::assertSame('[NS_6261] The reply to GET is not a string or nil: it is an array of 1 elements.', $error->getMessage());
        self::assertStringNotContainsString('secret', UnexpectedReplyException::forCommand(command: 'X', expected: 'an integer', reply: 'secret')->getMessage());
    }

    #[Test]
    public function theCodesFillTheBlockOfThePackage(): void
    {
        $table = new ErrorCodeTable(NoSqlCode::class);

        self::assertSame('NS', $table->prefix);
        self::assertSame([6200, 6399], [$table->block->first, $table->block->last]);
    }
}
