<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

// ── Contract: HashCommands ───────────────────────────────────────────
// Commands on hashes: fields, counters, field expiry, iteration.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads and writes the fields of a hash. Maps come back as PHP arrays
 * keyed by field name; a field whose name is a decimal integer comes
 * back as an integer key, as it would in any PHP array, so the types say
 * `array-key`. `hExpire()` and `hTtl()` need Redis 7.4 or Valkey 9.0.
 *
 * Preconditions: `hMSet()` takes at least one pair; `hMGet()`, `hDel()`,
 * `hExpire()` and `hTtl()` take at least one field.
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
 *         return ['name', 'Ana', 'role', 'admin'];
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $user = $redis->hGetAll('user:1');
 *
 * assert($user === ['name' => 'Ana', 'role' => 'admin']);
 * ```
 *
 * References: ADR-002; ADR-014; Redis commands HGET, HSET, HSETNX,
 * HGETALL, HMGET, HDEL, HEXISTS, HINCRBY, HINCRBYFLOAT, HKEYS, HVALS,
 * HLEN, HEXPIRE, HTTL, HSCAN.
 *
 * @api
 */
interface HashCommands
{
    public function hGet(string $key, string $field): ?string;

    /** @return int 1 when the field is new, 0 when it was updated */
    public function hSet(string $key, string $field, string $value): int;

    /**
     * @param array<array-key, string> $values field => value
     *
     * @return int the fields added; updated ones do not count
     */
    public function hMSet(string $key, array $values): int;

    public function hSetNx(string $key, string $field, string $value): bool;

    /** @return array<array-key, string> field => value */
    public function hGetAll(string $key): array;

    /** @return array<array-key, ?string> field => value, null for a missing field */
    public function hMGet(string $key, string ...$fields): array;

    public function hDel(string $key, string ...$fields): int;

    public function hExists(string $key, string $field): bool;

    public function hIncrBy(string $key, string $field, int $increment): int;

    public function hIncrByFloat(string $key, string $field, float $increment): float;

    /** @return list<string> */
    public function hKeys(string $key): array;

    /** @return list<string> */
    public function hVals(string $key): array;

    public function hLen(string $key): int;

    /** @return list<int> per field: 1 set, 0 condition not met, 2 deleted at once, -2 no such field */
    public function hExpire(string $key, int $seconds, string ...$fields): array;

    /** @return list<int> per field: seconds left, -1 no expiry, -2 no such field */
    public function hTtl(string $key, string ...$fields): array;

    /** @return iterable<array-key, string> field => value, page by page */
    public function hScan(string $key, string $pattern = '*', int $count = 100): iterable;
}
