<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\KeyValue;

use Closure;
use KaririCode\NoSql\Contract\KeyValue\KeyValueClient;
use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Enum\Aggregate;
use KaririCode\NoSql\Enum\ListPosition;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;
use KaririCode\NoSql\Exception\InvalidOptionException;
use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\RefusedUnderPrefixException;
use KaririCode\NoSql\Exception\TransactionAbortedException;
use KaririCode\NoSql\Exception\TransactionFailedException;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\ValueObject\Consumer;
use KaririCode\NoSql\ValueObject\Limit;
use KaririCode\NoSql\ValueObject\PendingRange;
use KaririCode\NoSql\ValueObject\StreamInfo;
use KaririCode\NoSql\ValueObject\StreamReadOptions;
use KaririCode\NoSql\ValueObject\StreamTrim;
use Psr\EventDispatcher\EventDispatcherInterface;
use Throwable;

// ── KeyValue: RedisKeyValueClient ────────────────────────────────────
// The key-value client: builds each command, sends it, decodes it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Keeps sessions, counters, rankings, queues and streams in a store that
 * speaks the Redis protocol, with the same results on phpredis and
 * Predis. It builds each command in protocol order, puts its prefix in front of
 * every key (and channel), sends it through the connection and decodes
 * the reply with Replies; an error reply throws and never becomes 0 or
 * false.
 * Arguments are checked before anything is sent. Each command sent is
 * reported to the optional PSR-14 dispatcher as CommandExecuted or
 * CommandFailed, without keys or values.
 *
 * Preconditions: a prefix of at most 256 bytes with no spaces or
 * control characters ('' for none); see each command group.
 *
 * Thread-safety: stateless; the connection carries the state and serves
 * one command at a time.
 *
 * Side effects: network I/O through the connection; writes change the
 * store; event dispatch.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 *
 * // stands in for a Redis server and keeps what it was sent
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public array $sent = [];
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         $this->sent = [$command, ...$arguments];
 *
 *         return true;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server, prefix: 'shop:');
 * $redis->set('cart:42', '{"items":2}', ttl: 3600);
 *
 * assert($server->sent === ['SET', 'shop:cart:42', '{"items":2}', 'EX', '3600']);
 * ```
 *
 * References: ADR-002; ADR-012; ADR-013; ADR-015; ADR-016; SPEC-001 §3.
 *
 * @api
 */
final readonly class RedisKeyValueClient implements KeyValueClient
{
    /**
     * @throws ConfigurationException for a prefix out of range
     */
    public function __construct(
        private RedisConnection $connection,
        private string $prefix = '',
        private ?EventDispatcherInterface $events = null,
    ) {
        if (preg_match('/\A[^\x00-\x20\x7F]{0,256}\z/', $prefix) !== 1) {
            throw InvalidOptionException::keyPrefix();
        }
    }

    // ── Keys ─────────────────────────────────────────────────────────────

    #[\Override]
    public function del(string ...$keys): int
    {
        return $this->integer(new Command('DEL', self::keys('DEL', $keys)));
    }

    #[\Override]
    public function exists(string ...$keys): int
    {
        return $this->integer(new Command('EXISTS', self::keys('EXISTS', $keys)));
    }

    #[\Override]
    public function expire(string $key, int $seconds): bool
    {
        return $this->boolean(new Command('EXPIRE', [new Key($key), $seconds]));
    }

    #[\Override]
    public function ttl(string $key): int
    {
        return $this->integer(new Command('TTL', [new Key($key)]));
    }

    #[\Override]
    public function pttl(string $key): int
    {
        return $this->integer(new Command('PTTL', [new Key($key)]));
    }

    #[\Override]
    public function scan(string $pattern = '*', int $count = 100): iterable
    {
        self::count('SCAN', $count);

        // The prefix is matched literally: its glob characters are escaped.
        return $this->keysMatching(addcslashes($this->prefix, '\\*?[]') . $pattern, $count);
    }

    // ── Strings ──────────────────────────────────────────────────────────

    #[\Override]
    public function get(string $key): ?string
    {
        return $this->nullableString(new Command('GET', [new Key($key)]));
    }

    #[\Override]
    public function set(string $key, string $value, ?int $ttl = null): void
    {
        $this->status(new Command('SET', [new Key($key), $value, ...self::expiry($ttl)]));
    }

    #[\Override]
    public function setNx(string $key, string $value, ?int $ttl = null): bool
    {
        $reply = $this->send(new Command('SET', [new Key($key), $value, 'NX', ...self::expiry($ttl)]));

        if ($reply === null) {
            return false;
        }

        Replies::status('SET', $reply);

        return true;
    }

    #[\Override]
    public function getDel(string $key): ?string
    {
        return $this->nullableString(new Command('GETDEL', [new Key($key)]));
    }

    #[\Override]
    public function mget(string ...$keys): array
    {
        return Replies::nullableStrings('MGET', $this->send(new Command('MGET', self::keys('MGET', $keys))));
    }

    #[\Override]
    public function mset(array $values): void
    {
        $this->status(new Command('MSET', self::pairs(command: 'MSET', pairs: $values, keyed: true)));
    }

    #[\Override]
    public function incr(string $key): int
    {
        return $this->integer(new Command('INCR', [new Key($key)]));
    }

    #[\Override]
    public function incrBy(string $key, int $increment): int
    {
        return $this->integer(new Command('INCRBY', [new Key($key), $increment]));
    }

    #[\Override]
    public function incrByFloat(string $key, float $increment): float
    {
        return $this->float(new Command('INCRBYFLOAT', [new Key($key), $increment]));
    }

    #[\Override]
    public function decr(string $key): int
    {
        return $this->integer(new Command('DECR', [new Key($key)]));
    }

    #[\Override]
    public function decrBy(string $key, int $decrement): int
    {
        return $this->integer(new Command('DECRBY', [new Key($key), $decrement]));
    }

    #[\Override]
    public function append(string $key, string $value): int
    {
        return $this->integer(new Command('APPEND', [new Key($key), $value]));
    }

    #[\Override]
    public function strlen(string $key): int
    {
        return $this->integer(new Command('STRLEN', [new Key($key)]));
    }

    #[\Override]
    public function getRange(string $key, int $start, int $end): string
    {
        return Replies::string('GETRANGE', $this->send(new Command('GETRANGE', [new Key($key), $start, $end])));
    }

    #[\Override]
    public function setRange(string $key, int $offset, string $value): int
    {
        if ($offset < 0) {
            throw InvalidCommandArgumentException::negativeOffset('SETRANGE');
        }

        return $this->integer(new Command('SETRANGE', [new Key($key), $offset, $value]));
    }

    // ── Hashes ───────────────────────────────────────────────────────────

    #[\Override]
    public function hGet(string $key, string $field): ?string
    {
        return $this->nullableString(new Command('HGET', [new Key($key), $field]));
    }

    #[\Override]
    public function hSet(string $key, string $field, string $value): int
    {
        return $this->integer(new Command('HSET', [new Key($key), $field, $value]));
    }

    #[\Override]
    public function hMSet(string $key, array $values): int
    {
        return $this->integer(new Command('HSET', [new Key($key), ...self::pairs(command: 'HSET', pairs: $values, keyed: false)]));
    }

    #[\Override]
    public function hSetNx(string $key, string $field, string $value): bool
    {
        return $this->boolean(new Command('HSETNX', [new Key($key), $field, $value]));
    }

    #[\Override]
    public function hGetAll(string $key): array
    {
        return Replies::map('HGETALL', $this->send(new Command('HGETALL', [new Key($key)])));
    }

    #[\Override]
    public function hMGet(string $key, string ...$fields): array
    {
        $fields = self::some(command: 'HMGET', values: $fields, missing: InvalidCommandArgumentException::noFields(...));
        $values = Replies::nullableStrings('HMGET', $this->send(new Command('HMGET', [new Key($key), ...$fields])));

        if (count($values) !== count($fields)) {
            throw UnexpectedKeyValueReplyException::forCommand(command: 'HMGET', expected: ReplyShape::OneValuePerField, reply: $values);
        }

        return array_combine($fields, $values);
    }

    #[\Override]
    public function hDel(string $key, string ...$fields): int
    {
        return $this->integer(new Command('HDEL', [new Key($key), ...self::some(command: 'HDEL', values: $fields, missing: InvalidCommandArgumentException::noFields(...))]));
    }

    #[\Override]
    public function hExists(string $key, string $field): bool
    {
        return $this->boolean(new Command('HEXISTS', [new Key($key), $field]));
    }

    #[\Override]
    public function hIncrBy(string $key, string $field, int $increment): int
    {
        return $this->integer(new Command('HINCRBY', [new Key($key), $field, $increment]));
    }

    #[\Override]
    public function hIncrByFloat(string $key, string $field, float $increment): float
    {
        return $this->float(new Command('HINCRBYFLOAT', [new Key($key), $field, $increment]));
    }

    #[\Override]
    public function hKeys(string $key): array
    {
        return $this->strings(new Command('HKEYS', [new Key($key)]));
    }

    #[\Override]
    public function hVals(string $key): array
    {
        return $this->strings(new Command('HVALS', [new Key($key)]));
    }

    #[\Override]
    public function hLen(string $key): int
    {
        return $this->integer(new Command('HLEN', [new Key($key)]));
    }

    #[\Override]
    public function hExpire(string $key, int $seconds, string ...$fields): array
    {
        $fields = self::some(command: 'HEXPIRE', values: $fields, missing: InvalidCommandArgumentException::noFields(...));

        return $this->integers(new Command('HEXPIRE', [new Key($key), $seconds, 'FIELDS', count($fields), ...$fields]));
    }

    #[\Override]
    public function hTtl(string $key, string ...$fields): array
    {
        $fields = self::some(command: 'HTTL', values: $fields, missing: InvalidCommandArgumentException::noFields(...));

        return $this->integers(new Command('HTTL', [new Key($key), 'FIELDS', count($fields), ...$fields]));
    }

    #[\Override]
    public function hScan(string $key, string $pattern = '*', int $count = 100): iterable
    {
        self::count('HSCAN', $count);

        return $this->fieldsMatching(key: $key, pattern: $pattern, count: $count);
    }

    // ── Lists ────────────────────────────────────────────────────────────

    #[\Override]
    public function lPush(string $key, string ...$values): int
    {
        return $this->integer(new Command('LPUSH', [new Key($key), ...self::some(command: 'LPUSH', values: $values, missing: InvalidCommandArgumentException::noValues(...))]));
    }

    #[\Override]
    public function rPush(string $key, string ...$values): int
    {
        return $this->integer(new Command('RPUSH', [new Key($key), ...self::some(command: 'RPUSH', values: $values, missing: InvalidCommandArgumentException::noValues(...))]));
    }

    #[\Override]
    public function lPop(string $key): ?string
    {
        return $this->nullableString(new Command('LPOP', [new Key($key)]));
    }

    #[\Override]
    public function rPop(string $key): ?string
    {
        return $this->nullableString(new Command('RPOP', [new Key($key)]));
    }

    #[\Override]
    public function lRange(string $key, int $start, int $stop): array
    {
        return $this->strings(new Command('LRANGE', [new Key($key), $start, $stop]));
    }

    #[\Override]
    public function lLen(string $key): int
    {
        return $this->integer(new Command('LLEN', [new Key($key)]));
    }

    #[\Override]
    public function lIndex(string $key, int $index): ?string
    {
        return $this->nullableString(new Command('LINDEX', [new Key($key), $index]));
    }

    #[\Override]
    public function lInsert(string $key, ListPosition $position, string $pivot, string $value): int
    {
        return $this->integer(new Command('LINSERT', [new Key($key), $position->value, $pivot, $value]));
    }

    #[\Override]
    public function lRem(string $key, int $count, string $value): int
    {
        return $this->integer(new Command('LREM', [new Key($key), $count, $value]));
    }

    #[\Override]
    public function lSet(string $key, int $index, string $value): void
    {
        $this->status(new Command('LSET', [new Key($key), $index, $value]));
    }

    #[\Override]
    public function lTrim(string $key, int $start, int $stop): void
    {
        $this->status(new Command('LTRIM', [new Key($key), $start, $stop]));
    }

    #[\Override]
    public function blPop(array $keys, float $timeout): ?array
    {
        return $this->blockingPop(command: 'BLPOP', keys: $keys, timeout: $timeout);
    }

    #[\Override]
    public function brPop(array $keys, float $timeout): ?array
    {
        return $this->blockingPop(command: 'BRPOP', keys: $keys, timeout: $timeout);
    }

    // ── Sets ─────────────────────────────────────────────────────────────

    #[\Override]
    public function sAdd(string $key, string ...$members): int
    {
        return $this->integer(new Command('SADD', [new Key($key), ...self::some(command: 'SADD', values: $members, missing: InvalidCommandArgumentException::noMembers(...))]));
    }

    #[\Override]
    public function sRem(string $key, string ...$members): int
    {
        return $this->integer(new Command('SREM', [new Key($key), ...self::some(command: 'SREM', values: $members, missing: InvalidCommandArgumentException::noMembers(...))]));
    }

    #[\Override]
    public function sMembers(string $key): array
    {
        return $this->strings(new Command('SMEMBERS', [new Key($key)]));
    }

    #[\Override]
    public function sIsMember(string $key, string $member): bool
    {
        return $this->boolean(new Command('SISMEMBER', [new Key($key), $member]));
    }

    #[\Override]
    public function sCard(string $key): int
    {
        return $this->integer(new Command('SCARD', [new Key($key)]));
    }

    #[\Override]
    public function sDiff(string ...$keys): array
    {
        return $this->strings(new Command('SDIFF', self::keys('SDIFF', $keys)));
    }

    #[\Override]
    public function sInter(string ...$keys): array
    {
        return $this->strings(new Command('SINTER', self::keys('SINTER', $keys)));
    }

    #[\Override]
    public function sUnion(string ...$keys): array
    {
        return $this->strings(new Command('SUNION', self::keys('SUNION', $keys)));
    }

    #[\Override]
    public function sPop(string $key, int $count = 1): array
    {
        self::count('SPOP', $count);

        return $this->strings(new Command('SPOP', [new Key($key), $count]));
    }

    #[\Override]
    public function sRandMember(string $key, int $count = 1): array
    {
        return $this->strings(new Command('SRANDMEMBER', [new Key($key), $count]));
    }

    #[\Override]
    public function sScan(string $key, string $pattern = '*', int $count = 100): iterable
    {
        self::count('SSCAN', $count);

        return $this->membersMatching(key: $key, pattern: $pattern, count: $count);
    }

    // ── Sorted sets ──────────────────────────────────────────────────────

    #[\Override]
    public function zAdd(string $key, array $scores): int
    {
        if ($scores === []) {
            throw InvalidCommandArgumentException::noMembers('ZADD');
        }

        $arguments = [new Key($key)];

        foreach ($scores as $member => $score) {
            $arguments[] = $score;
            $arguments[] = $member;
        }

        return $this->integer(new Command('ZADD', $arguments));
    }

    #[\Override]
    public function zRem(string $key, string ...$members): int
    {
        return $this->integer(new Command('ZREM', [new Key($key), ...self::some(command: 'ZREM', values: $members, missing: InvalidCommandArgumentException::noMembers(...))]));
    }

    #[\Override]
    public function zScore(string $key, string $member): ?float
    {
        return Replies::nullableFloat('ZSCORE', $this->send(new Command('ZSCORE', [new Key($key), $member])));
    }

    #[\Override]
    public function zIncrBy(string $key, float $increment, string $member): float
    {
        return $this->float(new Command('ZINCRBY', [new Key($key), $increment, $member]));
    }

    #[\Override]
    public function zCard(string $key): int
    {
        return $this->integer(new Command('ZCARD', [new Key($key)]));
    }

    #[\Override]
    public function zCount(string $key, string $min, string $max): int
    {
        return $this->integer(new Command('ZCOUNT', [new Key($key), self::bound('ZCOUNT', $min), self::bound('ZCOUNT', $max)]));
    }

    #[\Override]
    public function zRank(string $key, string $member): ?int
    {
        return Replies::nullableInteger('ZRANK', $this->send(new Command('ZRANK', [new Key($key), $member])));
    }

    #[\Override]
    public function zRevRank(string $key, string $member): ?int
    {
        return Replies::nullableInteger('ZREVRANK', $this->send(new Command('ZREVRANK', [new Key($key), $member])));
    }

    #[\Override]
    public function zRange(string $key, int $start, int $stop): array
    {
        return $this->strings(new Command('ZRANGE', [new Key($key), $start, $stop]));
    }

    #[\Override]
    public function zRangeWithScores(string $key, int $start, int $stop): array
    {
        return Replies::scores('ZRANGE', $this->send(new Command('ZRANGE', [new Key($key), $start, $stop, 'WITHSCORES'])));
    }

    #[\Override]
    public function zRevRange(string $key, int $start, int $stop): array
    {
        return $this->strings(new Command('ZREVRANGE', [new Key($key), $start, $stop]));
    }

    #[\Override]
    public function zRevRangeWithScores(string $key, int $start, int $stop): array
    {
        return Replies::scores('ZREVRANGE', $this->send(new Command('ZREVRANGE', [new Key($key), $start, $stop, 'WITHSCORES'])));
    }

    #[\Override]
    public function zRangeByScore(string $key, string $min, string $max, ?Limit $limit = null): array
    {
        return $this->strings(new Command('ZRANGEBYSCORE', [new Key($key), self::bound('ZRANGEBYSCORE', $min), self::bound('ZRANGEBYSCORE', $max), ...self::limit($limit)]));
    }

    #[\Override]
    public function zRevRangeByScore(string $key, string $max, string $min, ?Limit $limit = null): array
    {
        return $this->strings(new Command('ZREVRANGEBYSCORE', [new Key($key), self::bound('ZREVRANGEBYSCORE', $max), self::bound('ZREVRANGEBYSCORE', $min), ...self::limit($limit)]));
    }

    #[\Override]
    public function zPopMin(string $key, int $count = 1): array
    {
        self::count('ZPOPMIN', $count);

        return Replies::scores('ZPOPMIN', $this->send(new Command('ZPOPMIN', [new Key($key), $count])));
    }

    #[\Override]
    public function zPopMax(string $key, int $count = 1): array
    {
        self::count('ZPOPMAX', $count);

        return Replies::scores('ZPOPMAX', $this->send(new Command('ZPOPMAX', [new Key($key), $count])));
    }

    #[\Override]
    public function zUnionStore(string $destination, array $keys, ?array $weights = null, ?Aggregate $aggregate = null): int
    {
        $sources = self::sources(command: 'ZUNIONSTORE', destination: $destination, keys: $keys);

        return $this->integer(new Command('ZUNIONSTORE', [...$sources, ...self::weights(command: 'ZUNIONSTORE', weights: $weights, keys: count($keys)), ...self::aggregate($aggregate)]));
    }

    #[\Override]
    public function zInterStore(string $destination, array $keys, ?array $weights = null, ?Aggregate $aggregate = null): int
    {
        $sources = self::sources(command: 'ZINTERSTORE', destination: $destination, keys: $keys);

        return $this->integer(new Command('ZINTERSTORE', [...$sources, ...self::weights(command: 'ZINTERSTORE', weights: $weights, keys: count($keys)), ...self::aggregate($aggregate)]));
    }

    #[\Override]
    public function zScan(string $key, string $pattern = '*', int $count = 100): iterable
    {
        self::count('ZSCAN', $count);

        return $this->scoresMatching(key: $key, pattern: $pattern, count: $count);
    }

    // ── Streams ──────────────────────────────────────────────────────────

    #[\Override]
    public function xAdd(string $key, array $fields, string $id = '*', ?StreamTrim $trim = null): string
    {
        $fields = self::pairs(command: 'XADD', pairs: $fields, keyed: false);

        return Replies::string('XADD', $this->send(new Command('XADD', [new Key($key), ...self::trim($trim), $id, ...$fields])));
    }

    #[\Override]
    public function xLen(string $key): int
    {
        return $this->integer(new Command('XLEN', [new Key($key)]));
    }

    #[\Override]
    public function xRange(string $key, string $start = '-', string $end = '+', ?int $count = null): array
    {
        return Replies::entries('XRANGE', $this->send(new Command('XRANGE', [new Key($key), $start, $end, ...self::countOption('XRANGE', $count)])));
    }

    #[\Override]
    public function xRevRange(string $key, string $end = '+', string $start = '-', ?int $count = null): array
    {
        return Replies::entries('XREVRANGE', $this->send(new Command('XREVRANGE', [new Key($key), $end, $start, ...self::countOption('XREVRANGE', $count)])));
    }

    #[\Override]
    public function xRead(array $streams, ?int $count = null, ?int $blockMs = null): array
    {
        $options = [...self::countOption('XREAD', $count), ...self::blockOption('XREAD', $blockMs)];

        return $this->streams('XREAD', new Command('XREAD', [...$options, ...self::streamArguments('XREAD', $streams)]));
    }

    #[\Override]
    public function xGroupCreate(string $key, string $group, string $id = '$', bool $mkStream = false): bool
    {
        try {
            $this->status(new Command('XGROUP', ['CREATE', new Key($key), $group, $id, ...($mkStream ? ['MKSTREAM'] : [])]));
        } catch (KeyValueCommandFailedException $error) {
            if ($error->kind === 'BUSYGROUP') {
                return false;
            }

            throw $error;
        }

        return true;
    }

    #[\Override]
    public function xGroupDestroy(string $key, string $group): bool
    {
        return $this->boolean(new Command('XGROUP', ['DESTROY', new Key($key), $group]));
    }

    #[\Override]
    public function xReadGroup(Consumer $consumer, array $streams, ?StreamReadOptions $options = null): array
    {
        $options ??= new StreamReadOptions();
        $arguments = [
            'GROUP', $consumer->group, $consumer->name,
            ...self::countOption('XREADGROUP', $options->count),
            ...self::blockOption('XREADGROUP', $options->blockMs),
            ...($options->noAck ? ['NOACK'] : []),
            ...self::streamArguments('XREADGROUP', $streams),
        ];

        return $this->streams('XREADGROUP', new Command('XREADGROUP', $arguments));
    }

    #[\Override]
    public function xAck(string $key, string $group, string ...$ids): int
    {
        return $this->integer(new Command('XACK', [new Key($key), $group, ...self::some(command: 'XACK', values: $ids, missing: InvalidCommandArgumentException::noIds(...))]));
    }

    #[\Override]
    public function xPending(string $key, string $group, ?PendingRange $range = null): array
    {
        $range ??= new PendingRange();
        $arguments = [new Key($key), $group, $range->start, $range->end, $range->count, ...($range->consumer === null ? [] : [$range->consumer])];

        return Replies::pending('XPENDING', $this->send(new Command('XPENDING', $arguments)));
    }

    #[\Override]
    public function xClaim(string $key, Consumer $consumer, int $minIdleMs, string ...$ids): array
    {
        if ($minIdleMs < 0) {
            throw InvalidCommandArgumentException::negativeMinIdleTime();
        }

        $ids = self::some(command: 'XCLAIM', values: $ids, missing: InvalidCommandArgumentException::noIds(...));

        return Replies::entries('XCLAIM', $this->send(new Command('XCLAIM', [new Key($key), $consumer->group, $consumer->name, $minIdleMs, ...$ids])));
    }

    #[\Override]
    public function xTrim(string $key, StreamTrim $trim): int
    {
        return $this->integer(new Command('XTRIM', [new Key($key), ...self::trim($trim)]));
    }

    #[\Override]
    public function xInfo(string $key): StreamInfo
    {
        return Replies::streamInfo('XINFO STREAM', $this->send(new Command('XINFO', ['STREAM', new Key($key)])));
    }

    // ── Scripts ──────────────────────────────────────────────────────────

    #[\Override]
    public function eval(string $script, array $keys = [], array $arguments = []): bool|int|string|array|null
    {
        return $this->send(new Command('EVAL', [$script, count($keys), ...self::keyList($keys), ...$arguments]));
    }

    #[\Override]
    public function evalSha(string $sha1, array $keys = [], array $arguments = []): bool|int|string|array|null
    {
        if (preg_match('/\A[0-9a-fA-F]{40}\z/', $sha1) !== 1) {
            throw InvalidCommandArgumentException::scriptSha1();
        }

        return $this->send(new Command('EVALSHA', [$sha1, count($keys), ...self::keyList($keys), ...$arguments]));
    }

    #[\Override]
    public function scriptLoad(string $script): string
    {
        $sha1 = Replies::string('SCRIPT LOAD', $this->send(new Command('SCRIPT', ['LOAD', $script])));

        if (preg_match('/\A[0-9a-f]{40}\z/', $sha1) !== 1) {
            throw UnexpectedKeyValueReplyException::forCommand(command: 'SCRIPT LOAD', expected: ReplyShape::ScriptSha1, reply: $sha1);
        }

        return $sha1;
    }

    #[\Override]
    public function scriptExists(string ...$sha1s): array
    {
        $sha1s = self::some(command: 'SCRIPT EXISTS', values: $sha1s, missing: InvalidCommandArgumentException::noSha1s(...));
        $flags = Replies::values('SCRIPT EXISTS', $this->send(new Command('SCRIPT', ['EXISTS', ...$sha1s])));

        return array_map(static fn(mixed $flag): bool => Replies::boolean('SCRIPT EXISTS', $flag), $flags);
    }

    // ── Server ───────────────────────────────────────────────────────────

    #[\Override]
    public function ping(): bool
    {
        try {
            $reply = $this->send(new Command('PING'));
        } catch (NoSqlException) {
            return false;
        }

        return $reply === true || $reply === 'PONG';
    }

    #[\Override]
    public function info(?string $section = null): array
    {
        if ($section !== null && preg_match('/\A[A-Za-z0-9_]+\z/', $section) !== 1) {
            throw InvalidCommandArgumentException::infoSection();
        }

        return Replies::info('INFO', $this->send(new Command('INFO', $section === null ? [] : [$section])));
    }

    #[\Override]
    public function dbSize(): int
    {
        $this->refuseUnderPrefix('DBSIZE');

        return $this->integer(new Command('DBSIZE'));
    }

    #[\Override]
    public function flushDb(bool $async = false): void
    {
        $this->refuseUnderPrefix('FLUSHDB');
        $this->status(new Command('FLUSHDB', $async ? ['ASYNC'] : []));
    }

    #[\Override]
    public function time(): array
    {
        return Replies::time('TIME', $this->send(new Command('TIME')));
    }

    // ── Pub/sub, transactions, generic commands ──────────────────────────

    #[\Override]
    public function publish(string $channel, string $message): int
    {
        return $this->integer(new Command('PUBLISH', [new Key($channel), $message]));
    }

    #[\Override]
    public function watch(string ...$keys): void
    {
        $this->status(new Command('WATCH', self::keys('WATCH', $keys)));
    }

    #[\Override]
    public function unwatch(): void
    {
        $this->status(new Command('UNWATCH'));
    }

    #[\Override]
    public function transaction(Command ...$commands): array
    {
        if ($commands === []) {
            throw InvalidCommandArgumentException::emptyTransaction();
        }

        $started = microtime(true);
        $reply = $this->multi($started);

        try {
            $this->events?->dispatch(new CommandExecuted('MULTI', self::since($started)));
            Replies::status('MULTI', $reply);

            foreach ($commands as $command) {
                Replies::queued(command: $command->name, reply: $this->send($command));
            }
        } catch (Throwable $error) {
            // The server refused to queue a command, or a listener of the events threw: leave MULTI before reporting it.
            $this->discard();

            throw $error;
        }

        return $this->exec(count($commands));
    }

    #[\Override]
    public function execute(Command $command): bool|int|string|array|null
    {
        return $this->send($command);
    }

    // ── Sending ──────────────────────────────────────────────────────────

    /** @return true|int|string|list<mixed>|null */
    private function send(Command $command): bool|int|string|array|null
    {
        $arguments = array_map($this->encode(...), $command->arguments);
        $started = microtime(true);

        try {
            $reply = $this->connection->execute($command->name, $arguments);
        } catch (NoSqlException $error) {
            $this->events?->dispatch(new CommandFailed(command: $command->name, durationMs: self::since($started), exception: $error));

            throw $error;
        }

        $this->events?->dispatch(new CommandExecuted($command->name, self::since($started)));

        return $reply;
    }

    private function encode(float|int|string|Key $argument): string
    {
        return match (true) {
            $argument instanceof Key => $this->prefix . $argument->name,
            is_float($argument) => self::number($argument),
            default => (string) $argument,
        };
    }

    /** @return list<mixed> */
    private function exec(int $queued): array
    {
        try {
            $replies = $this->send(new Command('EXEC'));
        } catch (CommandFailedException $error) {
            throw TransactionFailedException::queuedCommandFailed($queued, $error);
        }

        return $replies === null ? throw TransactionAbortedException::watchedKeyChanged() : Replies::values('EXEC', $replies);
    }

    /**
     * MULTI, with the event of its failure only. The caller dispatches the
     * event of its success where a listener that throws can no longer leave
     * the transaction open: open, it would take the next commands.
     *
     * @return true|int|string|list<mixed>|null
     */
    private function multi(float $started): bool|int|string|array|null
    {
        try {
            return $this->connection->execute('MULTI', []);
        } catch (NoSqlException $error) {
            $this->events?->dispatch(new CommandFailed(command: 'MULTI', durationMs: self::since($started), exception: $error));

            throw $error;
        }
    }

    private function discard(): void
    {
        try {
            $this->send(new Command('DISCARD'));
        } catch (Throwable) {
            // The connection is gone, and the queued commands with it; or a listener threw after DISCARD ran.
        }
    }

    private function refuseUnderPrefix(string $command): void
    {
        if ($this->prefix !== '') {
            throw RefusedUnderPrefixException::forCommand($command, $this->prefix);
        }
    }

    // ── Decoding ─────────────────────────────────────────────────────────

    private function integer(Command $command): int
    {
        return Replies::integer($command->name, $this->send($command));
    }

    private function boolean(Command $command): bool
    {
        return Replies::boolean($command->name, $this->send($command));
    }

    private function status(Command $command): void
    {
        Replies::status($command->name, $this->send($command));
    }

    private function nullableString(Command $command): ?string
    {
        return Replies::nullableString($command->name, $this->send($command));
    }

    private function float(Command $command): float
    {
        return Replies::float($command->name, $this->send($command));
    }

    /** @return list<string> */
    private function strings(Command $command): array
    {
        return Replies::strings($command->name, $this->send($command));
    }

    /** @return list<int> */
    private function integers(Command $command): array
    {
        return Replies::integers($command->name, $this->send($command));
    }

    /** @return array<array-key, array<string, array<array-key, string>>> */
    private function streams(string $name, Command $command): array
    {
        $streams = [];

        foreach (Replies::streams($name, $this->send($command)) as [$stream, $entries]) {
            $streams[$this->strip(command: $name, key: $stream)] = $entries;
        }

        return $streams;
    }

    /**
     * @param list<string> $keys
     *
     * @return array{string, string}|null
     */
    private function blockingPop(string $command, array $keys, float $timeout): ?array
    {
        if (!is_finite($timeout) || $timeout < 0.0) {
            throw InvalidCommandArgumentException::negativeTimeout($command);
        }

        // A whole number of seconds is written without a fraction, which Redis before 6.0 requires.
        $reply = $this->send(new Command($command, [...self::keys($command, $keys), $timeout]));

        if ($reply === null) {
            return null;
        }

        $pair = Replies::strings($command, $reply);

        if (count($pair) !== 2) {
            throw UnexpectedKeyValueReplyException::forCommand(command: $command, expected: ReplyShape::KeyAndElement, reply: $pair);
        }

        return [$this->strip(command: $command, key: $pair[0]), $pair[1]];
    }

    private function strip(string $command, string $key): string
    {
        if (!str_starts_with($key, $this->prefix)) {
            throw UnexpectedKeyValueReplyException::forCommand(command: $command, expected: ReplyShape::KeyUnderPrefix, reply: $key);
        }

        return substr($key, strlen($this->prefix));
    }

    // ── Iteration ────────────────────────────────────────────────────────

    /** @return \Generator<int, string> */
    private function keysMatching(string $match, int $count): \Generator
    {
        foreach ($this->pages(command: 'SCAN', key: null, pattern: $match, count: $count) as $page) {
            foreach ($page as $key) {
                yield $this->strip(command: 'SCAN', key: $key);
            }
        }
    }

    /** @return \Generator<array-key, string> */
    private function fieldsMatching(string $key, string $pattern, int $count): \Generator
    {
        foreach ($this->pages(command: 'HSCAN', key: new Key($key), pattern: $pattern, count: $count) as $page) {
            yield from Replies::map('HSCAN', $page);
        }
    }

    /** @return \Generator<int, string> */
    private function membersMatching(string $key, string $pattern, int $count): \Generator
    {
        foreach ($this->pages(command: 'SSCAN', key: new Key($key), pattern: $pattern, count: $count) as $page) {
            foreach ($page as $member) {
                yield $member;
            }
        }
    }

    /** @return \Generator<array-key, float> */
    private function scoresMatching(string $key, string $pattern, int $count): \Generator
    {
        foreach ($this->pages(command: 'ZSCAN', key: new Key($key), pattern: $pattern, count: $count) as $page) {
            yield from Replies::scores('ZSCAN', $page);
        }
    }

    /** @return \Generator<int, list<string>> */
    private function pages(string $command, ?Key $key, string $pattern, int $count): \Generator
    {
        $cursor = '0';

        do {
            $arguments = [...($key === null ? [] : [$key]), $cursor, 'MATCH', $pattern, 'COUNT', $count];
            [$cursor, $page] = Replies::scanPage($command, $this->send(new Command($command, $arguments)));

            yield $page;
        } while ($cursor !== '0');
    }

    // ── Arguments ────────────────────────────────────────────────────────

    /**
     * @param array<array-key, string> $names
     *
     * @return non-empty-list<Key>
     */
    private static function keys(string $command, array $names): array
    {
        $keys = self::keyList($names);

        if ($keys === []) {
            throw InvalidCommandArgumentException::noKeys($command);
        }

        return $keys;
    }

    /**
     * @param array<array-key, int|string> $names integers for the decimal names PHP turned into array keys
     *
     * @return list<Key>
     */
    private static function keyList(array $names): array
    {
        $keys = [];

        foreach ($names as $name) {
            $keys[] = new Key((string) $name);
        }

        return $keys;
    }

    /**
     * @param array<array-key, string>                            $values
     * @param Closure(string): InvalidCommandArgumentException $missing the rule an empty list breaks
     *
     * @return non-empty-list<string>
     */
    private static function some(string $command, array $values, Closure $missing): array
    {
        if ($values === []) {
            throw $missing($command);
        }

        return array_values($values);
    }

    /**
     * @param array<array-key, string> $pairs
     *
     * @return non-empty-list<int|string|Key> name, value, name, value…, with names as Key when `$keyed`
     */
    private static function pairs(string $command, array $pairs, bool $keyed): array
    {
        if ($pairs === []) {
            throw InvalidCommandArgumentException::noPairs($command);
        }

        $arguments = [];

        foreach ($pairs as $name => $value) {
            $arguments[] = $keyed ? new Key((string) $name) : $name;
            $arguments[] = $value;
        }

        return $arguments;
    }

    /**
     * @param array<array-key, string> $streams
     *
     * @return list<string|Key> the stream keys, then their ids
     */
    private static function streamArguments(string $command, array $streams): array
    {
        if ($streams === []) {
            throw InvalidCommandArgumentException::noStreams($command);
        }

        return ['STREAMS', ...self::keyList(array_keys($streams)), ...array_values($streams)];
    }

    /**
     * @param list<string> $keys
     *
     * @return list<int|Key> the destination, the number of sources and the sources
     */
    private static function sources(string $command, string $destination, array $keys): array
    {
        $sources = self::keys($command, $keys);

        return [new Key($destination), count($sources), ...$sources];
    }

    /**
     * @param list<float|int>|null $weights
     *
     * @return list<float|int|string>
     */
    private static function weights(string $command, ?array $weights, int $keys): array
    {
        if ($weights === null) {
            return [];
        }

        if (count($weights) !== $keys) {
            throw InvalidCommandArgumentException::weightPerKey($command);
        }

        return ['WEIGHTS', ...$weights];
    }

    /** @return list<string> */
    private static function aggregate(?Aggregate $aggregate): array
    {
        return $aggregate === null ? [] : ['AGGREGATE', $aggregate->value];
    }

    /** @return list<int|string> */
    private static function expiry(?int $ttl): array
    {
        if ($ttl === null) {
            return [];
        }

        if ($ttl < 1) {
            throw InvalidCommandArgumentException::ttlBelowOneSecond();
        }

        return ['EX', $ttl];
    }

    /** @return list<int|string> */
    private static function trim(?StreamTrim $trim): array
    {
        return $trim === null ? [] : ['MAXLEN', ...($trim->approximate ? ['~'] : []), $trim->maxLen];
    }

    /** @return list<int|string> */
    private static function limit(?Limit $limit): array
    {
        return $limit === null ? [] : ['LIMIT', $limit->offset, $limit->count];
    }

    /** @return list<int|string> */
    private static function countOption(string $command, ?int $count): array
    {
        if ($count === null) {
            return [];
        }

        self::count($command, $count);

        return ['COUNT', $count];
    }

    /** @return list<int|string> */
    private static function blockOption(string $command, ?int $blockMs): array
    {
        if ($blockMs === null) {
            return [];
        }

        if ($blockMs < 0) {
            throw InvalidCommandArgumentException::negativeBlock($command);
        }

        return ['BLOCK', $blockMs];
    }

    private static function count(string $command, int $count): void
    {
        if ($count < 1) {
            throw InvalidCommandArgumentException::countBelowOne($command);
        }
    }

    private static function bound(string $command, string $bound): string
    {
        if (preg_match('/\A\(?(?:[+-]?inf|[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?)\z/i', $bound) !== 1) {
            throw InvalidCommandArgumentException::scoreBound($command);
        }

        return $bound;
    }

    private static function number(float $value): string
    {
        return match (true) {
            $value === INF => '+inf',
            $value === -INF => '-inf',
            default => json_encode($value, JSON_THROW_ON_ERROR),
        };
    }

    private static function since(float $started): float
    {
        return (microtime(true) - $started) * 1_000.0;
    }
}
