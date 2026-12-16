<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use Throwable;

// ── Exception: ConfigurationException ────────────────────────────────
// The setup is wrong: an option, a missing driver, a connection's kind.
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when connection parameters or a key prefix are out of range,
 * when the driver a connection needs is not installed (ext-redis,
 * predis/predis), or when a registry entry is not the kind of connection
 * it was asked for. These fail when the object is built or first used,
 * never as a silent fallback.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new KeyValueConnectionParams(port: 70000);
 *     // [NS_6370] The option "port" must be between 1 and 65535.
 *
 * References: ADR-003; ADR-006.
 *
 * @api
 */
final class ConfigurationException extends ConfigurationBase implements NoSqlException
{
    public static function invalidOption(string $option, string $rule, ?Throwable $previous = null): self
    {
        return new self(errorCode: NoSqlCode::InvalidOption, message: 'The option ' . self::quote($option) . " {$rule}.", previous: $previous);
    }

    public static function driverUnavailable(string $driver, string $requirement): self
    {
        return new self(NoSqlCode::DriverUnavailable, "The {$driver} driver needs {$requirement}, which is not installed.");
    }

    public static function wrongConnectionType(string $name, string $expected, string $actual): self
    {
        return new self(
            NoSqlCode::WrongConnectionType,
            'The connection ' . self::quote($name) . " is {$actual}, not {$expected}.",
        );
    }
}
