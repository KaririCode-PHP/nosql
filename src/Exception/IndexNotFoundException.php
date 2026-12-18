<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\NotFoundException;

// ── Exception: IndexNotFoundException ────────────────────────────────
// An index or alias that does not exist (code 6305).
// ─────────────────────────────────────────────────────────────────────

/**
 * A search request on an index or alias that does not exist.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract NotFound failure, code NS_6305
 * (NoSqlCode::IndexNotFound). Its private constructor fixes the code; each
 * named constructor states one rule.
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
 *     $search->get('nope', '1');   // IndexNotFoundException NS_6305
 *
 * References: ADR-020; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class IndexNotFoundException extends NotFoundException implements NoSqlException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public private(set) string $reply = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::IndexNotFound, message: $message);
    }

    public static function forRequest(string $command, string $reply): self
    {
        $failure = new self($command . ' failed: the index or alias does not exist.');
        $failure->command = $command;
        $failure->reply = $reply;

        return $failure;
    }
}
