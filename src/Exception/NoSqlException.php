<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: NoSqlException ────────────────────────────────────────
// The marker every exception of the package carries.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets one catch block take every failure of the package, whatever its
 * kariricode/contract family: each concrete exception implements it and
 * carries a NoSqlCode.
 *
 * Preconditions: none.
 *
 * Thread-safety: implementations are exceptions, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $redis->incr('visits');
 *     } catch (NoSqlException $e) {
 *         $code = $e->errorCode; // a NoSqlCode case
 *     }
 *
 * References: ADR-006; kariricode/contract ADR-005 (exception families).
 *
 * @api
 */
interface NoSqlException extends Throwable
{
    public ErrorCode $errorCode { get; }
}
