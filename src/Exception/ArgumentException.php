<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ValidationException;
use Throwable;

// ── Exception: ArgumentException ─────────────────────────────────────
// A command was called with an argument it cannot take (6226, 6264, 6265).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised before anything is sent: an expiry of less than a second, an
 * empty list of keys, a score that is not a number, a count below one,
 * or a command that would reach past the client's key prefix; for
 * MongoDB (6226), a collection name the server refuses, an update with no
 * operator, a replacement that starts with one, or a value BSON cannot
 * encode. The 4.0.0 tarball sent some of these anyway (a TTL of 0 stored
 * the value with no expiry); here they fail with the rule that was
 * broken.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $redis->set('token', $token, ttl: 0);
 *     } catch (ArgumentException $e) {
 *         // [NS_6264] SET: the TTL must be at least 1 second.
 *     }
 *
 * References: ADR-006; ADR-015.
 *
 * @api
 */
final class ArgumentException extends ValidationException implements NoSqlException
{
    public static function invalid(string $command, string $rule): self
    {
        return new self(NoSqlCode::InvalidArgument, "{$command}: {$rule}");
    }

    public static function invalidDocument(string $command, string $rule, ?Throwable $previous = null): self
    {
        return new self(errorCode: NoSqlCode::InvalidDocumentArgument, message: "{$command}: {$rule}", previous: $previous);
    }

    /** A search argument the server would refuse, or one that must not reach it (a wildcard where a name is needed). */
    public static function invalidSearch(string $command, string $rule, ?Throwable $previous = null): self
    {
        return new self(errorCode: NoSqlCode::InvalidSearchArgument, message: "{$command}: {$rule}", previous: $previous);
    }

    public static function refusedUnderPrefix(string $command, string $prefix): self
    {
        return new self(
            NoSqlCode::RefusedUnderPrefix,
            "{$command} is refused while the client works under the key prefix " . self::quote($prefix) . ': it reaches every key of the database, not only the prefixed ones.',
        );
    }
}
