<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\KeyValue;

use Closure;
use KaririCode\NoSql\Enum\Aggregate;
use KaririCode\NoSql\Enum\ListPosition;
use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
use KaririCode\NoSql\Tests\Support\RecordingConnection;
use KaririCode\NoSql\ValueObject\Consumer;
use KaririCode\NoSql\ValueObject\Limit;
use KaririCode\NoSql\ValueObject\PendingEntry;
use KaririCode\NoSql\ValueObject\PendingRange;
use KaririCode\NoSql\ValueObject\StreamInfo;
use KaririCode\NoSql\ValueObject\StreamReadOptions;
use KaririCode\NoSql\ValueObject\StreamTrim;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Every typed command, as the protocol sees it: the command line the
 * client sends under the prefix `p:`, and the PHP value it makes of the
 * reply the Redis command reference gives for that command.
 */
#[CoversClass(RedisKeyValueClient::class)]
final class CommandMappingTest extends TestCase
{
    /**
     * @param Closure(RedisKeyValueClient): mixed           $call
     * @param list<bool|int|string|array<mixed>|null> $replies
     * @param list<string>                                  $lines
     */
    #[Test]
    #[DataProvider('commands')]
    public function sendsTheCommandAndDecodesItsReply(Closure $call, array $replies, array $lines, mixed $expected): void
    {
        $connection = new RecordingConnection(...$replies);
        $result = $call(new RedisKeyValueClient($connection, prefix: 'p:'));

        self::assertSame($lines, $connection->lines());
        self::assertSame(self::shape($expected), self::shape($result));
    }

    /** Values as nested arrays, objects by class and properties, so assertSame compares types at every depth. */
    private static function shape(mixed $value): mixed
    {
        return match (true) {
            is_object($value) => [$value::class => self::shape(get_object_vars($value))],
            is_array($value) => array_map(self::shape(...), $value),
            default => $value,
        };
    }

