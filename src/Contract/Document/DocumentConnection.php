<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\Document;

use KaririCode\NoSql\Contract\NoSqlConnection;
use MongoDB\Database;
use MongoDB\Driver\Session;

// ── Contract: DocumentConnection ─────────────────────────────────────
// A MongoDB deployment and the database every operation uses.
// ─────────────────────────────────────────────────────────────────────

/**
 * What the document client and the GridFS bucket need from a
 * connection: the database, as the official library's `Database` with
 * the connection's concerns and a type map that returns every document
 * as a PHP array, and sessions for transactions. The connection opens on
 * first use; `ping()` never throws.
 *
 * Preconditions: none; the connection opens on first use.
 *
 * Thread-safety: one operation at a time per connection.
 *
 * Side effects: network I/O when the connection opens.
 *
 * Example:
 *
 *     $mongo = new MongoDocumentClient(new MongoDbConnection(new DocumentConnectionParams(database: 'shop')));
 *
 * References: ADR-001; ADR-017; ADR-018.
 *
 * @api
 */
interface DocumentConnection extends NoSqlConnection
{
    /** The name of the database every operation uses. */
    public function databaseName(): string;

    /**
     * @throws \KaririCode\NoSql\Exception\ConnectionException when no server answers or the credentials are refused
     * @throws \KaririCode\NoSql\Exception\ConfigurationException when ext-mongodb or mongodb/mongodb is not installed
     */
    public function database(): Database;

    /**
     * @throws \KaririCode\NoSql\Exception\ConnectionException when no server answers or the credentials are refused
     * @throws \KaririCode\NoSql\Exception\ConfigurationException when ext-mongodb or mongodb/mongodb is not installed
     */
    public function startSession(): Session;
}
