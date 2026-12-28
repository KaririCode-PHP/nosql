<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\KeyValue;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The Key-Value family against a real server, the same tests for each
 * driver: what no double can show, because phpredis, Predis or the server
 * does it. NOSQL_REDIS_HOST names the server (`host:port`), Redis 6.2 or
 * later; without it the tests are skipped, so the other suites need no
 * server. The tests write to the databases 0 and 1, add a user and close
 * connections, so the server must hold nothing else. Each test has keys
 * and a user of its own and removes them afterwards.
 */
abstract class RedisTestCase extends TestCase
{
    private const string PASSWORD = 'kc-nosql-it-password';

    /** The user of the test, and what the keys of the test start with. */
    private string $name = '';

    /** A connection of the driver under test. */
    abstract protected static function connection(KeyValueConnectionParams $params): RedisConnection;

    #[\Override]
    protected function setUp(): void
    {
        if (self::address() === null) {
            self::markTestSkipped('NOSQL_REDIS_HOST names no Redis server.');
        }

        $this->name = 'kc-nosql-it-' . bin2hex(random_bytes(6));
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (self::address() === null) {
            return;
        }

        foreach ([0, 1] as $database) {
            $keys = iterator_to_array($this->observer($database)->scan(), preserve_keys: false);

            if ($keys !== []) {
                $this->observer($database)->del(...$keys);
            }
        }

        $this->observer()->execute(new Command('ACL', ['DELUSER', $this->name]));
    }

    // ── Persistent connections ───────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aPersistentConnectionNeverWorksInTheDatabaseOfTheOneBefore(): void
    {
        $this->client(self::params(database: 1, persistent: true))->set('session', 'signed in');
        $cache = $this->client(self::params(database: 0, persistent: true));

        self::assertNull($cache->get('session'), 'read in database 0');
        $cache->set('page', 'html');
        self::assertSame(['html', null], [$this->observer(0)->get('page'), $this->observer(1)->get('page')], 'written to database 0');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPersistentConnectionNeverRunsAsTheUserOfTheOneBefore(): void
    {
        $this->observer()->execute(new Command('ACL', ['SETUSER', $this->name, 'on', '>' . self::PASSWORD, '~*', '&*', '+@all']));
        $whoAmI = new Command('ACL', ['WHOAMI']);

        self::assertSame($this->name, $this->client(self::params(persistent: true, username: $this->name, password: self::PASSWORD))->execute($whoAmI));
        self::assertSame('default', $this->client(self::params(persistent: true))->execute($whoAmI));
    }

    #[Test]
    public function aPersistentConnectionKeepsItsSocket(): void
    {
        $id = new Command('CLIENT', ['ID']);
        $first = $this->client(self::params(persistent: true))->execute($id);

        self::assertIsInt($first);
        self::assertSame($first, $this->client(self::params(persistent: true))->execute($id));
        self::assertNotSame($first, $this->client(self::params())->execute($id), 'a connection that is not persistent has a socket of its own');
    }

    // ── The server and its clients ───────────────────────────────────────

    /** The client under test, over a connection of its driver. */
    protected function client(KeyValueConnectionParams $params): RedisKeyValueClient
    {
        return new RedisKeyValueClient(static::connection($params), prefix: $this->name . ':');
    }

    /** What the server holds, seen through a connection that shares nothing with the one under test. */
    protected function observer(int $database = 0): RedisKeyValueClient
    {
        return new RedisKeyValueClient(new PredisConnection(self::params(database: $database)), prefix: $this->name . ':');
    }

    protected static function params(int $database = 0, bool $persistent = false, ?string $username = null, #[\SensitiveParameter] string $password = ''): KeyValueConnectionParams
    {
        [$host, $port] = self::address() ?? self::fail('NOSQL_REDIS_HOST names no Redis server.');

        return new KeyValueConnectionParams(host: $host, port: $port, database: $database, username: $username, password: $password, persistent: $persistent);
    }

    /** @return array{string, int}|null */
    private static function address(): ?array
    {
        $server = (string) getenv('NOSQL_REDIS_HOST');
        $colon = strrpos($server, ':');

        return $colon === false ? null : [substr($server, 0, $colon), (int) substr($server, $colon + 1)];
    }
}
