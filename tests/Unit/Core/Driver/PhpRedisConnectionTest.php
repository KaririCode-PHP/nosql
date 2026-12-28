<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Driver;

use KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\Tests\Support\Trace;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use KaririCode\NoSql\ValueObject\SentinelConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Redis;
use RedisException;

#[CoversClass(PhpRedisConnection::class)]
#[RequiresPhpExtension('redis')]
final class PhpRedisConnectionTest extends TestCase
{
    /** @var list<Redis&MockObject> */
    private array $made = [];

    /** @var list<Redis> the doubles the connection has not asked for yet */
    private array $queue = [];

    // ── Opening ──────────────────────────────────────────────────────────

    #[Test]
    public function opensWithTheTimeoutsAndNoCredentialsWhenNoneAreSet(): void
    {
        $redis = $this->redis();
        $redis->expects(self::once())->method('connect')->with('cache.internal', 6380, 1.5, null, 0, 4.0)->willReturn(true);
        $redis->expects(self::never())->method('pconnect');
        $redis->expects(self::never())->method('rawcommand');
        $redis->expects(self::never())->method('auth');
        $redis->expects(self::never())->method('select');
        $options = [];
        $redis->method('setOption')->willReturnCallback(static function (int $option, mixed $value) use (&$options): bool {
            $options[$option] = $value;

            return true;
        });

        $connection = $this->connection(new KeyValueConnectionParams(host: 'cache.internal', port: 6380, timeout: 1.5, readTimeout: 4.0), $redis);
        $connection->connect();

        self::assertSame([], $this->queue, 'every double was used');
        self::assertSame([Redis::OPT_MAX_RETRIES => 0, Redis::OPT_NULL_MULTIBULK_AS_NULL => true], $options);
    }

    #[Test]
    public function authenticatesWithThePasswordAndSelectsTheDatabase(): void
    {
        $redis = $this->redis();
        $redis->method('connect')->willReturn(true);
        $redis->expects(self::once())->method('auth')->with('s3cret')->willReturn(true);
        $redis->expects(self::once())->method('select')->with(3)->willReturn(true);

        $this->connection(new KeyValueConnectionParams(database: 3, password: 's3cret'), $redis)->connect();
    }

    #[Test]
    public function authenticatesAnAclUserWithUsernameAndPassword(): void
    {
        $redis = $this->redis();
        $redis->method('connect')->willReturn(true);
        $redis->expects(self::once())->method('auth')->with(['app', 's3cret'])->willReturn(true);

        $this->connection(new KeyValueConnectionParams(username: 'app', password: 's3cret'), $redis)->connect();
    }

