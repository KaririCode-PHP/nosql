<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\RuntimeException;
use Throwable;

// ── Exception: ConnectionLostException ───────────────────────────────
// A connection that broke while a command ran (code 6201).
// ─────────────────────────────────────────────────────────────────────

/**
 * A connection that broke while a command ran, or a search write that got
 * no answer: the store may or may not have run it.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Runtime failure, code NS_6201
 * (NoSqlCode::ConnectionLost). Its private constructor fixes the code;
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
 * use KaririCode\NoSql\Exception\ConnectionLostException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\ValueObject\SearchConnectionParams;
 * use KaririCode\NoSql\ValueObject\SearchRequest;
 * use KaririCode\ServiceClient\Contract\Transport;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\Exception\TransportException;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * // stands in for the network
 * $transport = new class implements Transport {
 *     public function send(ServiceRequest $request): ServiceResponse
 *     {
 *         throw TransportException::timeout('search', 2.0);
 *     }
 *
 *     public function supports(Protocol $protocol): bool
 *     {
 *         return true;
 *     }
 * };
 * $connection = new HttpSearchConnection(new SearchConnectionParams(), $transport);
 * // a write that got no answer may or may not have run
 * try {
 *     $connection->send(new SearchRequest('PUT', '/orders/_doc/1042', body: '{}'));
 * } catch (ConnectionLostException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::ConnectionLost);
 * ```
 *
 * References: ADR-003; ADR-021; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class ConnectionLostException extends RuntimeException implements ConnectionException
{
    /** The key-value driver: phpredis or Predis; empty for the other stores. */
    public private(set) string $driver = '';

    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::ConnectionLost, message: $message, previous: $previous);
    }

    public static function whileRunning(string $driver, string $command, Throwable $previous): self
    {
        $failure = new self('The connection through ' . $driver . ' broke while ' . $command . ' ran; the store may or may not have run it.', $previous);
        $failure->driver = $driver;
        $failure->command = $command;

        return $failure;
    }

    /** The network failed while a request that writes was on its way: it may or may not have run. */
    public static function searchWrite(string $command, ?Throwable $previous = null): self
    {
        $failure = new self('The connection to the search cluster broke while ' . $command . ' ran; the server may or may not have run it.', $previous);
        $failure->command = $command;

        return $failure;
    }

    public static function documentCommand(string $command, Throwable $previous): self
    {
        $failure = new self('The connection to MongoDB broke while ' . $command . ' ran; the server may or may not have run it.', $previous);
        $failure->command = $command;

        return $failure;
    }
}
