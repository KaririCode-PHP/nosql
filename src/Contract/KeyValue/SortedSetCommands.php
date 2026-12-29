<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

use KaririCode\NoSql\Enum\Aggregate;
use KaririCode\NoSql\ValueObject\Limit;

// ── Contract: SortedSetCommands ──────────────────────────────────────
// Commands on sorted sets: scores, ranks, ranges, pops, unions.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes and reads members ordered by score. Ranges that carry scores
 * have their own methods (`zRangeWithScores()`), so every method returns
 * one shape. Score bounds are strings in Redis syntax: `-inf`, `+inf`, a
 * number, or `(` before a number for an exclusive bound; anything else
 * is refused before it is sent. Scores come back as floats, including
 * `INF` and `-INF`. A Limit pages a range by score.
 *
 * Preconditions: `zAdd()` takes at least one member, with finite or
 * infinite scores but never NaN; `zRem()` at least one member; the
 * store variants at least one source key, with one weight per key when
 * weights are given; the pops a count of at least 1.
 *
 * Thread-safety: as the connection: one command at a time.
 *
 * Side effects: network I/O; `zAdd()`, `zRem()`, `zIncrBy()`, the pops
 * and the store variants change the store.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 *
 * // stands in for a Redis server: it answers as Redis would
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         return $command === 'ZADD' ? 2 : ['ana', '9500', 'bia', '8700'];
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $redis->zAdd('ranking', ['ana' => 9500, 'bia' => 8700]);
 * $top = $redis->zRevRangeWithScores('ranking', 0, 9);
 *
 * assert($top === ['ana' => 9500.0, 'bia' => 8700.0]);
 * ```
 *
 * References: ADR-002; Redis commands ZADD, ZREM, ZSCORE, ZINCRBY, ZCARD,
 * ZCOUNT, ZRANK, ZREVRANK, ZRANGE, ZREVRANGE, ZRANGEBYSCORE,
 * ZREVRANGEBYSCORE, ZPOPMIN, ZPOPMAX, ZUNIONSTORE, ZINTERSTORE, ZSCAN.
 *
 * @api
 */
interface SortedSetCommands
{
    /**
     * @param array<array-key, float|int> $scores member => score
     *
     * @return int the members added; updated scores do not count
     */
    public function zAdd(string $key, array $scores): int;

    public function zRem(string $key, string ...$members): int;

    public function zScore(string $key, string $member): ?float;

    public function zIncrBy(string $key, float $increment, string $member): float;

    public function zCard(string $key): int;

    public function zCount(string $key, string $min, string $max): int;

    public function zRank(string $key, string $member): ?int;

    public function zRevRank(string $key, string $member): ?int;

    /** @return list<string> */
    public function zRange(string $key, int $start, int $stop): array;

    /** @return array<array-key, float> member => score, lowest first */
    public function zRangeWithScores(string $key, int $start, int $stop): array;

    /** @return list<string> */
    public function zRevRange(string $key, int $start, int $stop): array;

    /** @return array<array-key, float> member => score, highest first */
    public function zRevRangeWithScores(string $key, int $start, int $stop): array;

    /** @return list<string> */
    public function zRangeByScore(string $key, string $min, string $max, ?Limit $limit = null): array;

    /** @return list<string> */
    public function zRevRangeByScore(string $key, string $max, string $min, ?Limit $limit = null): array;

    /** @return array<array-key, float> member => score, up to `$count` members, removed from the set */
    public function zPopMin(string $key, int $count = 1): array;

    /** @return array<array-key, float> member => score, up to `$count` members, removed from the set */
    public function zPopMax(string $key, int $count = 1): array;

    /**
     * @param list<string>          $keys
     * @param list<float|int>|null $weights one per key
     *
     * @return int the members of the stored set
     */
    public function zUnionStore(string $destination, array $keys, ?array $weights = null, ?Aggregate $aggregate = null): int;

    /**
     * @param list<string>          $keys
     * @param list<float|int>|null $weights one per key
     *
     * @return int the members of the stored set
     */
    public function zInterStore(string $destination, array $keys, ?array $weights = null, ?Aggregate $aggregate = null): int;

    /** @return iterable<array-key, float> member => score, page by page */
    public function zScan(string $key, string $pattern = '*', int $count = 100): iterable;
}