    #[Test]
    public function aPersistentConnectionIsResetBeforeItSignsIn(): void
    {
        $steps = [];
        $record = static function (string $step) use (&$steps): \Closure {
            return static function () use ($step, &$steps): true {
                $steps[] = $step;

                return true;
            };
        };
        $redis = $this->redis();
        $redis->expects(self::never())->method('connect');
        $redis->expects(self::once())->method('pconnect')->with('127.0.0.1', 6379, 2.0, 'kariricode-nosql:2:app', 0, 2.0)->willReturnCallback($record('pconnect'));
        $redis->expects(self::once())->method('rawcommand')->with('RESET')->willReturnCallback($record('RESET'));
        $redis->method('auth')->willReturnCallback($record('auth'));
        $redis->method('select')->willReturnCallback($record('select'));
        $redis->method('setOption')->willReturnCallback(static function (int $option) use (&$steps): bool {
            $steps[] = $option === Redis::OPT_MAX_RETRIES ? 'no retries' : 'nil arrays';

            return true;
        });

        $this->connection(new KeyValueConnectionParams(database: 2, username: 'app', password: 'x', persistent: true), $redis)->connect();

        self::assertSame(['pconnect', 'no retries', 'RESET', 'auth', 'select', 'nil arrays'], $steps, 'a socket that phpredis replaced on its own would not be reset');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPersistentConnectionToAServerThatRefusesResetFails(): void
    {
        $redis = $this->redis();
        $redis->method('pconnect')->with('127.0.0.1', 6379, 2.0, 'kariricode-nosql:0:', 0, 2.0)->willReturn(true);
        $redis->method('rawcommand')->willReturn(false);
        $redis->method('getLastError')->willReturn("ERR unknown command 'RESET', with args beginning with: ");
        $redis->expects(self::never())->method('auth');
        $redis->expects(self::once())->method('close')->willReturn(true);

        try {
            $this->connection(new KeyValueConnectionParams(password: 's3cret', persistent: true), $redis)->connect();
            self::fail('A socket that was not reset was used.');
        } catch (ConnectionFailedException $error) {
            $refusal = $error->getPrevious();
            self::assertSame('[NS_6200] Could not connect to the key-value store at "127.0.0.1:6379" through phpredis.', $error->getMessage());
            self::assertInstanceOf(CommandFailedException::class, $refusal);
            self::assertSame(['RESET', "ERR unknown command 'RESET', with args beginning with: "], [$refusal->command, $refusal->reply]);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedConnectionFailsWithTheEndpoint(): void
    {
        $redis = $this->redis();
        $redis->method('connect')->willReturn(false);

        $this->expectExceptionObject(ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: '127.0.0.1:6379'));

        $this->connection(new KeyValueConnectionParams(), $redis)->connect();
    }

    #[Test]
    #[Group('fail-closed')]
    public function rejectedCredentialsFailTheConnection(): void
    {
        $refused = new RedisException('WRONGPASS invalid username-password pair or user is disabled.');
        $redis = $this->redis();
        $redis->method('connect')->willReturn(true);
        $redis->method('auth')->willThrowException($refused);
        $redis->expects(self::never())->method('select');

        try {
            $this->connection(new KeyValueConnectionParams(database: 1, password: 'wrong'), $redis)->connect();
            self::fail('The connection opened.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionFailed, $error->errorCode);
            self::assertSame($refused, $error->getPrevious());
            self::assertStringNotContainsString('wrong', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefusedSignInKeepsThePasswordOutOfTheTrace(): void
    {
        foreach ([null, 'app'] as $username) {
            $redis = $this->redis();
            $redis->method('connect')->willReturn(true);
            $redis->method('auth')->willReturnCallback(static fn(): never => throw new RedisException('WRONGPASS invalid username-password pair or user is disabled.'));

            $failure = Trace::failureOf($this->connection(new KeyValueConnectionParams(username: $username, password: 's3cret'), $redis)->connect(...));
            $calls = Trace::ofPackage($failure);

            self::assertInstanceOf(ConnectionFailedException::class, $failure);
            self::assertStringContainsString($username ?? 'NULL', $calls, 'the trace holds the arguments');
            self::assertStringNotContainsString('s3cret', $calls);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAuthenticationThatReturnsFalseFailsTheConnection(): void
    {
        $redis = $this->redis();
        $redis->method('connect')->willReturn(true);
        $redis->method('auth')->willReturn(false);
        $redis->expects(self::never())->method('select');

        $this->expectExceptionObject(ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: '127.0.0.1:6379'));

        $this->connection(new KeyValueConnectionParams(database: 1, password: 'x'), $redis)->connect();
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDatabaseTheServerRejectsFailsTheConnection(): void
    {
        $redis = $this->redis();
        $redis->method('connect')->willReturn(true);
        $redis->method('select')->willReturn(false);

        $this->expectExceptionObject(ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: '127.0.0.1:6379'));

        $this->connection(new KeyValueConnectionParams(database: 99), $redis)->connect();
    }

    #[Test]
    public function anOpenConnectionIsKept(): void
    {
        $redis = $this->openRedis();
        $redis->method('isConnected')->willReturn(true);
        $connection = $this->connection(new KeyValueConnectionParams(), $redis);

        $connection->connect();
        $connection->connect();

        self::assertSame([], $this->queue, 'every double was used');
        self::assertTrue($connection->isConnected());
    }

    #[Test]
    public function aConnectionThatDroppedIsOpenedAgain(): void
    {
        $first = $this->openRedis();
        $first->method('isConnected')->willReturn(false);
        $second = $this->openRedis();
        $connection = $this->connection(new KeyValueConnectionParams(), $first, $second);

        $connection->connect();
        self::assertFalse($connection->isConnected());
        $connection->connect();

        self::assertSame([], $this->queue, 'every double was used');
    }

    #[Test]
    public function nothingIsOpenBeforeTheFirstUse(): void
    {
        $connection = $this->connection(new KeyValueConnectionParams());

        self::assertFalse($connection->isConnected());
        self::assertSame([], $this->made);
    }

    // ── Commands ─────────────────────────────────────────────────────────

    #[Test]
    public function sendsTheCommandAsGivenAndOpensOnFirstUse(): void
    {
        $redis = $this->openRedis();
        $redis->expects(self::once())->method('clearLastError')->willReturn(true);
        $redis->expects(self::once())->method('rawcommand')->with('SET', 'p:a', 'v', 'EX', '60')->willReturn(true);
        $redis->method('getLastError')->willReturn(null);

        self::assertTrue($this->connection(new KeyValueConnectionParams(), $redis)->execute('SET', ['p:a', 'v', 'EX', '60']));
    }

    #[Test]
    public function nilBecomesNullAtEveryDepth(): void
    {
        $redis = $this->openRedis();
        $redis->method('isConnected')->willReturn(true);
        $redis->method('rawcommand')->willReturnOnConsecutiveCalls(false, ['v', false, [false, 1]], [3 => 'a', 7 => 'b'], 0, '');
        $redis->method('getLastError')->willReturn(null);
        $connection = $this->connection(new KeyValueConnectionParams(), $redis);

        self::assertNull($connection->execute('GET', ['a']));
        self::assertSame(['v', null, [null, 1]], $connection->execute('MGET', ['a', 'b', 'c']));
        self::assertSame(['a', 'b'], $connection->execute('X', []));
        self::assertSame(0, $connection->execute('DEL', ['a']));
        self::assertSame('', $connection->execute('GET', ['e']));
    }

    #[Test]
    public function aNilArrayIsNull(): void
    {
        $redis = $this->openRedis();
        $redis->method('rawcommand')->willReturn(null);
        $redis->method('getLastError')->willReturn(null);

        self::assertNull($this->connection(new KeyValueConnectionParams(), $redis)->execute('BLPOP', ['l', '1']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aReplyThatIsNoRedisReplyIsReported(): void
    {
        $redis = $this->openRedis();
        $redis->method('rawcommand')->willReturn([1.5]);
        $redis->method('getLastError')->willReturn(null);

        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'X', expected: ReplyShape::RedisReply, reply: 1.5));

        $this->connection(new KeyValueConnectionParams(), $redis)->execute('X', []);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anErrorReplyThrowsInsteadOfFalse(): void
    {
        $redis = $this->openRedis();
        $redis->method('rawcommand')->willReturn(false);
        $redis->method('getLastError')->willReturn('ERR value is not an integer or out of range');

        try {
            $this->connection(new KeyValueConnectionParams(), $redis)->execute('INCR', ['a']);
            self::fail('The error was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame('INCR', $error->command);
            self::assertSame('ERR value is not an integer or out of range', $error->reply);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function anErrorInsideExecThrows(): void
    {
        $redis = $this->openRedis();
        $redis->method('rawcommand')->willReturn([true, false]);
        $redis->method('getLastError')->willReturn('ERR value is not an integer or out of range');

        try {
            $this->connection(new KeyValueConnectionParams(), $redis)->execute('EXEC', []);
            self::fail('The error inside EXEC was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame(['EXEC', 'ERR value is not an integer or out of range'], [$error->command, $error->reply]);
        }
    }

    #[Test]
    public function anErrorPhpredisThrowsOnAHealthyConnectionIsAnErrorReply(): void
    {
        $redis = $this->openRedis();
        $redis->method('rawcommand')->willThrowException(new RedisException('Lua error'));
        $redis->method('isConnected')->willReturn(true);
        $redis->method('getLastError')->willReturn('boom');
        $connection = $this->connection(new KeyValueConnectionParams(), $redis);

        try {
            $connection->execute('EVAL', ['return {err="boom"}', '0']);
            self::fail('The error reply was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame(['EVAL', 'boom'], [$error->command, $error->reply], 'the server\'s text, not the exception\'s');
            self::assertSame('[NS_6260] EVAL failed: the server answered with an error reply.', $error->getMessage());
        }
    }

    #[Test]
    public function theExceptionMessageStandsInForAMissingLastError(): void
    {
        $redis = $this->openRedis();
        $redis->method('rawcommand')->willThrowException(new RedisException('NOAUTH Authentication required.'));
        $redis->method('isConnected')->willReturn(true);
        $redis->method('getLastError')->willReturn(null);

        try {
            $this->connection(new KeyValueConnectionParams(), $redis)->execute('GET', ['a']);
            self::fail('The error reply was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame(['GET', 'NOAUTH Authentication required.'], [$error->command, $error->reply]);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBrokenConnectionIsLostAndOpenedAgainOnTheNextCommand(): void
    {
        $broken = new RedisException('read error on connection');
        $first = $this->openRedis();
        $first->method('rawcommand')->willThrowException($broken);
        $first->method('isConnected')->willReturn(false);
        $second = $this->openRedis();
        $second->method('rawcommand')->willReturn('v');
        $second->method('getLastError')->willReturn(null);
        $connection = $this->connection(new KeyValueConnectionParams(), $first, $second);

        try {
            $connection->execute('GET', ['a']);
            self::fail('The broken connection was hidden.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionLost, $error->errorCode);
            self::assertSame($broken, $error->getPrevious());
            self::assertStringContainsString('while GET ran', $error->getMessage());
        }

        self::assertSame('v', $connection->execute('GET', ['a']));
        self::assertSame([], $this->queue, 'every double was used');
    }

    #[Test]
    public function pingIsTrueForAStatusAndFalseOnAnyFailure(): void
    {
        $redis = $this->openRedis();
        $redis->method('isConnected')->willReturn(true);
        $redis->method('rawcommand')->willReturnOnConsecutiveCalls(true, false, 'PONG');
        $redis->method('getLastError')->willReturnOnConsecutiveCalls(null, 'NOAUTH Authentication required.', null);
        $connection = $this->connection(new KeyValueConnectionParams(), $redis);

        self::assertTrue($connection->ping());
        self::assertFalse($connection->ping());
        self::assertFalse($connection->ping());
    }

    #[Test]
    public function pingIsFalseWhenTheStoreCannotBeReached(): void
    {
        $redis = $this->redis();
        $redis->method('connect')->willThrowException(new RedisException('Connection refused'));

        self::assertFalse($this->connection(new KeyValueConnectionParams(), $redis)->ping());
    }

    // ── Closing ──────────────────────────────────────────────────────────

    #[Test]
    public function disconnectClosesTheSocketAndForgetsIt(): void
    {
        $redis = $this->openRedis();
        $redis->expects(self::once())->method('close')->willReturn(true);
        $redis->method('isConnected')->willReturn(true);
        $connection = $this->connection(new KeyValueConnectionParams(), $redis);

        $connection->connect();
        $connection->disconnect();

        self::assertFalse($connection->isConnected());
    }

    #[Test]
    public function disconnectIgnoresASocketThatIsAlreadyGone(): void
    {
        $redis = $this->openRedis();
        $redis->method('close')->willThrowException(new RedisException('Connection lost'));
        $connection = $this->connection(new KeyValueConnectionParams(), $redis);

        $connection->connect();
        $connection->disconnect();
        $connection->disconnect();

        self::assertFalse($connection->isConnected());
    }

    // ── Sentinel ─────────────────────────────────────────────────────────

    #[Test]
    public function asksEachSentinelInTurnAndConnectsToTheMaster(): void
    {
        $down = $this->redis();
        $down->expects(self::once())->method('connect')->with('10.0.0.1', 26379, 2.0, null, 0, 2.0)->willThrowException(new RedisException('Connection refused'));
        $down->expects(self::once())->method('close')->willReturn(true);
        $up = $this->redis();
        $up->expects(self::once())->method('connect')->with('10.0.0.2', 26380, 2.0, null, 0, 2.0)->willReturn(true);
        $up->expects(self::once())->method('auth')->with(['sentinel-user', 'sentinel-pw'])->willReturn(true);
        $up->expects(self::once())->method('rawcommand')->with('SENTINEL', 'get-master-addr-by-name', 'mymaster')->willReturn(['10.0.0.9', '6390']);
        $up->expects(self::once())->method('close')->willReturn(true);
        $master = $this->redis();
        $master->expects(self::once())->method('connect')->with('10.0.0.9', 6390, 2.0, null, 0, 2.0)->willReturn(true);
        $master->expects(self::once())->method('auth')->with('master-pw')->willReturn(true);
        $master->method('setOption')->willReturn(true);

        $sentinel = new SentinelConfig(['10.0.0.1:26379', '10.0.0.2:26380'], 'mymaster', 'sentinel-user', 'sentinel-pw');
        $this->connection(new KeyValueConnectionParams(password: 'master-pw', sentinel: $sentinel), $down, $up, $master)->connect();

        self::assertSame([], $this->queue, 'every double was used');
    }

    #[Test]
    public function aSentinelWithoutPasswordIsAskedWithoutAuthenticating(): void
    {
        $sentinel = $this->redis();
        $sentinel->method('connect')->willReturn(true);
        $sentinel->expects(self::never())->method('auth');
        $sentinel->method('rawcommand')->willReturn(['10.0.0.9', '6390']);
        $master = $this->openRedis();

        $this->connection(new KeyValueConnectionParams(sentinel: new SentinelConfig(['s1:26379'], 'mymaster')), $sentinel, $master)->connect();

        self::assertSame([], $this->queue, 'every double was used');
    }

    #[Test]
    public function sentinelsThatCannotAnswerAreSkipped(): void
    {
        $refusing = $this->redis();
        $refusing->method('connect')->willReturn(false);
        $refusing->expects(self::never())->method('rawcommand');
        $unknowing = $this->redis();
        $unknowing->method('connect')->willReturn(true);
        $unknowing->method('auth')->willReturn(true);
        $unknowing->method('rawcommand')->willReturn(false);
        $garbled = $this->redis();
        $garbled->method('connect')->willReturn(true);
        $garbled->method('auth')->willReturn(true);
        $garbled->method('rawcommand')->willReturn(['10.0.0.9', 'port']);
        $rejecting = $this->redis();
        $rejecting->method('connect')->willReturn(true);
        $rejecting->method('auth')->willReturn(false);
        $rejecting->expects(self::never())->method('rawcommand');
        $answering = $this->redis();
        $answering->method('connect')->willReturn(true);
        $answering->method('auth')->willReturn(true);
        $answering->method('rawcommand')->willReturn(['10.0.0.9', '6390']);
        $master = $this->openRedis();

        $sentinel = new SentinelConfig(['s1:1', 's2:2', 's3:3', 's4:4', 's5:5'], 'mymaster', password: 'x');
        $this->connection(new KeyValueConnectionParams(sentinel: $sentinel), $refusing, $unknowing, $garbled, $rejecting, $answering, $master)->connect();

        self::assertSame([], $this->queue, 'every double was used');
    }

    #[Test]
    #[Group('fail-closed')]
    public function noMasterIsReportedWithTheLastSentinelFailure(): void
    {
        $refused = new RedisException('Connection refused');
        $first = $this->redis();
        $first->method('connect')->willReturn(true);
        $first->method('rawcommand')->willReturn(null);
        $second = $this->redis();
        $second->method('connect')->willThrowException($refused);

        try {
            $this->connection(new KeyValueConnectionParams(sentinel: new SentinelConfig(['s1:1', 's2:2'], 'mymaster')), $first, $second)->connect();
            self::fail('A master was made up.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::MasterNotResolved, $error->errorCode);
            self::assertSame('[NS_6202] None of the 2 Sentinels named a master for "mymaster".', $error->getMessage());
            self::assertSame($refused, $error->getPrevious());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMasterThatCannotBeReachedReportsItsAddress(): void
    {
        $sentinel = $this->redis();
        $sentinel->method('connect')->willReturn(true);
        $sentinel->method('rawcommand')->willReturn(['10.0.0.9', '6390']);
        $master = $this->redis();
        $master->method('connect')->willThrowException(new RedisException('Connection refused'));

        $this->expectExceptionObject(ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: '10.0.0.9:6390'));

        $this->connection(new KeyValueConnectionParams(sentinel: new SentinelConfig(['s1:1'], 'mymaster')), $sentinel, $master)->connect();
    }

    // ── Doubles ──────────────────────────────────────────────────────────

    private function connection(KeyValueConnectionParams $params, Redis ...$redis): PhpRedisConnection
    {
        $this->queue = array_values($redis);

        return new PhpRedisConnection($params, fn(): Redis => array_shift($this->queue) ?? throw new \LogicException('No more Redis doubles.'));
    }

    /** @return Redis&MockObject */
    private function redis(): Redis
    {
        $redis = $this->createMock(Redis::class);
        $this->made[] = $redis;

        return $redis;
    }

    /** A double whose connect() succeeds; the test scripts the rest. */
    private function openRedis(): Redis&MockObject
    {
        $redis = $this->redis();
        $redis->method('connect')->willReturn(true);
        $redis->method('setOption')->willReturn(true);

        return $redis;
    }
}
