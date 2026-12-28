<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\KeyValue;

// ── Contract: SetCommands ────────────────────────────────────────────
// Commands on sets: members, algebra, random picks, iteration.
// ─────────────────────────────────────────────────────────────────────

/**
 * Adds, removes and reads set members, combines sets and picks members
 * at random. `sPop()` and `sRandMember()` always return a list, so the
 * result has one type whatever the count.
 *
 * Preconditions: `sAdd()`, `sRem()`, `sDiff()`, `sInter()` and `sUnion()`
 * take at least one member or key; `sPop()` takes a count of at least 1.
 *
 * Thread-safety: as the connection: one command at a time.
 *
 * Side effects: network I/O; `sAdd()`, `sRem()` and `sPop()` change the
 * store.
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
 *         return $command === 'SINTER' ? ['php'] : 2;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $redis->sAdd('tags:42', 'php', 'redis');
 *
 * assert($redis->sInter('tags:42', 'tags:43') === ['php']);
 * ```
 *
 * References: ADR-002; Redis commands SADD, SREM, SMEMBERS, SISMEMBER,
 * SCARD, SDIFF, SINTER, SUNION, SPOP, SRANDMEMBER, SSCAN.
 *
 * @api
 */
interface SetCommands
{
    /** @return int the members added */
    public function sAdd(string $key, string ...$members): int;

    /** @return int the members removed */
    public function sRem(string $key, string ...$members): int;

    /** @return list<string> */
    public function sMembers(string $key): array;

    public function sIsMember(string $key, string $member): bool;

    public function sCard(string $key): int;

    /** @return list<string> */
    public function sDiff(string ...$keys): array;

    /** @return list<string> */
    public function sInter(string ...$keys): array;

    /** @return list<string> */
    public function sUnion(string ...$keys): array;

    /** @return list<string> up to `$count` members, removed from the set */
    public function sPop(string $key, int $count = 1): array;

    /** @return list<string> distinct members for a positive count; a negative count may repeat them, as in Redis */
    public function sRandMember(string $key, int $count = 1): array;

    /** @return iterable<int, string> */
    public function sScan(string $key, string $pattern = '*', int $count = 100): iterable;
}