    /** @return iterable<string, array{Closure(RedisKeyValueClient): mixed, list<bool|int|string|array<mixed>|null>, list<string>, mixed}> */
    public static function commands(): iterable
    {
        // ── Keys ─────────────────────────────────────────────────────────────
        yield 'DEL' => [static fn(RedisKeyValueClient $r): int => $r->del('a', 'b'), [2], ['DEL p:a p:b'], 2];
        yield 'EXISTS' => [static fn(RedisKeyValueClient $r): int => $r->exists('a', 'a'), [2], ['EXISTS p:a p:a'], 2];
        yield 'EXPIRE' => [static fn(RedisKeyValueClient $r): bool => $r->expire('a', 30), [1], ['EXPIRE p:a 30'], true];
        yield 'EXPIRE on a missing key' => [static fn(RedisKeyValueClient $r): bool => $r->expire('a', -1), [0], ['EXPIRE p:a -1'], false];
        yield 'TTL' => [static fn(RedisKeyValueClient $r): int => $r->ttl('a'), [-2], ['TTL p:a'], -2];
        yield 'PTTL' => [static fn(RedisKeyValueClient $r): int => $r->pttl('a'), [1500], ['PTTL p:a'], 1500];

        // ── Strings ──────────────────────────────────────────────────────────
        yield 'GET' => [static fn(RedisKeyValueClient $r): ?string => $r->get('a'), ['v'], ['GET p:a'], 'v'];
        yield 'GET of a missing key' => [static fn(RedisKeyValueClient $r): ?string => $r->get('a'), [null], ['GET p:a'], null];
        yield 'SET' => [static fn(RedisKeyValueClient $r): null => $r->set('a', 'v'), [true], ['SET p:a v'], null];
        yield 'SET with a TTL' => [static fn(RedisKeyValueClient $r): null => $r->set('a', 'v', ttl: 1), ['OK'], ['SET p:a v EX 1'], null];
        yield 'SET NX written' => [static fn(RedisKeyValueClient $r): bool => $r->setNx('a', 'v'), [true], ['SET p:a v NX'], true];
        yield 'SET NX written, Predis status' => [static fn(RedisKeyValueClient $r): bool => $r->setNx('a', 'v', ttl: 30), ['OK'], ['SET p:a v NX EX 30'], true];
        yield 'SET NX kept' => [static fn(RedisKeyValueClient $r): bool => $r->setNx('a', 'v'), [null], ['SET p:a v NX'], false];
        yield 'GETDEL' => [static fn(RedisKeyValueClient $r): ?string => $r->getDel('a'), ['v'], ['GETDEL p:a'], 'v'];
        yield 'MGET' => [static fn(RedisKeyValueClient $r): array => $r->mget('a', 'b'), [['1', null]], ['MGET p:a p:b'], ['1', null]];
        yield 'MSET' => [static fn(RedisKeyValueClient $r): null => $r->mset(['a' => '1', 7 => '2']), [true], ['MSET p:a 1 p:7 2'], null];
        yield 'INCR' => [static fn(RedisKeyValueClient $r): int => $r->incr('a'), [1], ['INCR p:a'], 1];
        yield 'INCRBY' => [static fn(RedisKeyValueClient $r): int => $r->incrBy('a', 5), [6], ['INCRBY p:a 5'], 6];
        yield 'INCRBYFLOAT' => [static fn(RedisKeyValueClient $r): float => $r->incrByFloat('a', 0.1), ['6.1'], ['INCRBYFLOAT p:a 0.1'], 6.1];
        yield 'DECR' => [static fn(RedisKeyValueClient $r): int => $r->decr('a'), [-1], ['DECR p:a'], -1];
        yield 'DECRBY' => [static fn(RedisKeyValueClient $r): int => $r->decrBy('a', 3), [-4], ['DECRBY p:a 3'], -4];
        yield 'APPEND' => [static fn(RedisKeyValueClient $r): int => $r->append('a', 'xy'), [3], ['APPEND p:a xy'], 3];
        yield 'STRLEN' => [static fn(RedisKeyValueClient $r): int => $r->strlen('a'), [3], ['STRLEN p:a'], 3];
        yield 'GETRANGE' => [static fn(RedisKeyValueClient $r): string => $r->getRange('a', 0, -1), ['abc'], ['GETRANGE p:a 0 -1'], 'abc'];
        yield 'SETRANGE' => [static fn(RedisKeyValueClient $r): int => $r->setRange('a', 0, 'z'), [3], ['SETRANGE p:a 0 z'], 3];

        // ── Hashes ───────────────────────────────────────────────────────────
        yield 'HGET' => [static fn(RedisKeyValueClient $r): ?string => $r->hGet('h', 'f'), [null], ['HGET p:h f'], null];
        yield 'HSET' => [static fn(RedisKeyValueClient $r): int => $r->hSet('h', 'f', 'v'), [1], ['HSET p:h f v'], 1];
        yield 'HSET of many fields' => [static fn(RedisKeyValueClient $r): int => $r->hMSet('h', ['f' => 'v', 2 => 'w']), [2], ['HSET p:h f v 2 w'], 2];
        yield 'HSETNX' => [static fn(RedisKeyValueClient $r): bool => $r->hSetNx('h', 'f', 'v'), [0], ['HSETNX p:h f v'], false];
        yield 'HGETALL' => [static fn(RedisKeyValueClient $r): array => $r->hGetAll('h'), [['f', 'v', '2', 'w']], ['HGETALL p:h'], ['f' => 'v', 2 => 'w']];
        yield 'HMGET' => [static fn(RedisKeyValueClient $r): array => $r->hMGet('h', 'f', 'g'), [['v', null]], ['HMGET p:h f g'], ['f' => 'v', 'g' => null]];
        yield 'HDEL' => [static fn(RedisKeyValueClient $r): int => $r->hDel('h', 'f', 'g'), [1], ['HDEL p:h f g'], 1];
        yield 'HEXISTS' => [static fn(RedisKeyValueClient $r): bool => $r->hExists('h', 'f'), [1], ['HEXISTS p:h f'], true];
        yield 'HINCRBY' => [static fn(RedisKeyValueClient $r): int => $r->hIncrBy('h', 'f', -2), [8], ['HINCRBY p:h f -2'], 8];
        yield 'HINCRBYFLOAT' => [static fn(RedisKeyValueClient $r): float => $r->hIncrByFloat('h', 'f', 1.5), ['3'], ['HINCRBYFLOAT p:h f 1.5'], 3.0];
        yield 'HKEYS' => [static fn(RedisKeyValueClient $r): array => $r->hKeys('h'), [['f', 'g']], ['HKEYS p:h'], ['f', 'g']];
        yield 'HVALS' => [static fn(RedisKeyValueClient $r): array => $r->hVals('h'), [['v', 'w']], ['HVALS p:h'], ['v', 'w']];
        yield 'HLEN' => [static fn(RedisKeyValueClient $r): int => $r->hLen('h'), [2], ['HLEN p:h'], 2];
        yield 'HEXPIRE' => [static fn(RedisKeyValueClient $r): array => $r->hExpire('h', 60, 'f', 'g'), [[1, -2]], ['HEXPIRE p:h 60 FIELDS 2 f g'], [1, -2]];
        yield 'HTTL' => [static fn(RedisKeyValueClient $r): array => $r->hTtl('h', 'f', 'g'), [[59, -1]], ['HTTL p:h FIELDS 2 f g'], [59, -1]];

        // ── Lists ────────────────────────────────────────────────────────────
        yield 'LPUSH' => [static fn(RedisKeyValueClient $r): int => $r->lPush('l', 'a', 'b'), [2], ['LPUSH p:l a b'], 2];
        yield 'RPUSH' => [static fn(RedisKeyValueClient $r): int => $r->rPush('l', 'a', 'b'), [3], ['RPUSH p:l a b'], 3];
        yield 'LPOP' => [static fn(RedisKeyValueClient $r): ?string => $r->lPop('l'), ['a'], ['LPOP p:l'], 'a'];
        yield 'RPOP' => [static fn(RedisKeyValueClient $r): ?string => $r->rPop('l'), [null], ['RPOP p:l'], null];
        yield 'LRANGE' => [static fn(RedisKeyValueClient $r): array => $r->lRange('l', 0, -1), [['a', 'b']], ['LRANGE p:l 0 -1'], ['a', 'b']];
        yield 'LLEN' => [static fn(RedisKeyValueClient $r): int => $r->lLen('l'), [2], ['LLEN p:l'], 2];
        yield 'LINDEX' => [static fn(RedisKeyValueClient $r): ?string => $r->lIndex('l', -1), ['b'], ['LINDEX p:l -1'], 'b'];
        yield 'LINSERT BEFORE' => [static fn(RedisKeyValueClient $r): int => $r->lInsert('l', ListPosition::Before, 'b', 'x'), [3], ['LINSERT p:l BEFORE b x'], 3];
        yield 'LINSERT AFTER' => [static fn(RedisKeyValueClient $r): int => $r->lInsert('l', ListPosition::After, 'b', 'x'), [-1], ['LINSERT p:l AFTER b x'], -1];
        yield 'LREM' => [static fn(RedisKeyValueClient $r): int => $r->lRem('l', -2, 'a'), [1], ['LREM p:l -2 a'], 1];
        yield 'LSET' => [static fn(RedisKeyValueClient $r): null => $r->lSet('l', 0, 'z'), [true], ['LSET p:l 0 z'], null];
        yield 'LTRIM' => [static fn(RedisKeyValueClient $r): null => $r->lTrim('l', 0, 9), ['OK'], ['LTRIM p:l 0 9'], null];
        yield 'BLPOP' => [static fn(RedisKeyValueClient $r): ?array => $r->blPop(['a', 'b'], 5.0), [['p:b', 'x']], ['BLPOP p:a p:b 5'], ['b', 'x']];
        yield 'BLPOP with a fraction of a second' => [static fn(RedisKeyValueClient $r): ?array => $r->blPop(['a'], 0.5), [null], ['BLPOP p:a 0.5'], null];
        yield 'BRPOP for ever' => [static fn(RedisKeyValueClient $r): ?array => $r->brPop(['a'], 0.0), [['p:a', 'y']], ['BRPOP p:a 0'], ['a', 'y']];

        // ── Sets ─────────────────────────────────────────────────────────────
        yield 'SADD' => [static fn(RedisKeyValueClient $r): int => $r->sAdd('s', 'a', 'b'), [2], ['SADD p:s a b'], 2];
        yield 'SREM' => [static fn(RedisKeyValueClient $r): int => $r->sRem('s', 'a', 'b'), [1], ['SREM p:s a b'], 1];
        yield 'SMEMBERS' => [static fn(RedisKeyValueClient $r): array => $r->sMembers('s'), [['a']], ['SMEMBERS p:s'], ['a']];
        yield 'SISMEMBER' => [static fn(RedisKeyValueClient $r): bool => $r->sIsMember('s', 'a'), [0], ['SISMEMBER p:s a'], false];
        yield 'SCARD' => [static fn(RedisKeyValueClient $r): int => $r->sCard('s'), [1], ['SCARD p:s'], 1];
        yield 'SDIFF' => [static fn(RedisKeyValueClient $r): array => $r->sDiff('s', 't'), [['a']], ['SDIFF p:s p:t'], ['a']];
        yield 'SINTER' => [static fn(RedisKeyValueClient $r): array => $r->sInter('s', 't'), [[]], ['SINTER p:s p:t'], []];
        yield 'SUNION' => [static fn(RedisKeyValueClient $r): array => $r->sUnion('s'), [['a', 'b']], ['SUNION p:s'], ['a', 'b']];
        yield 'SPOP' => [static fn(RedisKeyValueClient $r): array => $r->sPop('s'), [['a']], ['SPOP p:s 1'], ['a']];
        yield 'SPOP of three' => [static fn(RedisKeyValueClient $r): array => $r->sPop('s', 3), [['a', 'b']], ['SPOP p:s 3'], ['a', 'b']];
        yield 'SRANDMEMBER with repeats' => [static fn(RedisKeyValueClient $r): array => $r->sRandMember('s', -2), [['a', 'a']], ['SRANDMEMBER p:s -2'], ['a', 'a']];
        yield 'SRANDMEMBER' => [static fn(RedisKeyValueClient $r): array => $r->sRandMember('s'), [['b']], ['SRANDMEMBER p:s 1'], ['b']];

        // ── Sorted sets ──────────────────────────────────────────────────────
        yield 'ZADD' => [static fn(RedisKeyValueClient $r): int => $r->zAdd('z', ['ana' => 9500, 7 => 1.5, 'cid' => -INF]), [3], ['ZADD p:z 9500 ana 1.5 7 -inf cid'], 3];
        yield 'ZREM' => [static fn(RedisKeyValueClient $r): int => $r->zRem('z', 'ana', 'bia'), [1], ['ZREM p:z ana bia'], 1];
        yield 'ZSCORE' => [static fn(RedisKeyValueClient $r): ?float => $r->zScore('z', 'ana'), ['9500'], ['ZSCORE p:z ana'], 9500.0];
        yield 'ZSCORE infinite' => [static fn(RedisKeyValueClient $r): ?float => $r->zScore('z', 'cid'), ['-inf'], ['ZSCORE p:z cid'], -INF];
        yield 'ZSCORE of a missing member' => [static fn(RedisKeyValueClient $r): ?float => $r->zScore('z', 'x'), [null], ['ZSCORE p:z x'], null];
        yield 'ZINCRBY' => [static fn(RedisKeyValueClient $r): float => $r->zIncrBy('z', 2.5, 'ana'), ['inf'], ['ZINCRBY p:z 2.5 ana'], INF];
        yield 'ZCARD' => [static fn(RedisKeyValueClient $r): int => $r->zCard('z'), [3], ['ZCARD p:z'], 3];
        yield 'ZCOUNT' => [static fn(RedisKeyValueClient $r): int => $r->zCount('z', '(1.5', '+inf'), [2], ['ZCOUNT p:z (1.5 +inf'], 2];
        yield 'ZRANK' => [static fn(RedisKeyValueClient $r): ?int => $r->zRank('z', 'ana'), [0], ['ZRANK p:z ana'], 0];
        yield 'ZREVRANK of a missing member' => [static fn(RedisKeyValueClient $r): ?int => $r->zRevRank('z', 'x'), [null], ['ZREVRANK p:z x'], null];
        yield 'ZRANGE' => [static fn(RedisKeyValueClient $r): array => $r->zRange('z', 0, 1), [['cid', '7']], ['ZRANGE p:z 0 1'], ['cid', '7']];
        yield 'ZRANGE WITHSCORES' => [static fn(RedisKeyValueClient $r): array => $r->zRangeWithScores('z', 0, -1), [['cid', '-inf', '7', '1.5']], ['ZRANGE p:z 0 -1 WITHSCORES'], ['cid' => -INF, 7 => 1.5]];
        yield 'ZREVRANGE' => [static fn(RedisKeyValueClient $r): array => $r->zRevRange('z', 0, 0), [['ana']], ['ZREVRANGE p:z 0 0'], ['ana']];
        yield 'ZREVRANGE WITHSCORES' => [static fn(RedisKeyValueClient $r): array => $r->zRevRangeWithScores('z', 0, 0), [['ana', '9500']], ['ZREVRANGE p:z 0 0 WITHSCORES'], ['ana' => 9500.0]];
        yield 'ZRANGEBYSCORE' => [static fn(RedisKeyValueClient $r): array => $r->zRangeByScore('z', '-inf', '2'), [['cid']], ['ZRANGEBYSCORE p:z -inf 2'], ['cid']];
        yield 'ZRANGEBYSCORE with a limit' => [static fn(RedisKeyValueClient $r): array => $r->zRangeByScore('z', '0', '1e3', new Limit(5, -1)), [[]], ['ZRANGEBYSCORE p:z 0 1e3 LIMIT 5 -1'], []];
        yield 'ZREVRANGEBYSCORE' => [static fn(RedisKeyValueClient $r): array => $r->zRevRangeByScore('z', '+inf', '(0', new Limit(0, 2)), [['ana', '7']], ['ZREVRANGEBYSCORE p:z +inf (0 LIMIT 0 2'], ['ana', '7']];
        yield 'ZPOPMIN' => [static fn(RedisKeyValueClient $r): array => $r->zPopMin('z'), [['cid', '-inf']], ['ZPOPMIN p:z 1'], ['cid' => -INF]];
        yield 'ZPOPMAX' => [static fn(RedisKeyValueClient $r): array => $r->zPopMax('z', 2), [['ana', '9500', '7', '1.5']], ['ZPOPMAX p:z 2'], ['ana' => 9500.0, 7 => 1.5]];
        yield 'ZPOPMAX of one' => [static fn(RedisKeyValueClient $r): array => $r->zPopMax('z'), [['ana', '9500']], ['ZPOPMAX p:z 1'], ['ana' => 9500.0]];
        yield 'ZUNIONSTORE' => [static fn(RedisKeyValueClient $r): int => $r->zUnionStore('d', ['a', 'b']), [4], ['ZUNIONSTORE p:d 2 p:a p:b'], 4];
        yield 'ZUNIONSTORE weighted' => [static fn(RedisKeyValueClient $r): int => $r->zUnionStore('d', ['a', 'b'], [1, 0.5], Aggregate::Max), [4], ['ZUNIONSTORE p:d 2 p:a p:b WEIGHTS 1 0.5 AGGREGATE MAX'], 4];
        yield 'ZINTERSTORE' => [static fn(RedisKeyValueClient $r): int => $r->zInterStore('d', ['a'], aggregate: Aggregate::Min), [1], ['ZINTERSTORE p:d 1 p:a AGGREGATE MIN'], 1];

        // ── Streams ──────────────────────────────────────────────────────────
        yield 'XADD' => [static fn(RedisKeyValueClient $r): string => $r->xAdd('s', ['f' => 'v', 2 => 'w']), ['1-0'], ['XADD p:s * f v 2 w'], '1-0'];
        yield 'XADD trimmed' => [static fn(RedisKeyValueClient $r): string => $r->xAdd('s', ['f' => 'v'], '5-1', new StreamTrim(100)), ['5-1'], ['XADD p:s MAXLEN 100 5-1 f v'], '5-1'];
        yield 'XADD trimmed about' => [static fn(RedisKeyValueClient $r): string => $r->xAdd('s', ['f' => 'v'], trim: new StreamTrim(0, approximate: true)), ['1-1'], ['XADD p:s MAXLEN ~ 0 * f v'], '1-1'];
        yield 'XLEN' => [static fn(RedisKeyValueClient $r): int => $r->xLen('s'), [2], ['XLEN p:s'], 2];
        yield 'XRANGE' => [static fn(RedisKeyValueClient $r): array => $r->xRange('s'), [[['1-0', ['f', 'v']]]], ['XRANGE p:s - +'], ['1-0' => ['f' => 'v']]];
        yield 'XRANGE counted' => [static fn(RedisKeyValueClient $r): array => $r->xRange('s', '1-0', '2-0', 1), [[]], ['XRANGE p:s 1-0 2-0 COUNT 1'], []];
        yield 'XREVRANGE' => [static fn(RedisKeyValueClient $r): array => $r->xRevRange('s', count: 2), [[['2-0', ['a', '1']], ['1-0', ['b', '2']]]], ['XREVRANGE p:s + - COUNT 2'], ['2-0' => ['a' => '1'], '1-0' => ['b' => '2']]];
        yield 'XREAD' => [
            static fn(RedisKeyValueClient $r): array => $r->xRead(['s' => '0', 't' => '$'], count: 10, blockMs: 0),
            [[['p:s', [['1-0', ['f', 'v']]]]]],
            ['XREAD COUNT 10 BLOCK 0 STREAMS p:s p:t 0 $'],
            ['s' => ['1-0' => ['f' => 'v']]],
        ];
        yield 'XREAD of two streams' => [
            static fn(RedisKeyValueClient $r): array => $r->xRead(['s' => '0', '42' => '0']),
            [[['p:s', [['1-0', ['f', 'v']]]], ['p:42', [['2-0', ['g', 'w']]]]]],
            ['XREAD STREAMS p:s p:42 0 0'],
            ['s' => ['1-0' => ['f' => 'v']], 42 => ['2-0' => ['g' => 'w']]],
        ];
        yield 'XREAD that timed out' => [static fn(RedisKeyValueClient $r): array => $r->xRead(['s' => '$'], blockMs: 100), [null], ['XREAD BLOCK 100 STREAMS p:s $'], []];
        yield 'XGROUP CREATE' => [static fn(RedisKeyValueClient $r): bool => $r->xGroupCreate('s', 'g'), [true], ['XGROUP CREATE p:s g $'], true];
        yield 'XGROUP CREATE MKSTREAM' => [static fn(RedisKeyValueClient $r): bool => $r->xGroupCreate('s', 'g', '0', mkStream: true), ['OK'], ['XGROUP CREATE p:s g 0 MKSTREAM'], true];
        yield 'XGROUP DESTROY' => [static fn(RedisKeyValueClient $r): bool => $r->xGroupDestroy('s', 'g'), [1], ['XGROUP DESTROY p:s g'], true];
        yield 'XREADGROUP' => [
            static fn(RedisKeyValueClient $r): array => $r->xReadGroup(new Consumer('g', 'c'), ['s' => '>'], new StreamReadOptions(count: 5, blockMs: 2000, noAck: true)),
            [[['p:s', [['1-0', ['f', 'v']], ['2-0', null]]]]],
            ['XREADGROUP GROUP g c COUNT 5 BLOCK 2000 NOACK STREAMS p:s >'],
            ['s' => ['1-0' => ['f' => 'v'], '2-0' => []]],
        ];
        yield 'XREADGROUP of the pending entries' => [static fn(RedisKeyValueClient $r): array => $r->xReadGroup(new Consumer('g', 'c'), ['s' => '0']), [[['p:s', []]]], ['XREADGROUP GROUP g c STREAMS p:s 0'], ['s' => []]];
        yield 'XACK' => [static fn(RedisKeyValueClient $r): int => $r->xAck('s', 'g', '1-0', '2-0'), [2], ['XACK p:s g 1-0 2-0'], 2];
        yield 'XPENDING' => [
            static fn(RedisKeyValueClient $r): array => $r->xPending('s', 'g'),
            [[['1-0', 'c', 500, 2]]],
            ['XPENDING p:s g - + 10'],
            [new PendingEntry(id: '1-0', consumer: 'c', idleMs: 500, deliveries: 2)],
        ];
        yield 'XPENDING of a consumer' => [static fn(RedisKeyValueClient $r): array => $r->xPending('s', 'g', new PendingRange('1-0', '9-0', 1, 'c')), [[]], ['XPENDING p:s g 1-0 9-0 1 c'], []];
        yield 'XCLAIM' => [static fn(RedisKeyValueClient $r): array => $r->xClaim('s', new Consumer('g', 'c2'), 60000, '1-0', '2-0'), [[['1-0', ['f', 'v']]]], ['XCLAIM p:s g c2 60000 1-0 2-0'], ['1-0' => ['f' => 'v']]];
        yield 'XTRIM' => [static fn(RedisKeyValueClient $r): int => $r->xTrim('s', new StreamTrim(10)), [3], ['XTRIM p:s MAXLEN 10'], 3];
        yield 'XTRIM about' => [static fn(RedisKeyValueClient $r): int => $r->xTrim('s', new StreamTrim(10, approximate: true)), [0], ['XTRIM p:s MAXLEN ~ 10'], 0];
        yield 'XINFO STREAM' => [
            static fn(RedisKeyValueClient $r): StreamInfo => $r->xInfo('s'),
            [['length', 2, 'radix-tree-keys', 1, 'groups', 1, 'last-generated-id', '2-0', 'first-entry', ['1-0', ['f', 'v']], 'last-entry', ['2-0', ['f', 'w']]]],
            ['XINFO STREAM p:s'],
            new StreamInfo(length: 2, groups: 1, lastGeneratedId: '2-0', firstEntryId: '1-0', lastEntryId: '2-0'),
        ];
        yield 'XINFO STREAM of an empty stream' => [
            static fn(RedisKeyValueClient $r): StreamInfo => $r->xInfo('s'),
            [['length', 0, 'groups', 0, 'last-generated-id', '0-0', 'first-entry', null, 'last-entry', null]],
            ['XINFO STREAM p:s'],
            new StreamInfo(length: 0, groups: 0, lastGeneratedId: '0-0', firstEntryId: null, lastEntryId: null),
        ];

        // ── Scripts ──────────────────────────────────────────────────────────
        yield 'EVAL' => [static fn(RedisKeyValueClient $r): mixed => $r->eval('return 1', ['a', 'b'], ['x', 2, 0.5]), [[1, 'x', null]], ['EVAL return 1 2 p:a p:b x 2 0.5'], [1, 'x', null]];
        yield 'EVAL without keys' => [static fn(RedisKeyValueClient $r): mixed => $r->eval('return 1'), [1], ['EVAL return 1 0'], 1];
        yield 'EVALSHA' => [
            static fn(RedisKeyValueClient $r): mixed => $r->evalSha(str_repeat('a', 40), ['k', 'l'], ['v', 'w']),
            ['p:k'],
            ['EVALSHA ' . str_repeat('a', 40) . ' 2 p:k p:l v w'],
            'p:k',
        ];
        yield 'SCRIPT LOAD' => [static fn(RedisKeyValueClient $r): string => $r->scriptLoad('return 1'), [str_repeat('0', 40)], ['SCRIPT LOAD return 1'], str_repeat('0', 40)];
        yield 'SCRIPT EXISTS' => [static fn(RedisKeyValueClient $r): array => $r->scriptExists('a', 'b'), [[1, 0]], ['SCRIPT EXISTS a b'], [true, false]];

        // ── Server, pub/sub, generic ─────────────────────────────────────────
        yield 'PING' => [static fn(RedisKeyValueClient $r): bool => $r->ping(), [true], ['PING'], true];
        yield 'PING, Predis status' => [static fn(RedisKeyValueClient $r): bool => $r->ping(), ['PONG'], ['PING'], true];
        yield 'PING with another reply' => [static fn(RedisKeyValueClient $r): bool => $r->ping(), ['OK'], ['PING'], false];
        yield 'INFO' => [static fn(RedisKeyValueClient $r): array => $r->info(), ["# Server\r\nredis_version:7.0.15\r\n\r\n# Keyspace\r\ndb0:keys=1,expires=0\r\n"], ['INFO'], ['redis_version' => '7.0.15', 'db0' => 'keys=1,expires=0']];
        yield 'INFO of a section' => [static fn(RedisKeyValueClient $r): array => $r->info('memory_stats'), ["used_memory:1024\nmode:a:b"], ['INFO memory_stats'], ['used_memory' => '1024', 'mode' => 'a:b']];
        yield 'TIME' => [static fn(RedisKeyValueClient $r): array => $r->time(), [['1700000000', '42']], ['TIME'], [1700000000, 42]];
        yield 'PUBLISH' => [static fn(RedisKeyValueClient $r): int => $r->publish('news', 'hello'), [3], ['PUBLISH p:news hello'], 3];
        yield 'WATCH' => [static fn(RedisKeyValueClient $r): null => $r->watch('a', 'b'), [true], ['WATCH p:a p:b'], null];
        yield 'UNWATCH' => [static fn(RedisKeyValueClient $r): null => $r->unwatch(), ['OK'], ['UNWATCH'], null];
    }
}
