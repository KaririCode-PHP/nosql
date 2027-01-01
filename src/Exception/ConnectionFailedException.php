<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: ConnectionFailedException ─────────────────────────────
// A store that refused the connection (code 6200).
// ─────────────────────────────────────────────────────────────────────

/**
 * A store that could not be reached or refused the connection, the
 * credentials or the database: a key-value store, a search cluster no host
 * of which answered, a MongoDB deployment with no server selected in time.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6200
 * (NoSqlCode::ConnectionFailed). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * ConnectionException, so a catch of that name takes it with the other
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
 * use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
 * use KaririCode\NoSql\Exception\ConnectionFailedException;
 * use KaririCode\NoSql\ValueObject\SearchConnectionParams;
 * use KaririCode\ServiceClient\Contract\Transport;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * // stands in for the network
 * $transport = new class implements Transport {
 *     public function send(ServiceRequest $request): ServiceResponse
 *     {
 *         return new ServiceResponse(503, '');
 *     }
 *
 *     public function supports(Protocol $protocol): bool
 *     {
 *         return true;
 *     }
 * };
 * $connection = new HttpSearchConnection(new SearchConnectionParams(), $transport);
 * try {
 *     $connection->connect();
 * } catch (ConnectionFailedException $e) {
 *     $refused = $e->endpoint;
 * }
 * assert(isset($refused));
 * assert(str_contains($refused, '127.0.0.1'));
 * ```
 *
 * References: ADR-003; ADR-017; ADR-021; KaririCode Specification 4.8.1
 * §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class ConnectionFailedException extends RuntimeException implements ConnectionException
{
    /** The key-value driver: phpredis or Predis; empty for the other stores. */
    public private(set) string $driver = '';

    /** The endpoint the parameters name, without credentials; empty when a command names the failure. */
    public private(set) string $endpoint = '';

    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::ConnectionFailed, message: $message, previous: $previous);
    }

    public static function toKeyValueStore(string $driver, string $endpoint, ?Throwable $previous = null): self
    {
        $failure = new self('Could not connect to the key-value store at ' . self::quote($endpoint) . ' through ' . $driver . '.', $previous);
        $failure->driver = $driver;
        $failure->endpoint = $endpoint;

        return $failure;
    }

    public static function toSearchCluster(string $endpoint, ?Throwable $previous = null): self
    {
        $failure = new self('Could not connect to the search cluster at ' . self::quote($endpoint) . '.', $previous);
        $failure->endpoint = $endpoint;

        return $failure;
    }

    /** No host of the cluster answered a request that reads, so nothing ran. */
    public static function searchUnreachable(string $command, ?Throwable $previous = null): self
    {
        $failure = new self($command . ' could not reach the search cluster: no host answered.', $previous);
        $failure->command = $command;

        return $failure;
    }

    /** A circuit breaker of the transport kept the request back, so nothing ran. */
    public static function searchNotSent(string $command, Throwable $previous): self
    {
        $failure = new self($command . ' was not sent to the search cluster: a circuit breaker of the transport is open.', $previous);
        $failure->command = $command;

        return $failure;
    }

    /** The cluster answered 401. */
    public static function credentialsRefused(string $command): self
    {
        $failure = new self($command . ' failed: the search cluster refused the credentials.');
        $failure->command = $command;

        return $failure;
    }

    public static function toDocumentStore(string $endpoint, Throwable $previous): self
    {
        $failure = new self('Could not connect to MongoDB at ' . self::quote($endpoint) . ' through mongodb/mongodb.', $previous);
        $failure->endpoint = $endpoint;

        return $failure;
    }

    public static function documentUnreachable(string $command, Throwable $previous): self
    {
        $failure = new self($command . ' could not reach MongoDB: no server was selected in time, or the credentials or TLS were refused.', $previous);
        $failure->command = $command;

        return $failure;
    }
}
