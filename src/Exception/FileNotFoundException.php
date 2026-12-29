<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\NotFoundException;
use Throwable;

// ── Exception: FileNotFoundException ─────────────────────────────────
// No GridFS file with that id (code 6227).
// ─────────────────────────────────────────────────────────────────────

/**
 * A GridFS bucket that holds no file with the id asked for.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract NotFound failure, code NS_6227
 * (NoSqlCode::FileNotFound). Its private constructor fixes the code; each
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
 * ```php
 * use KaririCode\NoSql\Exception\FileNotFoundException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 *
 * // what download() raises for an id the bucket does not hold
 * $error = FileNotFoundException::inBucket('download', 'invoices', new RuntimeException('not found'));
 *
 * assert($error->bucket === 'invoices' && $error->errorCode === NoSqlCode::FileNotFound);
 * ```
 *
 * References: ADR-010; GridFS; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class FileNotFoundException extends NotFoundException implements NoSqlException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    /** The bucket that holds no such file. */
    public private(set) string $bucket = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::FileNotFound, message: $message, previous: $previous);
    }

    public static function inBucket(string $command, string $bucket, Throwable $previous): self
    {
        $failure = new self($command . ': the bucket ' . self::quote($bucket) . ' holds no file with that id.', $previous);
        $failure->command = $command;
        $failure->bucket = $bucket;

        return $failure;
    }
}
