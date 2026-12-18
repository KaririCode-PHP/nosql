<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration;

use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Core\KeyValue\Key;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\TransactionException;
use KaririCode\NoSql\Tests\Support\RecordingDispatcher;
use KaririCode\NoSql\Tests\Support\ScriptedPredisNode;
use KaririCode\NoSql\ValueObject\Consumer;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use KaririCode\NoSql\ValueObject\StreamReadOptions;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Predis\Connection\ConnectionException as PredisConnectionException;
use Predis\Response\Error;
use Predis\Response\Status;

/**
 * The client, PredisConnection and a real Predis\Client, down to a node
 * connection that answers as Predis's protocol handler does: what Predis
 * itself makes of statuses, error responses and EXEC replies is part of
 * what runs.
 */
#[CoversNothing]
final class PredisStackTest extends TestCase
{
    /** @var list<ScriptedPredisNode> */
    private array $nodes = [];

    #[Test]
    public function commandsGoOutPrefixedAndRepliesComeBackTyped(): void
    {
        $node = new ScriptedPredisNode(new Status('OK'), 'hello', 7, ['v', null], ['f', 'v'], '1.5', ['0', ['shop:a', 'shop:b']]);
        $redis = $this->client([$node], prefix: 'shop:');

        $redis->set('greeting', 'hello', ttl: 60);

        self::assertSame('hello', $redis->get('greeting'));
        self::assertSame(7, $redis->incrBy('visits', 7));
        self::assertSame(['v', null], $redis->mget('a', 'b'));
        self::assertSame(['f' => 'v'], $redis->hGetAll('h'));
        self::assertSame(1.5, $redis->zScore('ranking', 'ana'));
        self::assertSame(['a', 'b'], iterator_to_array($redis->scan()));
        self::assertSame([
            'SET shop:greeting hello EX 60', 'GET shop:greeting', 'INCRBY shop:visits 7', 'MGET shop:a shop:b',
            'HGETALL shop:h', 'ZSCORE shop:ranking ana', 'SCAN 0 MATCH shop:* COUNT 100',
        ], $node->lines());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anErrorResponseReachesTheCallerAsACodedException(): void
    {
        $redis = $this->client([new ScriptedPredisNode(new Error('WRONGTYPE Operation against a key holding the wrong kind of value'))]);

        try {
            $redis->incr('name');
            self::fail('The error was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame(NoSqlCode::CommandFailed, $error->errorCode);
            self::assertSame('WRONGTYPE Operation against a key holding the wrong kind of value', $error->reply);
        }
    }

    #[Test]
    public function aTransactionRunsAndReturnsEachReply(): void
    {
        $node = new ScriptedPredisNode(new Status('OK'), new Status('QUEUED'), new Status('QUEUED'), [new Status('OK'), 2]);

        $replies = $this->client([$node], prefix: 'p:')->transaction(
            new Command('SET', [new Key('n'), '1']),
            new Command('INCR', [new Key('n')]),
        );

        self::assertSame([true, 2], $replies);
        self::assertSame(['MULTI', 'SET p:n 1', 'INCR p:n', 'EXEC'], $node->lines());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCommandThatFailsInsideExecFailsTheTransaction(): void
    {
        $node = new ScriptedPredisNode(new Status('OK'), new Status('QUEUED'), new Status('QUEUED'), [new Status('OK'), new Error('ERR value is not an integer or out of range')]);

        try {
            $this->client([$node])->transaction(new Command('SET', [new Key('n'), 'x']), new Command('INCR', [new Key('n')]));
            self::fail('The failure was hidden.');
        } catch (TransactionException $error) {
            self::assertSame(NoSqlCode::TransactionFailed, $error->errorCode);
            self::assertInstanceOf(CommandFailedException::class, $error->getPrevious());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWatchedKeyThatChangedAbortsTheTransaction(): void
    {
        $node = new ScriptedPredisNode(new Status('OK'), new Status('OK'), new Status('QUEUED'), null);
        $redis = $this->client([$node]);

        $redis->watch('stock');

        try {
            $redis->transaction(new Command('DECR', [new Key('stock')]));
            self::fail('The abort was hidden.');
        } catch (TransactionException $error) {
            self::assertSame(NoSqlCode::TransactionAborted, $error->errorCode);
        }

        self::assertSame(['WATCH stock', 'MULTI', 'DECR stock', 'EXEC'], $node->lines());
    }

    #[Test]
    public function aConsumerGroupWorksThroughTheWholeStack(): void
    {
        $node = new ScriptedPredisNode(
            new Error('BUSYGROUP Consumer Group name already exists'),
            [['q:orders', [['1-0', ['id', '42']], ['2-0', null]]]],
            2,
        );
        $redis = $this->client([$node], prefix: 'q:');

        self::assertFalse($redis->xGroupCreate('orders', 'billing', '0', mkStream: true));
        $entries = $redis->xReadGroup(new Consumer('billing', 'worker-1'), ['orders' => '>'], new StreamReadOptions(count: 10));
        self::assertSame(['orders' => ['1-0' => ['id' => '42'], '2-0' => []]], $entries);
        self::assertSame(2, $redis->xAck('orders', 'billing', ...array_keys($entries['orders'])));
        self::assertSame([
            'XGROUP CREATE q:orders billing 0 MKSTREAM',
            'XREADGROUP GROUP billing worker-1 COUNT 10 STREAMS q:orders >',
            'XACK q:orders billing 1-0 2-0',
        ], $node->lines());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBrokenConnectionIsReportedAndTheNextCommandOpensANewOne(): void
    {
        $broken = new ScriptedPredisNode(new PredisConnectionException(new ScriptedPredisNode(), 'Error while reading line from the server.'));
        $fresh = new ScriptedPredisNode('v');
        $redis = $this->client([$broken, $fresh]);

        try {
            $redis->get('a');
            self::fail('The broken connection was hidden.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionLost, $error->errorCode);
        }

        self::assertSame('v', $redis->get('a'));
        self::assertSame([], $this->nodes);
    }

    #[Test]
    public function eventsReportEveryCommandOfTheStack(): void
    {
        $events = new RecordingDispatcher();
        $redis = $this->client([new ScriptedPredisNode(new Status('PONG'), new Error('ERR unknown command'))], events: $events);

        self::assertTrue($redis->ping());

        try {
            $redis->execute(new Command('NOSUCH'));
        } catch (CommandFailedException) {
        }

        self::assertCount(2, $events->events);
        self::assertInstanceOf(CommandExecuted::class, $events->events[0]);
        self::assertInstanceOf(CommandFailed::class, $events->events[1]);
        self::assertSame('NOSUCH', $events->events[1]->command);
    }

    #[Test]
    public function theRegistryHandsOutTheConnectionAndChecksItsHealth(): void
    {
        $this->nodes = [new ScriptedPredisNode(new Status('PONG'), 'v')];
        $connections = new ConnectionRegistry(['cache' => $this->connection()]);

        self::assertSame(['cache' => true], $connections->healthCheck());
        self::assertSame('v', (new RedisKeyValueClient($connections->keyValue('cache')))->get('a'));

        $connections->disconnectAll();
        self::assertFalse($connections->get('cache')->isConnected());
    }

    // ── Stack ────────────────────────────────────────────────────────────

    /** @param list<ScriptedPredisNode> $nodes the node of each Predis client the connection opens, in order */
    private function client(array $nodes, string $prefix = '', ?RecordingDispatcher $events = null): RedisKeyValueClient
    {
        $this->nodes = $nodes;

        return new RedisKeyValueClient($this->connection(), prefix: $prefix, events: $events);
    }

    private function connection(): PredisConnection
    {
        return new PredisConnection(
            new KeyValueConnectionParams(),
            fn(array $parameters): Client => new Client(array_shift($this->nodes) ?? throw new \LogicException('No more nodes.')),
        );
    }
}
