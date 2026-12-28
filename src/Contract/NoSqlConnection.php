<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract;

// ── Contract: NoSqlConnection ────────────────────────────────────────
// The lifecycle every store connection shares.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens, checks and closes the connection to one store, whatever its
 * family. Connections open lazily on first use; connect() opens one
 * ahead of time, so a wrong address fails while the application boots.
 * ping() is the health check ConnectionRegistry::healthCheck() reads for
 * readiness probes, and it never throws.
 *
 * Preconditions: none; disconnect() on a closed connection does nothing.
 *
 * Thread-safety: one connection serves one request at a time; a
 * persistent worker keeps it across requests.
 *
 * Side effects: network I/O to the store.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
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
 *         return new ServiceResponse(200, '');
 *     }
 *
 *     public function supports(Protocol $protocol): bool
 *     {
 *         return true;
 *     }
 * };
 *
 * $connection = new HttpSearchConnection(new SearchConnectionParams(), $transport);
 * $connection->connect();   // fails here, at boot, on a wrong address
 *
 * assert($connection->ping() && $connection->isConnected());
 * $connection->disconnect();
 * assert(!$connection->isConnected());
 * ```
 *
 * References: ADR-001; ADR-003; SPEC-001 §2.
 *
 * @api
 */
interface NoSqlConnection
{
    /**
     * @throws \KaririCode\NoSql\Exception\ConnectionException when the store cannot be reached or rejects the credentials
     * @throws \KaririCode\NoSql\Exception\ConfigurationException when the driver is not installed
     */
    public function connect(): void;

    public function disconnect(): void;

    public function isConnected(): bool;

    /** True when the store answers PING; false on any failure, without throwing. */
    public function ping(): bool;
}
