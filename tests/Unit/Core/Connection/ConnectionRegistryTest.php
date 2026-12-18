<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Connection;

use KaririCode\NoSql\Contract\NoSqlConnection;
use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\ConnectionNotFoundException;
use KaririCode\NoSql\Exception\InvalidOptionException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\WrongConnectionTypeException;
use KaririCode\NoSql\Tests\Support\RecordingConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(ConnectionRegistry::class)]
final class ConnectionRegistryTest extends TestCase
{
    #[Test]
    public function handsOutEachConnectionByItsName(): void
    {
        $cache = new RecordingConnection();
        $queue = new RecordingConnection();
        $connections = new ConnectionRegistry(['cache' => $cache, 'queue.main' => $queue]);

        self::assertSame($cache, $connections->get('cache'));
        self::assertSame($queue, $connections->keyValue('queue.main'));
        self::assertTrue($connections->has('cache'));
        self::assertFalse($connections->has('sessions'));
        self::assertSame(['cache', 'queue.main'], $connections->names());
    }

    #[Test]
    public function anEmptyRegistryHasNothingToCheck(): void
    {
        $connections = new ConnectionRegistry();

        self::assertSame([], $connections->names());
        self::assertSame([], $connections->healthCheck());
        $connections->disconnectAll();
    }

    #[Test]
    #[Group('fail-closed')]
    public function anUnknownNameFailsAtTheCallThatUsedIt(): void
    {
        $connections = new ConnectionRegistry(['cache' => new RecordingConnection()]);

        try {
            $connections->keyValue('cahce');
            self::fail('A connection was made up.');
        } catch (ConnectionNotFoundException $error) {
            self::assertSame(NoSqlCode::ConnectionNotRegistered, $error->errorCode);
            self::assertSame('[NS_6372] No connection is registered as "cahce".', $error->getMessage());
        }

        $this->expectExceptionObject(ConnectionNotFoundException::forName('sessions'));

        $connections->get('sessions');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConnectionOfAnotherFamilyIsNotHandedOutAsKeyValue(): void
    {
        $document = new class implements NoSqlConnection {
            #[\Override]
            public function connect(): void {}

            #[\Override]
            public function disconnect(): void {}

            #[\Override]
            public function isConnected(): bool
            {
                return false;
            }

            #[\Override]
            public function ping(): bool
            {
                return true;
            }
        };
        $connections = new ConnectionRegistry(['documents' => $document]);

        self::assertSame($document, $connections->get('documents'));

        try {
            $connections->keyValue('documents');
            self::fail('The wrong kind of connection was handed out.');
        } catch (ConfigurationException $error) {
            self::assertSame(NoSqlCode::WrongConnectionType, $error->errorCode);
            self::assertSame('[NS_6373] The connection "documents" is ' . get_debug_type($document) . ', not a key-value connection.', $error->getMessage());
        }
    }

    /** @param array<array-key, mixed> $connections */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformedMaps')]
    public function aMalformedMapIsRefused(array $connections, InvalidOptionException|WrongConnectionTypeException $expected): void
    {
        $this->expectExceptionObject($expected);

        /** @phpstan-ignore argument.type (the run-time check is the point) */
        new ConnectionRegistry($connections);
    }

    /** @return iterable<string, array{array<array-key, mixed>, InvalidOptionException|WrongConnectionTypeException}> */
    public static function malformedMaps(): iterable
    {
        $name = InvalidOptionException::connectionNames();

        yield 'a list' => [[new RecordingConnection()], $name];
        yield 'a decimal name' => [['7' => new RecordingConnection()], $name];
        yield 'an empty name' => [['' => new RecordingConnection()], $name];
        yield 'a name with a space' => [['main cache' => new RecordingConnection()], $name];
        yield 'a name with a newline' => [["cache\n" => new RecordingConnection()], $name];
        yield 'a value that is not a connection' => [['cache' => new stdClass()], WrongConnectionTypeException::notAConnection(name: 'cache', actual: 'stdClass')];
    }

    #[Test]
    public function theHealthCheckPingsEveryStore(): void
    {
        $up = new RecordingConnection();
        $down = new RecordingConnection();
        $down->healthy = false;

        self::assertSame(['cache' => true, 'queue' => false], (new ConnectionRegistry(['cache' => $up, 'queue' => $down]))->healthCheck());
    }

    #[Test]
    public function disconnectAllClosesEveryConnection(): void
    {
        $cache = new RecordingConnection();
        $queue = new RecordingConnection();

        (new ConnectionRegistry(['cache' => $cache, 'queue' => $queue]))->disconnectAll();

        self::assertSame([1, 1], [$cache->disconnects, $queue->disconnects]);
    }
}
