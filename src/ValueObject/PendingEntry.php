<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: PendingEntry ────────────────────────────────────────
// One entry a consumer group delivered and nobody acknowledged yet.
// ─────────────────────────────────────────────────────────────────────

/**
 * A line of XPENDING's extended form: the entry id, the consumer that
 * holds it, the milliseconds since it was last delivered and how many
 * times it was. Entries idle for long belong to a consumer that died;
 * `xClaim()` hands them to another.
 *
 * Preconditions: built by RedisKeyValueClient from the reply.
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
 *         return [['1700000000000-0', 'worker-1', 90000, 2]];
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * [$entry] = $redis->xPending('orders', 'billing');
 *
 * assert($entry->consumer === 'worker-1' && $entry->idleMs > 60_000);   // worth claiming
 * ```
 *
 * References: ADR-008; Redis command XPENDING.
 *
 * @api
 */
final readonly class PendingEntry
{
    public function __construct(
        public string $id,
        public string $consumer,
        public int $idleMs,
        public int $deliveries,
    ) {}
}
