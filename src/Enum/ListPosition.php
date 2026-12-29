<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: ListPosition ───────────────────────────────────────────────
// Where LINSERT puts the new element, relative to the pivot.
// ─────────────────────────────────────────────────────────────────────

/**
 * Before or after the pivot element, for `lInsert()`. The 4.0.0 tarball
 * took a string and, on phpredis, inserted after the pivot for anything
 * other than `'BEFORE'`, so `'before'` went the wrong way.
 *
 * ARFA 1.3 E-003: backed because the values are the keywords LINSERT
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
 * use KaririCode\NoSql\Enum\ListPosition;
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
 *         return $arguments[1] === 'BEFORE' ? 3 : -1;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $length = $redis->lInsert('steps', ListPosition::Before, 'deploy', 'test');
 *
 * assert($length === 3);
 * ```
 *
 * References: ADR-002; Redis command LINSERT.
 *
 * @api
 */
enum ListPosition: string
{
    case Before = 'BEFORE';
    case After = 'AFTER';
}
