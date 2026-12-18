<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: UnexpectedReplyException ──────────────────────────────
// A reply of the wrong shape (codes 6228, 6261, 6307).
// ─────────────────────────────────────────────────────────────────────

/**
 * A reply that does not have the shape of its command or API: the server,
 * a proxy or the library answered something the package does not expect.
 * Since 6.0.0 a Runtime failure, a fault of the dependency, not a
 * malformed request.
 *
 * Implemented by the final failures UnexpectedDocumentReplyException
 * (NS_6228), UnexpectedKeyValueReplyException (NS_6261),
 * UnexpectedSearchReplyException (NS_6307). Since 6.0.0 it is an
 * interface: each failure is its own final class (ADR-022), and a catch of
 * this name keeps working.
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
 *     try { $client->hmget('user:1', $fields); } catch (UnexpectedReplyException $e) { $log->error($e->getMessage()); }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface UnexpectedReplyException extends NoSqlException {}
