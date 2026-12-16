<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: ConnectionException ───────────────────────────────────
// The store could not be reached or stopped answering (6200–6202).
// ─────────────────────────────────────────────────────────────────────

/**
 * Raised when a connection cannot be opened (refused, timed out, the
 * credentials or the database index rejected, no MongoDB server selected
 * in time, no search host answering), when it breaks while a command
 * runs, or when no Sentinel names the master. The driver's own
 * exception is the previous one; the message names the endpoint and the
 * driver, never a credential.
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
 *         $redis->get('session:42');
 *     } catch (ConnectionException $e) {
 *         $cause = $e->getPrevious(); // the driver's exception
 *     }
 *
 * References: ADR-003; ADR-006; ADR-009.
 *
 * @api
 */
final class ConnectionException extends RuntimeException implements NoSqlException
{
    public static function connectionFailed(string $driver, string $endpoint, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionFailed,
            message: 'Could not connect to the key-value store at ' . self::quote($endpoint) . " through {$driver}.",
            previous: $previous,
        );
    }

    public static function connectionLost(string $driver, string $command, Throwable $previous): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionLost,
            message: "The connection through {$driver} broke while {$command} ran; the store may or may not have run it.",
            previous: $previous,
        );
    }

    public static function searchConnectionFailed(string $endpoint, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionFailed,
            message: 'Could not connect to the search cluster at ' . self::quote($endpoint) . '.',
            previous: $previous,
        );
    }

    /** No host of the cluster answered a request that reads, so nothing ran. */
    public static function searchUnreachable(string $command, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionFailed,
            message: "{$command} could not reach the search cluster: no host answered.",
            previous: $previous,
        );
    }

    /** The cluster refused the credentials (401). */
    public static function searchRefused(string $command): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionFailed,
            message: "{$command} failed: the search cluster refused the credentials.",
        );
    }

    /** The network failed while a request that writes was on its way: it may or may not have run. */
    public static function searchConnectionLost(string $command, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionLost,
            message: "The connection to the search cluster broke while {$command} ran; the server may or may not have run it.",
            previous: $previous,
        );
    }

    public static function documentConnectionFailed(string $endpoint, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionFailed,
            message: 'Could not connect to MongoDB at ' . self::quote($endpoint) . ' through mongodb/mongodb.',
            previous: $previous,
        );
    }

    public static function documentUnreachable(string $command, Throwable $previous): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionFailed,
            message: "{$command} could not reach MongoDB: no server was selected in time, or the credentials or TLS were refused.",
            previous: $previous,
        );
    }

    public static function documentConnectionLost(string $command, Throwable $previous): self
    {
        return new self(
            errorCode: NoSqlCode::ConnectionLost,
            message: "The connection to MongoDB broke while {$command} ran; the server may or may not have run it.",
            previous: $previous,
        );
    }

    public static function masterNotResolved(string $service, int $sentinels, ?Throwable $previous = null): self
    {
        return new self(
            errorCode: NoSqlCode::MasterNotResolved,
            message: "None of the {$sentinels} Sentinels named a master for " . self::quote($service) . '.',
            previous: $previous,
        );
    }
}
