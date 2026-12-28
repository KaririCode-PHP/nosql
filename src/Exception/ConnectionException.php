<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: ConnectionException ───────────────────────────────────
// A connection that failed or broke (codes 6200–6202).
// ─────────────────────────────────────────────────────────────────────

/**
 * A connection that failed or broke: a store that refused it, a connection
 * lost while a command ran, Sentinels that named no master.
 *
 * Implemented by the final failures ConnectionFailedException (NS_6200),
 * ConnectionLostException (NS_6201), MasterNotResolvedException (NS_6202).
 * Since 6.0.0 it is an interface: each failure is its own final class
 * (ADR-022), and a catch of this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
 * use KaririCode\NoSql\Exception\ConnectionException;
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
 * try {
 *     $connection->send(new SearchRequest('GET', '/'));
 * } catch (ConnectionException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::ConnectionFailed);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface ConnectionException extends NoSqlException {}
