<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ConfigurationException;

// ── ValueObject: WriteConcern ────────────────────────────────────────
// How many MongoDB members must acknowledge a write, and how long to wait.
// ─────────────────────────────────────────────────────────────────────

/**
 * The write concern a connection gives every write: `$w` members (or
 * "majority", or a tag set the replica set defines) acknowledge it,
 * `$journal` asks for the on-disk journal, and `$timeoutMs` bounds the
 * wait, 0 for none. The default, majority within 10 seconds, survives a
 * failover and never waits forever. An unacknowledged write (`w: 0`) is
 * refused: it hides every failure, and the results this family returns
 * count what took effect (ADR-018). The 4.0.0 tarball sent "journal" and
 * "0" as `w` values, which MongoDB reads as tag sets and refuses.
 *
 * Preconditions: `$w` at least 1, "majority" or a tag name; `$timeoutMs`
 * 0 or more.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new DocumentConnectionParams(database: 'app', writeConcern: new WriteConcern(w: 1, timeoutMs: 2000));
 *
 * References: ADR-018; MongoDB manual, "Write Concern".
 *
 * @api
 */
final readonly class WriteConcern
{
    /**
     * @throws ConfigurationException for a `$w` below 1, a malformed tag or a negative timeout
     */
    public function __construct(
        public int|string $w = 'majority',
        public ?bool $journal = null,
        public int $timeoutMs = 10_000,
    ) {
        if (is_int($w) && $w < 1) {
            throw ConfigurationException::invalidOption('w', 'must be at least 1: an unacknowledged write hides its failures');
        }

        if (is_string($w) && preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/', $w) !== 1) {
            throw ConfigurationException::invalidOption('w', 'must be "majority" or a tag name of letters, digits, ".", "_" or "-"');
        }

        if ($timeoutMs < 0) {
            throw ConfigurationException::invalidOption('timeoutMs', 'must be 0 or more milliseconds');
        }
    }
}
