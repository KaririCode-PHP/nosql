<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: MasterNotResolvedException ────────────────────────────
// No Sentinel named a master (code 6202).
// ─────────────────────────────────────────────────────────────────────

/**
 * A Sentinel configuration none of whose Sentinels named a master for the
 * service.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6202
 * (NoSqlCode::MasterNotResolved). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * ConnectionException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Exception\MasterNotResolvedException;
 *
 * // what a driver raises when no Sentinel names a master for the service
 * $error = MasterNotResolvedException::bySentinels('mymaster', 2);
 *
 * assert($error->service === 'mymaster' && $error->sentinels === 2);
 * ```
 *
 * References: ADR-009; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class MasterNotResolvedException extends RuntimeException implements ConnectionException
{
    /** The service name the Sentinels were asked about. */
    public private(set) string $service = '';

    /** How many Sentinels were asked. */
    public private(set) int $sentinels = 0;

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::MasterNotResolved, message: $message, previous: $previous);
    }

    public static function bySentinels(string $service, int $sentinels, ?Throwable $previous = null): self
    {
        $failure = new self('None of the ' . $sentinels . ' Sentinels named a master for ' . self::quote($service) . '.', $previous);
        $failure->service = $service;
        $failure->sentinels = $sentinels;

        return $failure;
    }
}
