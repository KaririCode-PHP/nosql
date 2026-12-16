<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\NotFoundException;
use Throwable;

// ── Exception: FileNotFoundException ─────────────────────────────────
// No GridFS file has the id that was asked for (6227).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised by GridFsBucket when downloading, deleting or renaming a file
 * whose id the bucket does not hold. The message names the bucket and
 * the command; the id, which the caller already has, stays out of it.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $files->download($id, $destination);
 *     } catch (FileNotFoundException $e) {
 *         // [NS_6227] download: the bucket "files" holds no file with that id.
 *     }
 *
 * References: ADR-006; ADR-010; GridFS specification.
 *
 * @api
 */
final class FileNotFoundException extends NotFoundException implements NoSqlException
{
    public static function inBucket(string $command, string $bucket, Throwable $previous): self
    {
        return new self(
            errorCode: NoSqlCode::FileNotFound,
            message: "{$command}: the bucket " . self::quote($bucket) . ' holds no file with that id.',
            previous: $previous,
        );
    }
}
