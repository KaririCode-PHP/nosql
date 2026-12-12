<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: Consumer ────────────────────────────────────────────
// One consumer of a stream consumer group: the group and its own name.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names who reads through a consumer group: the group and the consumer
 * inside it, which XREADGROUP and XCLAIM always take together. Redis
 * creates a consumer the first time it reads.
 *
 * Preconditions: none; Redis takes any group and consumer name.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $worker = new Consumer(group: 'billing', name: 'worker-1');
 *     $entries = $redis->xReadGroup($worker, ['orders' => '>']);
 *
 * References: ADR-008; Redis commands XREADGROUP, XCLAIM.
 *
 * @api
 */
final readonly class Consumer
{
    public function __construct(
        public string $group,
        public string $name,
    ) {}
}
