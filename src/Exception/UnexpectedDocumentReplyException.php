<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\NoSql\Enum\ReplyShape;

// ── Exception: UnexpectedDocumentReplyException ──────────────────────
// A MongoDB reply of the wrong shape (code 6228).
// ─────────────────────────────────────────────────────────────────────

/**
 * A MongoDB reply of a shape its command should not have: the server or
 * the library did something the package does not expect.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6228
 * (NoSqlCode::UnexpectedDocumentReply). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * UnexpectedReplyException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\NoSql\Enum\ReplyShape;
 * use KaririCode\NoSql\Exception\UnexpectedDocumentReplyException;
 *
 * // what transaction() raises when its work returns nothing
 * $error = UnexpectedDocumentReplyException::forCommand('transaction', ReplyShape::WorkResult, null);
 *
 * assert($error->expected === ReplyShape::WorkResult);
 * ```
 *
 * References: ADR-017; KaririCode Specification 4.8.1 §8.4; ADR-006,
 * ADR-022.
 *
 * @api
 */
final class UnexpectedDocumentReplyException extends RuntimeException implements UnexpectedReplyException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The shape the reply should have had. */
    public private(set) ?ReplyShape $expected = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: NoSqlCode::UnexpectedDocumentReply, message: $message);
    }

    public static function forCommand(string $command, ReplyShape $expected, mixed $reply): self
    {
        $failure = new self("The reply to {$command} is not {$expected->label()}" . ': it is ' . self::describe($reply) . '.');
        $failure->command = $command;
        $failure->expected = $expected;

        return $failure;
    }

    private static function describe(mixed $reply): string
    {
        return match (true) {
            is_string($reply) => 'a string of ' . strlen($reply) . ' bytes',
            is_array($reply) => 'an array of ' . count($reply) . ' elements',
            default => get_debug_type($reply),
        };
    }
}
