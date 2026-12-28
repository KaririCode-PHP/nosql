<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: Aggregate ──────────────────────────────────────────────────
// How ZUNIONSTORE and ZINTERSTORE combine the scores of a member.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sum, minimum or maximum of a member's weighted scores across the
 * source sets, for `zUnionStore()` and `zInterStore()`; Redis sums when
 * none is given.
 *
 * ARFA 1.3 E-003: backed because the values are the keywords AGGREGATE
 * takes in the Redis protocol, sent as they are.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Enum\Aggregate;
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
 *         return $arguments === ['ranking:all', '2', 'ranking:a', 'ranking:b', 'AGGREGATE', 'MAX'] ? 3 : 0;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $members = $redis->zUnionStore('ranking:all', ['ranking:a', 'ranking:b'], aggregate: Aggregate::Max);
 *
 * assert($members === 3);
 * ```
 *
 * References: ADR-002; Redis commands ZUNIONSTORE, ZINTERSTORE.
 *
 * @api
 */
enum Aggregate: string
{
    case Sum = 'SUM';
    case Min = 'MIN';
    case Max = 'MAX';
}
