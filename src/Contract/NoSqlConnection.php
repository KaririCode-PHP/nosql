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
 *     $connection->connect();      // fail fast on a wrong address
 *     $healthy = $connection->ping();
 *     $connection->disconnect();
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
