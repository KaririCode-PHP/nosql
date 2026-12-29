<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;

// ── ValueObject: IndexOptions ────────────────────────────────────────
// The name and the behaviour of an index createIndex builds.
// ─────────────────────────────────────────────────────────────────────

/**
 * `$name` replaces the name MongoDB derives from the keys, `$unique`
 * refuses a second document with the same values, `$sparse` leaves out
 * documents without the fields, `$expireAfterSeconds` makes a TTL index
 * on a date field, and `$partialFilterExpression` indexes only the
 * documents the filter matches.
 *
 * Preconditions: a name of 1 to 127 bytes without NUL when set;
 * `$expireAfterSeconds` 0 or more when set.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\IndexOptions;
 *
 * $oneAccountPerEmail = new IndexOptions(unique: true);
 * $dropIdleSessions = new IndexOptions(expireAfterSeconds: 3600);
 *
 * assert($oneAccountPerEmail->unique && $dropIdleSessions->expireAfterSeconds === 3600);
 * ```
 *
 * References: ADR-017; MongoDB manual, "Indexes".
 *
 * @api
 */
final readonly class IndexOptions
{
    /**
     * @param array<string, mixed> $partialFilterExpression
     *
     * @throws ArgumentException for an empty or overlong name, or a negative expiry
     */
    public function __construct(
        public ?string $name = null,
        public bool $unique = false,
        public bool $sparse = false,
        public ?int $expireAfterSeconds = null,
        public array $partialFilterExpression = [],
    ) {
        if ($name !== null && preg_match('/\A[^\x00]{1,127}\z/', $name) !== 1) {
            throw InvalidDocumentArgumentException::indexName();
        }

        if ($expireAfterSeconds !== null && $expireAfterSeconds < 0) {
            throw InvalidDocumentArgumentException::negativeExpiry();
        }
    }
}
