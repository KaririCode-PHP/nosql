<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: ConfigurationException ────────────────────────────────
// A connection, client or registry set up wrong (codes 6370, 6371, 6373).
// ─────────────────────────────────────────────────────────────────────

/**
 * A connection, client or registry set up wrong: an option out of range, a
 * driver that is not installed, a connection of another kind under a name.
 *
 * Implemented by the final failures DriverUnavailableException (NS_6371),
 * InvalidOptionException (NS_6370), WrongConnectionTypeException
 * (NS_6373). Since 6.0.0 it is an interface: each failure is its own final
 * class (ADR-022), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Exception\ConfigurationException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
 *
 * try {
 *     new KeyValueConnectionParams('cache', port: 0);
 * } catch (ConfigurationException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::InvalidOption);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface ConfigurationException extends NoSqlException {}
