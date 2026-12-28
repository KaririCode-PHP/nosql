<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: DocumentCommandFailedException ────────────────────────
// A MongoDB command the server refused (code 6220).
// ─────────────────────────────────────────────────────────────────────

/**
 * A MongoDB command the server refused, with its error code and name, or a
 * failure of the driver or library that names no server error.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6220
 * (NoSqlCode::DocumentCommandFailed). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * CommandFailedException, so a catch of that name takes it with the other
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
 * use KaririCode\NoSql\Exception\DocumentCommandFailedException;
 *
 * // what the client raises for a server error; the driver's exception is the previous one
 * $error = DocumentCommandFailedException::serverError('runCommand', 'CommandNotFound', new RuntimeException('no', 59));
 *
 * assert($error->serverCode === 59 && $error->codeName === 'CommandNotFound');
 * ```
 *
 * References: ADR-006; ADR-017; MongoDB error codes; KaririCode
 * Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class DocumentCommandFailedException extends RuntimeException implements CommandFailedException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The server's text, which can repeat keys, ids and arguments; never part of the message. */
    public private(set) string $reply = '';

    /** The server's error code (`code`); 0 for a failure of the driver. */
    public private(set) int $serverCode = 0;

    /** The name the server gave its error code (`codeName`), when it gave one. */
    public private(set) string $codeName = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::DocumentCommandFailed, message: $message, previous: $previous);
    }

    /** The error code (the previous exception's) and its name go in the message; the server's text, which may quote the document, stays in `$reply`. */
    public static function serverError(string $command, string $codeName, Throwable $previous): self
    {
        $code = is_int($previous->getCode()) ? $previous->getCode() : 0;
        $name = preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $codeName) === 1 ? $codeName : '';
        $failure = new self("{$command} failed: the server answered with error {$code}" . ($name === '' ? '' : " ({$name})") . '.', $previous);
        $failure->command = $command;
        $failure->reply = $previous->getMessage();
        $failure->serverCode = $code;
        $failure->codeName = $name;

        return $failure;
    }

    /** A failure of the MongoDB driver or library that names no server error: a stream, a session, a file. */
    public static function driverError(string $command, Throwable $previous): self
    {
        $failure = new self($command . ' failed in the MongoDB driver.', $previous);
        $failure->command = $command;
        $failure->reply = $previous->getMessage();

        return $failure;
    }
}
