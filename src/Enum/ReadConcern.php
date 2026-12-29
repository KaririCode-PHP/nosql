<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Enum;

// ── Enum: ReadConcern ────────────────────────────────────────────────
// How durable the data a MongoDB read returns must be.
// ─────────────────────────────────────────────────────────────────────

/**
 * The read concern levels of MongoDB. Majority returns only data a
 * majority of the replica set acknowledged, which a failover cannot roll
 * back; Local, the server's default for reads, may return data that a
 * failover later discards.
 *
 * ARFA 1.3 E-003: backed because each value is the level string the
 * MongoDB driver takes.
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
 * use KaririCode\NoSql\Enum\ReadConcern;
 * use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
 *
 * $params = new DocumentConnectionParams(database: 'shop', readConcern: ReadConcern::Majority);
 *
 * assert($params->readConcern?->value === 'majority');
 * ```
 *
 * References: ADR-018; MongoDB manual, "Read Concern".
 *
 * @api
 */
enum ReadConcern: string
{
    case Local = 'local';
    case Available = 'available';
    case Majority = 'majority';
    case Linearizable = 'linearizable';
    case Snapshot = 'snapshot';
}
