<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\KeyValue;

use Closure;
use KaririCode\NoSql\Core\KeyValue\Command;
use KaririCode\NoSql\Core\KeyValue\Key;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\ConnectionLostException;
use KaririCode\NoSql\Exception\InvalidOptionException;
use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\TransactionException;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Tests\Support\RecordingConnection;
use KaririCode\NoSql\Tests\Support\RecordingDispatcher;
use KaririCode\NoSql\ValueObject\Consumer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use RuntimeException;
use Throwable;

#[CoversClass(RedisKeyValueClient::class)]
#[CoversClass(CommandExecuted::class)]
#[CoversClass(CommandFailed::class)]
final class RedisKeyValueClientTest extends TestCase
{
    // ── Prefix ───────────────────────────────────────────────────────────

    #[Test]
    public function aClientWithoutPrefixSendsKeysAsGiven(): void
    {
        $connection = new RecordingConnection('v');

        (new RedisKeyValueClient($connection))->get('a');

        self::assertSame(['GET a'], $connection->lines());
    }

    #[Test]
    public function aPrefixOfTwoHundredFiftySixBytesIsAccepted(): void
    {
        $connection = new RecordingConnection(null);

        (new RedisKeyValueClient($connection, prefix: str_repeat('é', 128)))->get('a');

        self::assertSame(['GET ' . str_repeat('é', 128) . 'a'], $connection->lines());
    }

    #[Test]
    #[DataProvider('malformedPrefixes')]
    public function aPrefixThatCannotNameKeysSafelyIsRefused(string $prefix): void
    {
        $this->expectExceptionObject(InvalidOptionException::keyPrefix());

        new RedisKeyValueClient(new RecordingConnection(), prefix: $prefix);
    }

    /** @return iterable<string, array{string}> */
    public static function malformedPrefixes(): iterable
    {
        yield 'a space' => ['tenant a:'];
        yield 'a newline' => ["tenant:\n"];
        yield 'a NUL byte' => ["a\0b"];
        yield 'DEL' => ["a\x7F"];
        yield 'more than 256 bytes' => [str_repeat('x', 257)];
    }

    // ── Arguments ────────────────────────────────────────────────────────

