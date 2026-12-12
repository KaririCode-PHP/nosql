<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: ArgumentException ─────────────────────────────────────
// A command was called with an argument it cannot take (6264, 6265).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised before anything is sent: an expiry of less than a second, an
 * empty list of keys, a score that is not a number, a count below one,
 * or a command that would reach past the client's key prefix. The 4.0.0
 * tarball sent some of these anyway (a TTL of 0 stored the value with no
 * expiry); here they fail with the rule that was broken.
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

    public static function refusedUnderPrefix(string $command, string $prefix): self
    {
        return new self(
            NoSqlCode::RefusedUnderPrefix,
            "{$command} is refused while the client works under the key prefix " . self::quote($prefix) . ': it reaches every key of the database, not only the prefixed ones.',
        );
    }
}
