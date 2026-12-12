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
 *     foreach ($redis->xPending('orders', 'billing', count: 100) as $entry) {
 *         if ($entry->idleMs > 60_000) {
 *             $redis->xClaim('orders', 'billing', 'worker-2', 60_000, $entry->id);
 *         }
 *     }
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
