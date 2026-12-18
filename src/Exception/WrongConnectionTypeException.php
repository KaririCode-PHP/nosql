<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;

// ── Exception: WrongConnectionTypeException ──────────────────────────
// A connection of another kind under a name (code 6373).
// ─────────────────────────────────────────────────────────────────────

/**
 * A connection registry that holds, under a name, a connection of another
 * kind than the one asked for.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Configuration failure, code NS_6373
 * (NoSqlCode::WrongConnectionType). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 *     $registry->document('cache');   // WrongConnectionTypeException NS_6373 when cache is a key-value connection
 *
 * References: ADR-003; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class WrongConnectionTypeException extends ConfigurationBase implements ConfigurationException
{
    /** The registry name. */
    public private(set) string $name = '';

    /** The type of what the name holds, as get_debug_type() names it. */
    public private(set) string $actual = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::WrongConnectionType, message: $message);
    }

    public static function notAConnection(string $name, string $actual): self
    {
        $failure = new self('The connection ' . self::quote($name) . ' is ' . $actual . ', not a KaririCode\\NoSql\\Contract\\NoSqlConnection.');
        $failure->name = $name;
        $failure->actual = $actual;

        return $failure;
    }

    public static function notKeyValue(string $name, string $actual): self
    {
        $failure = new self('The connection ' . self::quote($name) . ' is ' . $actual . ', not a key-value connection.');
        $failure->name = $name;
        $failure->actual = $actual;

        return $failure;
    }

    public static function notDocument(string $name, string $actual): self
    {
        $failure = new self('The connection ' . self::quote($name) . ' is ' . $actual . ', not a document connection.');
        $failure->name = $name;
        $failure->actual = $actual;

        return $failure;
    }

    public static function notSearch(string $name, string $actual): self
    {
        $failure = new self('The connection ' . self::quote($name) . ' is ' . $actual . ', not a search connection.');
        $failure->name = $name;
        $failure->actual = $actual;

        return $failure;
    }
}
