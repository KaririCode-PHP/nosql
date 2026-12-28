<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

// ── Contract: StringCommands ─────────────────────────────────────────
// Commands on string values: reads, writes, counters, ranges.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads and writes string values, the counters stored in them and their
 * byte ranges. Values are strings, as Redis stores them: encode other
 * values before writing (ADR-014). `set()` and `setNx()` take an expiry
 * of at least one second, which Redis requires; `setNx()` with an expiry
 * is the usual way to take a lock.
 *
 * Preconditions: `mget()` takes at least one key, `mset()` at least one
 * pair; expiries are at least 1 second; offsets are not negative.
 *
 * Thread-safety: as the connection: one command at a time.
 *
 * Side effects: network I/O; the writes change the store.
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
 *         return match ($command) {
 *             'INCR' => 7,
 *             default => true,
 *         };
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $redis->set('greeting', 'hello', ttl: 60);
 *
 * assert($redis->setNx('lock:report', 'worker-1', ttl: 30));   // the lock is ours
 * assert($redis->incr('visits') === 7);
 * ```
 *
 * References: ADR-002; ADR-014; Redis commands GET, SET, GETDEL, MGET,
 * MSET, INCR, INCRBY, INCRBYFLOAT, DECR, DECRBY, APPEND, STRLEN,
 * GETRANGE, SETRANGE.
 *
 * @api
 */
interface StringCommands
{
    public function get(string $key): ?string;

    public function set(string $key, string $value, ?int $ttl = null): void;

    /** @return bool true when the key did not exist and was written */
    public function setNx(string $key, string $value, ?int $ttl = null): bool;

    public function getDel(string $key): ?string;

    /** @return list<?string> one value per key, null for a missing key or one that holds no string */
    public function mget(string ...$keys): array;

    /** @param array<array-key, string> $values key => value */
    public function mset(array $values): void;

    public function incr(string $key): int;

    public function incrBy(string $key, int $increment): int;

    public function incrByFloat(string $key, float $increment): float;

    public function decr(string $key): int;

    public function decrBy(string $key, int $decrement): int;

    /** @return int the length of the value after the append */
    public function append(string $key, string $value): int;

    public function strlen(string $key): int;

    public function getRange(string $key, int $start, int $end): string;

    /** @return int the length of the value after the write */
    public function setRange(string $key, int $offset, string $value): int;
}
