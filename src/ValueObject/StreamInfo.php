<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: StreamInfo ──────────────────────────────────────────
// What XINFO STREAM tells about a stream.
// ─────────────────────────────────────────────────────────────────────

/**
 * The length of a stream, how many consumer groups read it, the last id
 * generated and the ids of its first and last entries (null when the
 * stream is empty). These fields are the ones every Redis version from
 * 5.0 reports; the client ignores the others, so a server that adds
 * fields does not break it.
 *
 * Preconditions: built by RedisKeyValueClient from the reply.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $info = $redis->xInfo('orders');
 *     $backlog = $info->length;
 *
 * References: ADR-008; Redis command XINFO STREAM.
 *
 * @api
 */
final readonly class StreamInfo
{
    public function __construct(
        public int $length,
        public int $groups,
        public string $lastGeneratedId,
        public ?string $firstEntryId,
        public ?string $lastEntryId,
    ) {}
}
