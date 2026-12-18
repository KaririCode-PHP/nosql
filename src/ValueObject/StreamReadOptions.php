<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;

// ── ValueObject: StreamReadOptions ───────────────────────────────────
// How much a group read takes, how long it waits, and whether to ack.
// ─────────────────────────────────────────────────────────────────────

/**
 * The options of XREADGROUP: read up to `$count` entries per stream,
 * wait up to `$blockMs` milliseconds for new ones (0 waits for ever),
 * and with `$noAck` skip the pending list, so entries count as handled
 * when read: at most once instead of at least once.
 *
 * Preconditions: a count of 1 or more; a wait of 0 or more.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $redis->xReadGroup($worker, ['orders' => '>'], new StreamReadOptions(count: 10, blockMs: 5_000));
 *
 * References: ADR-008; Redis command XREADGROUP.
 *
 * @api
 */
final readonly class StreamReadOptions
{
    /**
     * @throws ArgumentException for a count below 1 or a negative wait
     */
    public function __construct(
        public ?int $count = null,
        public ?int $blockMs = null,
        public bool $noAck = false,
    ) {
        if ($count !== null && $count < 1) {
            throw InvalidCommandArgumentException::countBelowOne('XREADGROUP');
        }

        if ($blockMs !== null && $blockMs < 0) {
            throw InvalidCommandArgumentException::negativeBlock('XREADGROUP');
        }
    }
}
