<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\KeyValue;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Core\KeyValue\Key;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\ConnectionLostException;
use KaririCode\NoSql\Exception\TransactionAbortedException;
use KaririCode\NoSql\Tests\Support\Trace;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;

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
    private const string PASSWORD = 'accepted';

    /** The user of the test, and what the keys of the test start with. */
    private string $name = '';

    /** A connection of the driver under test. */
    abstract protected static function connection(KeyValueConnectionParams $params): RedisConnection;

    /** Skips the test when the installed release of the driver closes its persistent sockets. */
    protected static function needsPersistentSockets(): void {}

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

    // ── Credentials ──────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedSignInKeepsThePasswordOutOfTheMessagesAndTheTraces(): void
    {
        $this->observer()->execute(new Command('ACL', ['SETUSER', $this->name, 'on', '>' . self::PASSWORD, '~*', '+@all']));
        $connection = static::connection(self::params(username: $this->name, password: 's3cret'));
        $failure = Trace::failureOf($connection->connect(...));

        self::assertInstanceOf(ConnectionFailedException::class, $failure);

        for ($cause = $failure; $cause !== null; $cause = $cause->getPrevious()) {
            self::assertStringNotContainsString('s3cret', $cause->getMessage() . "\n" . $cause->getTraceAsString());
        }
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
    #[Group('fail-closed')]
    public function aTransactionThatAKilledRequestLeftOpenNeverTakesTheNextCommands(): void
    {
        $this->client(self::params(persistent: true))->execute(new Command('MULTI')); // and no EXEC
        $this->client(self::params(persistent: true))->set('order', 'paid');

        self::assertSame('paid', $this->observer()->get('order'));
    }

    #[Test]
    public function aPersistentConnectionKeepsItsSocket(): void
    {
        static::needsPersistentSockets();
        $id = new Command('CLIENT', ['ID']);
        $first = $this->client(self::params(persistent: true))->execute($id);

        self::assertIsInt($first);
        self::assertSame($first, $this->client(self::params(persistent: true))->execute($id));
        self::assertNotSame($first, $this->client(self::params())->execute($id), 'a connection that is not persistent has a socket of its own');
    }

    /** Held at the same time, they used one socket: the second could end the watch() of the first, whose transaction then ran. */
    #[Test]
    #[Group('fail-closed')]
    public function persistentConnectionsOfTwoNamesNeverShareASocketAndEachKeepsItsOwn(): void
    {
        static::needsPersistentSockets();
        self::withoutPools(function (): void {
            $id = new Command('CLIENT', ['ID']);
            $open = fn(string $name): RedisKeyValueClient => $this->client(self::params(persistent: true, name: $name));
            $stock = $open('stock');
            $sockets = ['stock' => $stock->execute($id), 'queue' => $open('queue')->execute($id)];
            $this->observer()->set('stock', '1');
            $stock->watch('stock');
            $this->observer()->set('stock', '0');
            $open('queue')->set('order', 'paid');

            self::assertInstanceOf(TransactionAbortedException::class, Trace::failureOf(static fn(): array => $stock->transaction(new Command('SET', [new Key('stock'), '-1']))));
            self::assertSame('0', $this->observer()->get('stock'));
            self::assertNotSame($sockets['stock'], $sockets['queue']);
            self::assertSame($sockets, ['stock' => $open('stock')->execute($id), 'queue' => $open('queue')->execute($id)]);
        });
    }

    // ── Lost connections ─────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('stepsOfATransaction')]
    public function aTransactionWhoseConnectionIsLostIsReportedAndDoesNotRun(string $answered, string $lost): void
    {
        $connection = static::connection(self::params());
        $redis = new RedisKeyValueClient($connection, $this->name . ':', $this->closing($connection, after: $answered));
        $this->observer()->set('stock', '1');
        $redis->watch('stock');
        $this->observer()->set('stock', '0');

        try {
            $redis->transaction(new Command('SET', [new Key('stock'), '-1']), new Command('RPUSH', [new Key('shipments'), 'order-42']));
            self::fail('The transaction ran on another connection, without its WATCH.');
        } catch (ConnectionLostException $error) {
            self::assertSame($lost, $error->command);
        }

        self::assertSame(['0', 0], [$this->observer()->get('stock'), $this->observer()->lLen('shipments')]);
    }

    /** @return iterable<string, array{string, string}> the last command the server answers, and the one that finds the connection closed */
    public static function stepsOfATransaction(): iterable
    {
        yield 'before MULTI' => ['WATCH', 'MULTI'];
        yield 'before a queued command' => ['MULTI', 'SET'];
        yield 'before EXEC' => ['RPUSH', 'EXEC'];
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConnectionTheServerClosedIsReportedOnceAndThenReplaced(): void
    {
        $connection = static::connection(self::params());
        $redis = new RedisKeyValueClient($connection, $this->name . ':', $this->closing($connection, after: 'SET'));
        $redis->set('visits', '1');

        try {
            $redis->incr('visits');
            self::fail('The lost connection was hidden.');
        } catch (ConnectionLostException $error) {
            self::assertSame('INCR', $error->command);
        }

        self::assertSame(2, $redis->incr('visits'));
    }

    #[Test]
    public function pingFindsAConnectionThatIsGoneSoTheNextCommandRuns(): void
    {
        $connection = static::connection(self::params());
        $redis = new RedisKeyValueClient($connection, $this->name . ':', $this->closing($connection, after: 'SET'));
        $redis->set('visits', '1');

        self::assertFalse($redis->ping());
        self::assertSame(2, $redis->incr('visits'));
        self::assertTrue($redis->ping());
    }

    // ── The server and its clients ───────────────────────────────────────

    /** Has the server close the connection once it answered a command, as its `timeout`, a restart or a failover would. */
    private function closing(RedisConnection $connection, string $after): EventDispatcherInterface
    {
        $id = $connection->execute('CLIENT', ['ID']);
        self::assertIsInt($id);
        $kill = new Command('CLIENT', ['KILL', 'ID', $id]);

        return new class ($after, fn(): mixed => $this->observer()->execute($kill)) implements EventDispatcherInterface {
            public function __construct(private string $after, private readonly \Closure $close) {}

            #[\Override]
            public function dispatch(object $event): object
            {
                if ($event instanceof CommandExecuted && $event->command === $this->after) {
                    $this->after = '';
                    ($this->close)();
                }

                return $event;
            }
        };
    }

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

    protected static function params(int $database = 0, bool $persistent = false, ?string $username = null, #[\SensitiveParameter] string $password = '', string $name = ''): KeyValueConnectionParams
    {
        [$host, $port] = self::address() ?? self::fail('NOSQL_REDIS_HOST names no Redis server.');

        return new KeyValueConnectionParams(host: $host, port: $port, database: $database, username: $username, password: $password, persistent: $persistent, name: $name);
    }

    /** The pools of phpredis never lend a socket that is in use, so names only matter where they are off. */
    private static function withoutPools(\Closure $body): void
    {
        $pooled = (string) ini_set('redis.pconnect.pooling_enabled', '0');

        try {
            $body();
            gc_collect_cycles(); // a socket that closes after the next line would go to the pool
        } finally {
            ini_set('redis.pconnect.pooling_enabled', $pooled);
        }
    }

    /** @return array{string, int}|null */
    private static function address(): ?array
    {
        $server = (string) getenv('NOSQL_REDIS_HOST');
        $colon = strrpos($server, ':');

        return $colon === false ? null : [substr($server, 0, $colon), (int) substr($server, $colon + 1)];
    }
}
