<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Document;

use KaririCode\NoSql\Document\MongoDocumentClient;
use KaririCode\NoSql\Driver\Document\MongoDbConnection;
use KaririCode\NoSql\Tests\Support\RecordingDispatcher;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use KaririCode\NoSql\ValueObject\WriteConcern;
use MongoDB\Driver\Command;
use PHPUnit\Framework\TestCase;

/**
 * The Document family against a real MongoDB replica set, named by
 * NOSQL_MONGODB_HOSTS (`host:port`, comma separated) and
 * NOSQL_MONGODB_REPLICA_SET. Without them the tests are skipped: the
 * other suites need no server. The server must run with
 * `enableTestCommands=1` for the fail points the transaction tests set.
 */
abstract class MongoDbTestCase extends TestCase
{
    protected const string DATABASE = 'kc_nosql_it';

    protected MongoDbConnection $connection;

    protected MongoDocumentClient $mongo;

    protected RecordingDispatcher $events;

    #[\Override]
    protected function setUp(): void
    {
        if (self::hosts() === []) {
            self::markTestSkipped('NOSQL_MONGODB_HOSTS names no MongoDB replica set.');
        }

        $this->connection = new MongoDbConnection(self::params());
        $this->events = new RecordingDispatcher();
        $this->mongo = new MongoDocumentClient($this->connection, $this->events);
        $this->connection->database()->drop();
    }

    /**
     * Turns the fail point off and kills every session, so a transaction
     * a test left open on the server (a commit the fail point refused
     * stays open until its lifetime ends) does not hold the locks the
     * next test's dropDatabase waits for.
     */
    #[\Override]
    protected function tearDown(): void
    {
        if (self::hosts() !== []) {
            $this->failPoint(['mode' => 'off']);
            $this->connection->database()->getManager()->executeCommand('admin', new Command(['killAllSessions' => []]));
        }
    }

    protected static function params(?WriteConcern $writeConcern = null, string $database = self::DATABASE): DocumentConnectionParams
    {
        return new DocumentConnectionParams(
            database: $database,
            hosts: self::hosts(),
            replicaSet: self::replicaSet(),
            serverSelectionTimeout: 5.0,
            writeConcern: $writeConcern ?? new WriteConcern(),
        );
    }

    /** @param array<string, mixed> $settings mode and data of the failCommand fail point */
    protected function failPoint(array $settings): void
    {
        $this->connection->database()->getManager()->executeCommand('admin', new Command(['configureFailPoint' => 'failCommand', ...$settings]));
    }

    /** @return list<string> the names of the events, in order */
    protected function eventNames(): array
    {
        return array_map(static fn(object $event): string => $event::class . ':' . (property_exists($event, 'command') && is_string($event->command) ? $event->command : ''), $this->events->events);
    }

    /** @return list<string> */
    private static function hosts(): array
    {
        $hosts = getenv('NOSQL_MONGODB_HOSTS');

        return is_string($hosts) && $hosts !== '' ? explode(',', $hosts) : [];
    }

    private static function replicaSet(): ?string
    {
        $name = getenv('NOSQL_MONGODB_REPLICA_SET');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