    /** @param Closure(RedisKeyValueClient): mixed $call */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('invalidArguments')]
    public function anInvalidArgumentFailsBeforeAnythingIsSent(Closure $call, string $message): void
    {
        $connection = new RecordingConnection();

        try {
            $call(new RedisKeyValueClient($connection, prefix: 'p:'));
            self::fail('The call was accepted.');
        } catch (ArgumentException $error) {
            self::assertSame(NoSqlCode::InvalidArgument, $error->errorCode);
            self::assertSame('[NS_6264] ' . $message, $error->getMessage());
        }

        self::assertSame([], $connection->sent);
    }

    /** @return iterable<string, array{Closure(RedisKeyValueClient): mixed, string}> */
    public static function invalidArguments(): iterable
    {
        $noKey = 'at least one key is required.';

        yield 'DEL of nothing' => [static fn(RedisKeyValueClient $r): int => $r->del(), "DEL: {$noKey}"];
        yield 'EXISTS of nothing' => [static fn(RedisKeyValueClient $r): int => $r->exists(), "EXISTS: {$noKey}"];
        yield 'SCAN by zero' => [static fn(RedisKeyValueClient $r): iterable => $r->scan('*', 0), 'SCAN: the count must be at least 1.'];
        yield 'SET for no time' => [static fn(RedisKeyValueClient $r): null => $r->set('a', 'v', ttl: 0), 'SET: the TTL must be at least 1 second.'];
        yield 'SET NX for negative time' => [static fn(RedisKeyValueClient $r): bool => $r->setNx('a', 'v', ttl: -5), 'SET: the TTL must be at least 1 second.'];
        yield 'MGET of nothing' => [static fn(RedisKeyValueClient $r): array => $r->mget(), "MGET: {$noKey}"];
        yield 'MSET of nothing' => [static fn(RedisKeyValueClient $r): null => $r->mset([]), 'MSET: at least one pair is required.'];
        yield 'SETRANGE before the start' => [static fn(RedisKeyValueClient $r): int => $r->setRange('a', -1, 'x'), 'SETRANGE: the offset must not be negative.'];
        yield 'HSET of nothing' => [static fn(RedisKeyValueClient $r): int => $r->hMSet('h', []), 'HSET: at least one pair is required.'];
        yield 'HMGET of nothing' => [static fn(RedisKeyValueClient $r): array => $r->hMGet('h'), 'HMGET: at least one field is required.'];
        yield 'HDEL of nothing' => [static fn(RedisKeyValueClient $r): int => $r->hDel('h'), 'HDEL: at least one field is required.'];
        yield 'HEXPIRE of nothing' => [static fn(RedisKeyValueClient $r): array => $r->hExpire('h', 5), 'HEXPIRE: at least one field is required.'];
        yield 'HTTL of nothing' => [static fn(RedisKeyValueClient $r): array => $r->hTtl('h'), 'HTTL: at least one field is required.'];
        yield 'HSCAN by zero' => [static fn(RedisKeyValueClient $r): iterable => $r->hScan('h', count: 0), 'HSCAN: the count must be at least 1.'];
        yield 'LPUSH of nothing' => [static fn(RedisKeyValueClient $r): int => $r->lPush('l'), 'LPUSH: at least one value is required.'];
        yield 'RPUSH of nothing' => [static fn(RedisKeyValueClient $r): int => $r->rPush('l'), 'RPUSH: at least one value is required.'];
        yield 'BLPOP of no list' => [static fn(RedisKeyValueClient $r): ?array => $r->blPop([], 1.0), "BLPOP: {$noKey}"];
        yield 'BLPOP for negative time' => [static fn(RedisKeyValueClient $r): ?array => $r->blPop(['l'], -0.1), 'BLPOP: the timeout must be 0 or more seconds.'];
        yield 'BRPOP for an infinite time' => [static fn(RedisKeyValueClient $r): ?array => $r->brPop(['l'], INF), 'BRPOP: the timeout must be 0 or more seconds.'];
        yield 'BRPOP for NaN seconds' => [static fn(RedisKeyValueClient $r): ?array => $r->brPop(['l'], NAN), 'BRPOP: the timeout must be 0 or more seconds.'];
        yield 'SADD of nothing' => [static fn(RedisKeyValueClient $r): int => $r->sAdd('s'), 'SADD: at least one member is required.'];
        yield 'SREM of nothing' => [static fn(RedisKeyValueClient $r): int => $r->sRem('s'), 'SREM: at least one member is required.'];
        yield 'SDIFF of nothing' => [static fn(RedisKeyValueClient $r): array => $r->sDiff(), "SDIFF: {$noKey}"];
        yield 'SINTER of nothing' => [static fn(RedisKeyValueClient $r): array => $r->sInter(), "SINTER: {$noKey}"];
        yield 'SUNION of nothing' => [static fn(RedisKeyValueClient $r): array => $r->sUnion(), "SUNION: {$noKey}"];
        yield 'SPOP of none' => [static fn(RedisKeyValueClient $r): array => $r->sPop('s', 0), 'SPOP: the count must be at least 1.'];
        yield 'SSCAN by zero' => [static fn(RedisKeyValueClient $r): iterable => $r->sScan('s', count: 0), 'SSCAN: the count must be at least 1.'];
        yield 'ZADD of nothing' => [static fn(RedisKeyValueClient $r): int => $r->zAdd('z', []), 'ZADD: at least one member is required.'];
        yield 'ZADD of NaN' => [static fn(RedisKeyValueClient $r): int => $r->zAdd('z', ['a' => NAN]), 'ZADD: NaN is not a number Redis accepts.'];
        yield 'ZREM of nothing' => [static fn(RedisKeyValueClient $r): int => $r->zRem('z'), 'ZREM: at least one member is required.'];
        yield 'ZINCRBY of NaN' => [static fn(RedisKeyValueClient $r): float => $r->zIncrBy('z', NAN, 'a'), 'ZINCRBY: NaN is not a number Redis accepts.'];
        yield 'ZCOUNT from a word' => [static fn(RedisKeyValueClient $r): int => $r->zCount('z', 'low', '+inf'), 'ZCOUNT: a score bound is -inf, +inf or a number, with "(" before it to exclude it.'];
        yield 'ZCOUNT to a padded number' => [static fn(RedisKeyValueClient $r): int => $r->zCount('z', '0', "1\n"), 'ZCOUNT: a score bound is -inf, +inf or a number, with "(" before it to exclude it.'];
        yield 'ZRANGEBYSCORE between words' => [static fn(RedisKeyValueClient $r): array => $r->zRangeByScore('z', '1', 'max'), 'ZRANGEBYSCORE: a score bound is -inf, +inf or a number, with "(" before it to exclude it.'];
        yield 'ZREVRANGEBYSCORE from a word' => [static fn(RedisKeyValueClient $r): array => $r->zRevRangeByScore('z', 'top', '0'), 'ZREVRANGEBYSCORE: a score bound is -inf, +inf or a number, with "(" before it to exclude it.'];
        yield 'ZPOPMIN of none' => [static fn(RedisKeyValueClient $r): array => $r->zPopMin('z', 0), 'ZPOPMIN: the count must be at least 1.'];
        yield 'ZPOPMAX of none' => [static fn(RedisKeyValueClient $r): array => $r->zPopMax('z', 0), 'ZPOPMAX: the count must be at least 1.'];
        yield 'ZUNIONSTORE of no set' => [static fn(RedisKeyValueClient $r): int => $r->zUnionStore('d', []), "ZUNIONSTORE: {$noKey}"];
        yield 'ZUNIONSTORE with weights missing' => [static fn(RedisKeyValueClient $r): int => $r->zUnionStore('d', ['a', 'b'], [1]), 'ZUNIONSTORE: give one weight per source key.'];
        yield 'ZINTERSTORE with weights left over' => [static fn(RedisKeyValueClient $r): int => $r->zInterStore('d', ['a'], [1, 2]), 'ZINTERSTORE: give one weight per source key.'];
        yield 'ZSCAN by zero' => [static fn(RedisKeyValueClient $r): iterable => $r->zScan('z', count: 0), 'ZSCAN: the count must be at least 1.'];
        yield 'XADD of no field' => [static fn(RedisKeyValueClient $r): string => $r->xAdd('s', []), 'XADD: at least one pair is required.'];
        yield 'XRANGE by zero' => [static fn(RedisKeyValueClient $r): array => $r->xRange('s', count: 0), 'XRANGE: the count must be at least 1.'];
        yield 'XREVRANGE by zero' => [static fn(RedisKeyValueClient $r): array => $r->xRevRange('s', count: 0), 'XREVRANGE: the count must be at least 1.'];
        yield 'XREAD of no stream' => [static fn(RedisKeyValueClient $r): array => $r->xRead([]), 'XREAD: at least one stream is required.'];
        yield 'XREAD by zero' => [static fn(RedisKeyValueClient $r): array => $r->xRead(['s' => '0'], count: 0), 'XREAD: the count must be at least 1.'];
        yield 'XREAD blocking for negative time' => [static fn(RedisKeyValueClient $r): array => $r->xRead(['s' => '0'], blockMs: -1), 'XREAD: the time to block must not be negative.'];
        yield 'XREADGROUP of no stream' => [static fn(RedisKeyValueClient $r): array => $r->xReadGroup(new Consumer('g', 'c'), []), 'XREADGROUP: at least one stream is required.'];
        yield 'XACK of nothing' => [static fn(RedisKeyValueClient $r): int => $r->xAck('s', 'g'), 'XACK: at least one id is required.'];
        yield 'XCLAIM of nothing' => [static fn(RedisKeyValueClient $r): array => $r->xClaim('s', new Consumer('g', 'c'), 0), 'XCLAIM: at least one id is required.'];
        yield 'XCLAIM idle for negative time' => [static fn(RedisKeyValueClient $r): array => $r->xClaim('s', new Consumer('g', 'c'), -1, '1-0'), 'XCLAIM: the minimum idle time must not be negative.'];
        yield 'EVALSHA of a source' => [static fn(RedisKeyValueClient $r): mixed => $r->evalSha('return 1'), 'EVALSHA: the script id must be a SHA1 of 40 hexadecimal digits.'];
        yield 'EVALSHA of 41 digits' => [static fn(RedisKeyValueClient $r): mixed => $r->evalSha(str_repeat('a', 41)), 'EVALSHA: the script id must be a SHA1 of 40 hexadecimal digits.'];
        yield 'EVALSHA of a SHA1 and a newline' => [static fn(RedisKeyValueClient $r): mixed => $r->evalSha(str_repeat('a', 40) . "\n"), 'EVALSHA: the script id must be a SHA1 of 40 hexadecimal digits.'];
        yield 'EVAL with NaN' => [static fn(RedisKeyValueClient $r): mixed => $r->eval('return 1', [], [NAN]), 'EVAL: NaN is not a number Redis accepts.'];
        yield 'SCRIPT EXISTS of nothing' => [static fn(RedisKeyValueClient $r): array => $r->scriptExists(), 'SCRIPT EXISTS: at least one SHA1 is required.'];
        yield 'INFO of a section with a space' => [static fn(RedisKeyValueClient $r): array => $r->info('server stats'), 'INFO: the section name must hold only letters, digits and "_".'];
        yield 'INFO of an empty section' => [static fn(RedisKeyValueClient $r): array => $r->info(''), 'INFO: the section name must hold only letters, digits and "_".'];
        yield 'WATCH of nothing' => [static fn(RedisKeyValueClient $r): null => $r->watch(), "WATCH: {$noKey}"];
        yield 'a transaction of nothing' => [static fn(RedisKeyValueClient $r): array => $r->transaction(), 'MULTI: a transaction needs at least one command.'];
    }

    #[Test]
    public function scoreBoundsInEveryRedisFormAreAccepted(): void
    {
        $connection = new RecordingConnection(1, 1, 1, 1, 1, 1);
        $redis = new RedisKeyValueClient($connection);

        foreach ([['-inf', '+inf'], ['(1', 'inf'], ['-1.5', '(.5'], ['1E3', '+2e-3'], ['(-INF', '7.'], ['0', '-0']] as [$min, $max]) {
            $redis->zCount('z', $min, $max);
        }

        self::assertSame(['ZCOUNT z -inf +inf', 'ZCOUNT z (1 inf', 'ZCOUNT z -1.5 (.5', 'ZCOUNT z 1E3 +2e-3', 'ZCOUNT z (-INF 7.', 'ZCOUNT z 0 -0'], $connection->lines());
    }

    #[Test]
    public function variadicArgumentsPassedByNameAreSentInOrder(): void
    {
        $connection = new RecordingConnection(1, 2);
        $redis = new RedisKeyValueClient($connection);

        $redis->del(...['first' => 'a', 'second' => 'b']);
        $redis->sAdd('s', ...['first' => 'x', 'second' => 'y']);

        self::assertSame(['DEL a b', 'SADD s x y'], $connection->lines());
    }

    #[Test]
    public function theScansOfAKeyPageByAHundredByDefault(): void
    {
        $connection = new RecordingConnection(['0', []], ['0', []]);
        $redis = new RedisKeyValueClient($connection);

        iterator_to_array($redis->hScan('h'));
        iterator_to_array($redis->zScan('z'));

        self::assertSame(['HSCAN h 0 MATCH * COUNT 100', 'ZSCAN z 0 MATCH * COUNT 100'], $connection->lines());
    }

    // ── Replies ──────────────────────────────────────────────────────────

    #[Test]
    #[Group('fail-closed')]
    public function aReplyOfTheWrongShapeIsReportedAndNotCast(): void
    {
        $redis = new RedisKeyValueClient(new RecordingConnection(['1'], 'abc', null, 'QUEUED'));

        foreach ([
            static fn(): int => $redis->incr('a'),
            static fn(): float => $redis->incrByFloat('a', 1.0),
            static fn(): int => $redis->strlen('a'),
            static fn(): bool => $redis->setNx('a', 'v'),
        ] as $call) {
            try {
                $call();
                self::fail('The reply was accepted.');
            } catch (UnexpectedReplyException $error) {
                self::assertSame(NoSqlCode::UnexpectedReply, $error->errorCode);
            }
        }
    }

    #[Test]
    public function setNxRefusesAStatusOtherThanOk(): void
    {
        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'SET', expected: ReplyShape::StatusOk, reply: 'QUEUED'));

        (new RedisKeyValueClient(new RecordingConnection('QUEUED')))->setNx('a', 'v');
    }

    #[Test]
    public function hMGetRefusesAReplyWithAValueMissing(): void
    {
        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'HMGET', expected: ReplyShape::OneValuePerField, reply: ['v']));

        (new RedisKeyValueClient(new RecordingConnection(['v'])))->hMGet('h', 'f', 'g');
    }

    #[Test]
    public function aBlockingPopRefusesAReplyThatIsNotAKeyAndAnElement(): void
    {
        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'BLPOP', expected: ReplyShape::KeyAndElement, reply: ['l']));

        (new RedisKeyValueClient(new RecordingConnection(['l'])))->blPop(['l'], 1.0);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aKeyOutsideThePrefixInAReplyIsReported(): void
    {
        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'BRPOP', expected: ReplyShape::KeyUnderPrefix, reply: 'other:l'));

        (new RedisKeyValueClient(new RecordingConnection(['other:l', 'x']), prefix: 'p:'))->brPop(['l'], 1.0);
    }

    #[Test]
    public function streamsReadFromOutsideThePrefixAreReported(): void
    {
        $this->expectException(UnexpectedReplyException::class);

        (new RedisKeyValueClient(new RecordingConnection([['other:s', []]]), prefix: 'p:'))->xRead(['s' => '0']);
    }

    #[Test]
    public function scriptLoadRefusesAnIdThatIsNotASha1(): void
    {
        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'SCRIPT LOAD', expected: ReplyShape::ScriptSha1, reply: str_repeat('A', 40)));

        (new RedisKeyValueClient(new RecordingConnection(str_repeat('A', 40))))->scriptLoad('return 1');
    }

    #[Test]
    public function scriptExistsRefusesAFlagThatIsNotZeroOrOne(): void
    {
        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'SCRIPT EXISTS', expected: ReplyShape::ZeroOrOne, reply: 2));

        (new RedisKeyValueClient(new RecordingConnection([1, 2])))->scriptExists('a', 'b');
    }

    // ── Errors and health ────────────────────────────────────────────────

    #[Test]
    public function anErrorReplyReachesTheCaller(): void
    {
        $failure = KeyValueCommandFailedException::errorReply('INCR', 'ERR value is not an integer or out of range');

        try {
            (new RedisKeyValueClient(new RecordingConnection($failure)))->incr('a');
            self::fail('The error was swallowed.');
        } catch (CommandFailedException $error) {
            self::assertSame($failure, $error);
        }
    }

    #[Test]
    public function pingIsFalseWhenTheStoreFailsAndNeverThrows(): void
    {
        $redis = new RedisKeyValueClient(new RecordingConnection(
            ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: '127.0.0.1:6379'),
            KeyValueCommandFailedException::errorReply('PING', 'NOAUTH Authentication required.'),
        ));

        self::assertFalse($redis->ping());
        self::assertFalse($redis->ping());
    }

    #[Test]
    public function anErrorThatIsNotThePackagesPassesThroughPing(): void
    {
        $this->expectException(RuntimeException::class);

        (new RedisKeyValueClient(new RecordingConnection(new RuntimeException('bug'))))->ping();
    }

    #[Test]
    public function xGroupCreateIsFalseWhenTheGroupExists(): void
    {
        $connection = new RecordingConnection(KeyValueCommandFailedException::errorReply('XGROUP', 'BUSYGROUP Consumer Group name already exists'));

        self::assertFalse((new RedisKeyValueClient($connection))->xGroupCreate('s', 'g'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function xGroupCreateThrowsEveryOtherFailure(): void
    {
        $failure = KeyValueCommandFailedException::errorReply('XGROUP', 'ERR The XGROUP subcommand requires the key to exist.');
        $this->expectExceptionObject($failure);

        (new RedisKeyValueClient(new RecordingConnection($failure)))->xGroupCreate('s', 'g');
    }

    #[Test]
    #[Group('fail-closed')]
    public function xGroupCreateThrowsAConnectionFailure(): void
    {
        $failure = ConnectionFailedException::toKeyValueStore(driver: 'Predis', endpoint: '127.0.0.1:6379');
        $this->expectExceptionObject($failure);

        (new RedisKeyValueClient(new RecordingConnection($failure)))->xGroupCreate('s', 'g');
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('commandsOfTheWholeDatabase')]
    public function commandsOfTheWholeDatabaseAreRefusedUnderAPrefix(Closure $call, string $command): void
    {
        $connection = new RecordingConnection();

        try {
            $call(new RedisKeyValueClient($connection, prefix: 'tenant:7:'));
            self::fail('The command was sent.');
        } catch (ArgumentException $error) {
            self::assertSame(NoSqlCode::RefusedUnderPrefix, $error->errorCode);
            self::assertSame("[NS_6265] {$command} is refused while the client works under the key prefix \"tenant:7:\": it reaches every key of the database, not only the prefixed ones.", $error->getMessage());
        }

        self::assertSame([], $connection->sent);
    }

    /** @return iterable<string, array{Closure(RedisKeyValueClient): mixed, string}> */
    public static function commandsOfTheWholeDatabase(): iterable
    {
        yield 'DBSIZE' => [static fn(RedisKeyValueClient $r): int => $r->dbSize(), 'DBSIZE'];
        yield 'FLUSHDB' => [static fn(RedisKeyValueClient $r): null => $r->flushDb(), 'FLUSHDB'];
    }

    #[Test]
    public function commandsOfTheWholeDatabaseRunWithoutAPrefix(): void
    {
        $connection = new RecordingConnection(17, true, 'OK');
        $redis = new RedisKeyValueClient($connection);

        self::assertSame(17, $redis->dbSize());
        $redis->flushDb();
        $redis->flushDb(async: true);

        self::assertSame(['DBSIZE', 'FLUSHDB', 'FLUSHDB ASYNC'], $connection->lines());
    }

    // ── Iteration ────────────────────────────────────────────────────────

    #[Test]
    public function scanWalksEveryPageUnderThePrefixAndStripsIt(): void
    {
        $connection = new RecordingConnection(['17', ['p:a', 'p:b']], ['0', ['p:c']]);
        $keys = (new RedisKeyValueClient($connection, prefix: 'p:'))->scan('user:*', 2);

        self::assertSame([], $connection->sent, 'nothing is sent before the loop asks');
        self::assertSame(['a', 'b', 'c'], iterator_to_array($keys, false));
        self::assertSame(['SCAN 0 MATCH p:user:* COUNT 2', 'SCAN 17 MATCH p:user:* COUNT 2'], $connection->lines());
    }

    #[Test]
    public function scanKeepsTheGeneratedKeysUniqueAcrossPages(): void
    {
        $connection = new RecordingConnection(['5', ['a']], ['0', ['b']]);

        self::assertSame(['a', 'b'], iterator_to_array((new RedisKeyValueClient($connection))->scan()));
    }

    #[Test]
    public function scanMatchesThePrefixLiterally(): void
    {
        $connection = new RecordingConnection(['0', []]);

        iterator_to_array((new RedisKeyValueClient($connection, prefix: 'a*b?[c]\\:'))->scan());

        self::assertSame(['SCAN 0 MATCH a\\*b\\?\\[c\\]\\\\:* COUNT 100'], $connection->lines());
    }

    #[Test]
    public function hScanYieldsFieldsAndValuesPageByPage(): void
    {
        $connection = new RecordingConnection(['3', ['f', 'v']], ['0', ['g', 'w', '1', 'x']]);
        $fields = (new RedisKeyValueClient($connection, prefix: 'p:'))->hScan('h', 'f*', 50);

        self::assertSame(['f' => 'v', 'g' => 'w', 1 => 'x'], iterator_to_array($fields));
        self::assertSame(['HSCAN p:h 0 MATCH f* COUNT 50', 'HSCAN p:h 3 MATCH f* COUNT 50'], $connection->lines());
    }

    #[Test]
    public function sScanYieldsEveryMemberWithUniqueKeys(): void
    {
        $connection = new RecordingConnection(['9', ['a', 'b']], ['0', ['c']]);
        $members = (new RedisKeyValueClient($connection, prefix: 'p:'))->sScan('s');

        self::assertSame(['a', 'b', 'c'], iterator_to_array($members));
        self::assertSame(['SSCAN p:s 0 MATCH * COUNT 100', 'SSCAN p:s 9 MATCH * COUNT 100'], $connection->lines());
    }

    #[Test]
    public function zScanYieldsMembersAndScores(): void
    {
        $connection = new RecordingConnection(['0', ['ana', '9500', 'bia', '-inf']]);
        $scores = (new RedisKeyValueClient($connection))->zScan('z', 'a*', 10);

        self::assertSame(['ana' => 9500.0, 'bia' => -INF], iterator_to_array($scores));
        self::assertSame(['ZSCAN z 0 MATCH a* COUNT 10'], $connection->lines());
    }

    // ── Transactions and generic commands ────────────────────────────────

    #[Test]
    public function aTransactionQueuesEveryCommandUnderThePrefixAndReturnsTheReplies(): void
    {
        $connection = new RecordingConnection(true, true, 'QUEUED', [true, 2]);
        $replies = (new RedisKeyValueClient($connection, prefix: 'p:'))->transaction(
            new Command('SET', [new Key('a'), '1']),
            new Command('INCRBY', [new Key('a'), 1]),
        );

        self::assertSame([true, 2], $replies);
        self::assertSame(['MULTI', 'SET p:a 1', 'INCRBY p:a 1', 'EXEC'], $connection->lines());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTransactionAbortedByAWatchedKeyIsReported(): void
    {
        $connection = new RecordingConnection(true, true, null);

        try {
            (new RedisKeyValueClient($connection))->transaction(new Command('INCR', [new Key('a')]));
            self::fail('The abort was hidden.');
        } catch (TransactionException $error) {
            self::assertSame(NoSqlCode::TransactionAborted, $error->errorCode);
        }

        self::assertSame(['MULTI', 'INCR a', 'EXEC'], $connection->lines());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCommandThatFailsInsideExecIsReportedWithTheOthersApplied(): void
    {
        $failure = KeyValueCommandFailedException::errorReply('EXEC', 'ERR value is not an integer or out of range');
        $connection = new RecordingConnection(true, true, true, $failure);

        try {
            (new RedisKeyValueClient($connection))->transaction(new Command('SET', [new Key('a'), 'x']), new Command('INCR', [new Key('a')]));
            self::fail('The failure was hidden.');
        } catch (TransactionException $error) {
            self::assertSame(NoSqlCode::TransactionFailed, $error->errorCode);
            self::assertSame($failure, $error->getPrevious());
            self::assertStringContainsString('of the 2', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCommandTheServerRefusesToQueueDiscardsTheTransaction(): void
    {
        $failure = KeyValueCommandFailedException::errorReply('NOSUCH', "ERR unknown command 'NOSUCH'");
        $connection = new RecordingConnection(true, true, $failure, true);

        try {
            (new RedisKeyValueClient($connection))->transaction(new Command('SET', [new Key('a'), 'x']), new Command('NOSUCH'), new Command('INCR', [new Key('a')]));
            self::fail('The failure was hidden.');
        } catch (CommandFailedException $error) {
            self::assertSame($failure, $error);
        }

        self::assertSame(['MULTI', 'SET a x', 'NOSUCH', 'DISCARD'], $connection->lines());
    }

    #[Test]
    public function aReplyOtherThanQueuedDiscardsTheTransaction(): void
    {
        $connection = new RecordingConnection(true, 'OK', true);

        try {
            (new RedisKeyValueClient($connection))->transaction(new Command('SET', [new Key('a'), 'x']));
            self::fail('The reply was accepted.');
        } catch (UnexpectedReplyException) {
            self::assertSame(['MULTI', 'SET a x', 'DISCARD'], $connection->lines());
        }
    }

    #[Test]
    public function aFailedDiscardDoesNotHideTheFirstFailure(): void
    {
        $lost = ConnectionLostException::whileRunning(driver: 'Predis', command: 'SET', previous: new RuntimeException('reset'));
        $connection = new RecordingConnection(true, $lost, ConnectionFailedException::toKeyValueStore(driver: 'Predis', endpoint: '127.0.0.1:6379'));

        try {
            (new RedisKeyValueClient($connection))->transaction(new Command('SET', [new Key('a'), 'x']));
            self::fail('The failure was hidden.');
        } catch (ConnectionException $error) {
            self::assertSame($lost, $error);
        }

        self::assertSame(['MULTI', 'SET a x', 'DISCARD'], $connection->lines());
    }

    #[Test]
    public function aMultiThatFailsSendsNothingElse(): void
    {
        $failure = KeyValueCommandFailedException::errorReply('MULTI', 'ERR MULTI calls can not be nested');
        $connection = new RecordingConnection($failure);

        try {
            (new RedisKeyValueClient($connection))->transaction(new Command('PING'));
            self::fail('The failure was hidden.');
        } catch (CommandFailedException $error) {
            self::assertSame($failure, $error);
        }

        self::assertSame(['MULTI'], $connection->lines());
    }

    #[Test]
    public function aMultiAnsweredWithoutAStatusIsReportedAndLeft(): void
    {
        $connection = new RecordingConnection(1, true);

        try {
            (new RedisKeyValueClient($connection))->transaction(new Command('PING'));
            self::fail('The reply was accepted.');
        } catch (UnexpectedReplyException) {
            self::assertSame(['MULTI', 'DISCARD'], $connection->lines());
        }
    }

    /** @param list<string> $sent */
    #[Test]
    #[DataProvider('listenersThatThrow')]
    #[Group('fail-closed')]
    public function aListenerThatThrowsNeverLeavesTheTransactionOpen(int $event, bool $ofThisPackage, array $sent): void
    {
        $away = new RuntimeException('The metrics server is away.');
        $failure = $ofThisPackage ? ConnectionLostException::whileRunning(driver: 'Predis', command: 'INCR', previous: $away) : $away;
        $connection = new RecordingConnection(true, true, true, true);
        $listener = new class ($event, $failure) implements EventDispatcherInterface {
            private int $seen = 0;

            public function __construct(private readonly int $first, private readonly Throwable $failure) {}

            /** Throws at this event and at every later one, the event of DISCARD among them. */
            #[\Override]
            public function dispatch(object $event): object
            {
                return ++$this->seen < $this->first ? $event : throw $this->failure;
            }
        };

        try {
            (new RedisKeyValueClient($connection, events: $listener))->transaction(new Command('SET', [new Key('a'), 'x']), new Command('INCR', [new Key('b')]));
            self::fail('The exception of the listener was hidden.');
        } catch (Throwable $error) {
            self::assertSame($failure, $error);
        }

        // Left open, the transaction would take the next commands: set() would return and store nothing.
        self::assertSame($sent, $connection->lines());
    }

    /** @return iterable<string, array{int, bool, list<string>}> the event at which the listener throws, whether it throws a failure of this package, and what is sent */
    public static function listenersThatThrow(): iterable
    {
        foreach (['its own exception' => false, 'a failure of this package' => true] as $kind => $ofThisPackage) {
            yield "at MULTI, {$kind}" => [1, $ofThisPackage, ['MULTI', 'DISCARD']];
            yield "at the first command, {$kind}" => [2, $ofThisPackage, ['MULTI', 'SET a x', 'DISCARD']];
            yield "at the last command, {$kind}" => [3, $ofThisPackage, ['MULTI', 'SET a x', 'INCR b', 'DISCARD']];
        }
    }

    #[Test]
    public function anExecReplyThatIsNotAListIsReported(): void
    {
        $this->expectExceptionObject(UnexpectedKeyValueReplyException::forCommand(command: 'EXEC', expected: ReplyShape::List, reply: 'OK'));

        (new RedisKeyValueClient(new RecordingConnection(true, true, 'OK')))->transaction(new Command('PING'));
    }

    #[Test]
    public function executeSendsAnyCommandWithItsKeysPrefixed(): void
    {
        $connection = new RecordingConnection(['p:a']);
        $reply = (new RedisKeyValueClient($connection, prefix: 'p:'))->execute(new Command('OBJECT', ['ENCODING', new Key('a'), 7, 1.25, INF, -INF, 1e25]));

        self::assertSame(['p:a'], $reply);
        self::assertSame(['OBJECT ENCODING p:a 7 1.25 +inf -inf 1.0e+25'], $connection->lines());
    }

    // ── Events ───────────────────────────────────────────────────────────

    #[Test]
    public function everyCommandAnsweredIsReportedWithoutKeysOrValues(): void
    {
        $events = new RecordingDispatcher();
        $redis = new RedisKeyValueClient(new RecordingConnection(true, 'v'), prefix: 'p:', events: $events);

        $redis->set('secret-key', 'secret-value');
        $redis->get('secret-key');

        self::assertCount(2, $events->events);
        self::assertInstanceOf(CommandExecuted::class, $events->events[0]);
        self::assertSame('SET', $events->events[0]->command);
        self::assertInstanceOf(CommandExecuted::class, $events->events[1]);
        self::assertSame('GET', $events->events[1]->command);
        self::assertGreaterThanOrEqual(0.0, $events->events[1]->durationMs);
        self::assertLessThan(1000.0, $events->events[1]->durationMs);
        self::assertStringNotContainsString('secret', serialize($events->events));
    }

    #[Test]
    public function aMultiThatFailsIsReportedOnce(): void
    {
        $events = new RecordingDispatcher();
        $failure = KeyValueCommandFailedException::errorReply('MULTI', 'ERR MULTI calls can not be nested');

        try {
            (new RedisKeyValueClient(new RecordingConnection($failure), events: $events))->transaction(new Command('PING'));
            self::fail('The failure was hidden.');
        } catch (CommandFailedException) {
            self::assertCount(1, $events->events);
            self::assertInstanceOf(CommandFailed::class, $events->events[0]);
            self::assertSame(['MULTI', $failure], [$events->events[0]->command, $events->events[0]->exception]);
            self::assertGreaterThanOrEqual(0.0, $events->events[0]->durationMs);
        }
    }

    #[Test]
    public function aTransactionReportsMultiEachCommandAndExec(): void
    {
        $events = new RecordingDispatcher();

        (new RedisKeyValueClient(new RecordingConnection(true, true, [true]), events: $events))->transaction(new Command('SET', [new Key('a'), 'x']));

        self::assertContainsOnlyInstancesOf(CommandExecuted::class, $events->events);
        self::assertSame(['MULTI', 'SET', 'EXEC'], array_column($events->events, 'command'));
        self::assertGreaterThanOrEqual(0.0, $events->events[0]->durationMs);
        self::assertLessThan(1000.0, $events->events[0]->durationMs);
    }

    #[Test]
    public function aFailedCommandIsReportedBeforeItsExceptionReachesTheCaller(): void
    {
        $events = new RecordingDispatcher();
        $failure = KeyValueCommandFailedException::errorReply('INCR', 'ERR value is not an integer or out of range');

        try {
            (new RedisKeyValueClient(new RecordingConnection($failure), events: $events))->incr('a');
            self::fail('The failure was hidden.');
        } catch (CommandFailedException) {
            self::assertCount(1, $events->events);
            $event = $events->events[0];
            self::assertInstanceOf(CommandFailed::class, $event);
            self::assertSame('INCR', $event->command);
            self::assertSame($failure, $event->exception);
            self::assertGreaterThanOrEqual(0.0, $event->durationMs);
        }
    }

    #[Test]
    public function theDurationOfACommandIsMeasuredInMilliseconds(): void
    {
        $events = new RecordingDispatcher();
        $connection = new class implements \KaririCode\NoSql\Contract\KeyValue\RedisConnection {
            #[\Override]
            public function connect(): void {}

            #[\Override]
            public function disconnect(): void {}

            #[\Override]
            public function isConnected(): bool
            {
                return true;
            }

            #[\Override]
            public function ping(): bool
            {
                return true;
            }

            #[\Override]
            public function execute(string $command, array $arguments): bool|int|string|array|null
            {
                usleep(20_000);

                return true;
            }
        };

        (new RedisKeyValueClient($connection, events: $events))->unwatch();

        self::assertInstanceOf(CommandExecuted::class, $events->events[0]);
        self::assertGreaterThan(15.0, $events->events[0]->durationMs);
        self::assertLessThan(1000.0, $events->events[0]->durationMs);
    }
}
