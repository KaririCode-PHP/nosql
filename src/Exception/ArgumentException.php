<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: ArgumentException ─────────────────────────────────────
// An argument a command cannot take, caught before sending (codes 6226, 6264, 6265, 6306).
// ─────────────────────────────────────────────────────────────────────

/**
 * An argument a command cannot take, caught before it is sent: a MongoDB
 * name, document or option, a Redis argument, a command that reaches every
 * key under a prefix, a search name, id or body.
 *
 * Implemented by the final failures InvalidCommandArgumentException
 * (NS_6264), InvalidDocumentArgumentException (NS_6226),
 * InvalidSearchArgumentException (NS_6306), RefusedUnderPrefixException
 * (NS_6265). Since 6.0.0 it is an interface: each failure is its own final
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
 *     try { $client->setRange('k', $offset, 'x'); } catch (ArgumentException $e) { $log->warning($e->getMessage()); }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface ArgumentException extends NoSqlException {}
