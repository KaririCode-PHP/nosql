<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\NotFoundException;

// ── Exception: ConnectionNotFoundException ───────────────────────────
// A registry name with no connection (code 6372).
// ─────────────────────────────────────────────────────────────────────

/**
 * A connection registry asked for a name it holds no connection under.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract NotFound failure, code NS_6372
 * (NoSqlCode::ConnectionNotRegistered). Its private constructor fixes the
 * code; each named constructor states one rule.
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
 * use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
 * use KaririCode\NoSql\Exception\ConnectionNotFoundException;
 *
 * $connections = new ConnectionRegistry();
 * try {
 *     $connections->keyValue('cache');
 * } catch (ConnectionNotFoundException $e) {
 *     $refused = $e->name;
 * }
 * assert(isset($refused));
 * assert($refused === 'cache');
 * ```
 *
 * References: ADR-003; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class ConnectionNotFoundException extends NotFoundException implements NoSqlException
{
    /** The name asked for. */
    public private(set) string $name = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::ConnectionNotRegistered, message: $message);
    }

    public static function forName(string $name): self
    {
        $failure = new self('No connection is registered as ' . self::quote($name) . '.');
        $failure->name = $name;

        return $failure;
    }
}
