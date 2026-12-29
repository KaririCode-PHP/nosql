<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;

// ── ValueObject: AggregateOptions ────────────────────────────────────
// Whether an aggregation may spill to disk, and for how long it runs.
// ─────────────────────────────────────────────────────────────────────

/**
 * The options of aggregate: `$allowDiskUse` lets a stage that outgrows
 * its memory limit write temporary files, or forbids it, and
 * `$maxTimeMs` stops the pipeline on the server. Null leaves either to
 * the server: MongoDB 6.0 and later let stages use the disk unless the
 * server's `allowDiskUseByDefault` says otherwise.
 *
 * Preconditions: `$maxTimeMs` at least 1 when set.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\AggregateOptions;
 *
 * $options = new AggregateOptions(allowDiskUse: true, maxTimeMs: 5000);   // a monthly revenue report
 *
 * assert($options->allowDiskUse === true && $options->maxTimeMs === 5000);
 * ```
 *
 * References: ADR-007; ADR-017; MongoDB manual, "aggregate".
 *
 * @api
 */
final readonly class AggregateOptions
{
    /**
     * @throws ArgumentException for a time limit below 1
     */
    public function __construct(
        public ?bool $allowDiskUse = null,
        public ?int $maxTimeMs = null,
    ) {
        if ($maxTimeMs !== null && $maxTimeMs < 1) {
            throw InvalidDocumentArgumentException::timeLimitBelowOneMillisecond('aggregate');
        }
    }
}
