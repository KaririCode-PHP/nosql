<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

use KaririCode\NoSql\Enum\ListPosition;

// ── Contract: ListCommands ───────────────────────────────────────────
// Commands on lists: both ends, ranges, blocking pops.
// ─────────────────────────────────────────────────────────────────────

/**
 * Pushes, pops and reads list elements. The blocking pops wait up to
 * `$timeout` seconds (0 waits for ever) and return the key that served
 * the element, without the client's prefix; the connection's read
 * timeout must be longer than the wait, or the driver gives up first.
 *
 * Preconditions: pushes take at least one value; blocking pops take at
 * least one key and a timeout that is not negative.
 *
 * Thread-safety: as the connection: one command at a time; a blocking
 * pop holds the connection until it returns.
 *
 * Side effects: network I/O; pushes, pops and writes change the store.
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
 *         return $command === 'BLPOP' ? ['jobs', 'job-1'] : 2;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $redis->rPush('jobs', 'job-1', 'job-2');
 *
 * assert($redis->blPop(['jobs'], 5.0) === ['jobs', 'job-1']);
 * ```
 *
 * References: ADR-002; Redis commands LPUSH, RPUSH, LPOP, RPOP, LRANGE,
 * LLEN, LINDEX, LINSERT, LREM, LSET, LTRIM, BLPOP, BRPOP.
 *
 * @api
 */
interface ListCommands
{
    /** @return int the length of the list after the push */
    public function lPush(string $key, string ...$values): int;

    /** @return int the length of the list after the push */
    public function rPush(string $key, string ...$values): int;

    public function lPop(string $key): ?string;

    public function rPop(string $key): ?string;

    /** @return list<string> */
    public function lRange(string $key, int $start, int $stop): array;

    public function lLen(string $key): int;

    public function lIndex(string $key, int $index): ?string;

    /** @return int the length after the insert; -1 when the pivot is not found, 0 when the key does not exist */
    public function lInsert(string $key, ListPosition $position, string $pivot, string $value): int;

    /** @return int the elements removed */
    public function lRem(string $key, int $count, string $value): int;

    public function lSet(string $key, int $index, string $value): void;

    public function lTrim(string $key, int $start, int $stop): void;

    /**
     * @param list<string> $keys
     *
     * @return array{string, string}|null the key and the element, or null when the wait ran out
     */
    public function blPop(array $keys, float $timeout): ?array;

    /**
     * @param list<string> $keys
     *
     * @return array{string, string}|null the key and the element, or null when the wait ran out
     */
    public function brPop(array $keys, float $timeout): ?array;
}
