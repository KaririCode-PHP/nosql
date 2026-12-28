<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

// ── Contract: KeyCommands ────────────────────────────────────────────
// Commands that act on keys of any type: existence, expiry, iteration.
// ─────────────────────────────────────────────────────────────────────

/**
 * Deletes keys, checks them, sets and reads their expiry, and walks the
 * keyspace with SCAN. Keys are the caller's names: the client adds its
 * prefix before sending and strips it from the keys SCAN returns, and
 * SCAN only matches keys under the prefix.
 *
 * Preconditions: `del()` and `exists()` take at least one key; `scan()`
 * takes a count of at least 1.
 *
 * Thread-safety: as the connection: one command at a time.
 *
 * Side effects: network I/O; `del()` and `expire()` change the store.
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
 *         return $command === 'SCAN' ? ['0', ['shop:session:42']] : 1;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server, prefix: 'shop:');
 *
 * assert($redis->expire('session:42', 1800));
 * assert(iterator_to_array($redis->scan('session:*'), false) === ['session:42']);
 * ```
 *
 * References: ADR-002; ADR-015; Redis commands DEL, EXISTS, EXPIRE, TTL,
 * PTTL, SCAN.
 *
 * @api
 */
interface KeyCommands
{
    /** @return int the keys removed */
    public function del(string ...$keys): int;

    /** @return int how many of the keys exist, a key named twice counting twice */
    public function exists(string ...$keys): int;

    /** @return bool false when the key does not exist; a zero or negative expiry deletes it, as in Redis */
    public function expire(string $key, int $seconds): bool;

    /** @return int seconds left; -1 for a key with no expiry, -2 for a missing key */
    public function ttl(string $key): int;

    /** @return int milliseconds left; -1 for a key with no expiry, -2 for a missing key */
    public function pttl(string $key): int;

    /**
     * Walks the keys matching `$pattern` (a glob pattern under the client's
     * prefix), page by page, as the loop asks for them. SCAN may return a
     * key more than once when the keyspace changes during the walk.
     *
     * @return iterable<int, string>
     */
    public function scan(string $pattern = '*', int $count = 100): iterable;
}
