<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;

// ── ValueObject: PendingRange ────────────────────────────────────────
// Which pending entries XPENDING lists: ids, how many, whose.
// ─────────────────────────────────────────────────────────────────────

/**
 * The range of XPENDING's extended form: entry ids from `$start` to
 * `$end` (`-` and `+` for the ends of the stream), up to `$count`
 * entries, of one consumer or of the whole group.
 *
 * Preconditions: a count of 1 or more.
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
 * use KaririCode\NoSql\ValueObject\PendingRange;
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
 *         return $arguments === ['orders', 'billing', '-', '+', '100', 'worker-1'] ? [] : null;
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * $stale = $redis->xPending('orders', 'billing', new PendingRange(count: 100, consumer: 'worker-1'));
 *
 * assert($stale === []);
 * ```
 *
 * References: ADR-008; Redis command XPENDING.
 *
 * @api
 */
final readonly class PendingRange
{
    /**
     * @throws ArgumentException for a count below 1
     */
    public function __construct(
        public string $start = '-',
        public string $end = '+',
        public int $count = 10,
        public ?string $consumer = null,
    ) {
        if ($count < 1) {
            throw InvalidCommandArgumentException::countBelowOne('XPENDING');
        }
    }
}
