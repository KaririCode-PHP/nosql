<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: DriverUnavailableException ────────────────────────────
// A driver that is not installed (code 6371).
// ─────────────────────────────────────────────────────────────────────

/**
 * A connection whose driver is not installed: the redis extension,
 * predis/predis, or ext-mongodb with mongodb/mongodb.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Configuration failure, code NS_6371
 * (NoSqlCode::DriverUnavailable). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * ConfigurationException, so a catch of that name takes it with the other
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
 * use KaririCode\NoSql\Exception\DriverUnavailableException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 *
 * // what a connection raises on first use when ext-redis is not installed
 * $error = DriverUnavailableException::phpRedis();
 *
 * assert($error->driver !== '' && $error->errorCode === NoSqlCode::DriverUnavailable);
 * ```
 *
 * References: ADR-003; ADR-017; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class DriverUnavailableException extends ConfigurationBase implements ConfigurationException
{
    /** The driver that is not installed: phpredis, Predis or MongoDB. */
    public private(set) string $driver = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::DriverUnavailable, message: $message);
    }

    public static function phpRedis(): self
    {
        $failure = new self('The phpredis driver needs the redis extension (phpredis 6.1 or later), which is not installed.');
        $failure->driver = 'phpredis';

        return $failure;
    }

    public static function predis(): self
    {
        $failure = new self('The Predis driver needs predis/predis 3.0 or later, which is not installed.');
        $failure->driver = 'Predis';

        return $failure;
    }

    public static function mongoDb(): self
    {
        $failure = new self('The MongoDB driver needs ext-mongodb 2.5 or later and mongodb/mongodb 2.5 or later, which is not installed.');
        $failure->driver = 'MongoDB';

        return $failure;
    }
}
