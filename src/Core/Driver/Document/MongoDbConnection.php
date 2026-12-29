<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Driver\Document;

use KaririCode\NoSql\Contract\Document\DocumentConnection;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\DriverUnavailableException;
use KaririCode\NoSql\Exception\InvalidOptionException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
use MongoDB\Client;
use MongoDB\Database;
use MongoDB\Driver\Command;
use MongoDB\Driver\Exception\Exception as DriverException;
use MongoDB\Driver\Exception\InvalidArgumentException;
use MongoDB\Driver\Session;

// ── Driver: MongoDbConnection ────────────────────────────────────────
// A MongoDB deployment through ext-mongodb and the official library.
// ─────────────────────────────────────────────────────────────────────

/**
 * Opens a `MongoDB\Client` on first use with the parameters' connection
 * string, which holds no credential, and their options, which hold it,
 * and a type map that returns documents, embedded documents and arrays
 * as PHP arrays. `connect()` asks the deployment for a ping, so a wrong
 * host, a refused credential or a failed TLS handshake surfaces there;
 * the driver then keeps its own pool of sockets. `disconnect()` drops the
 * client; the next use opens a new one.
 *
 * Preconditions: ext-mongodb 2.5 or later and mongodb/mongodb 2.5 or
 * later.
 *
 * Thread-safety: keeps one client; one operation at a time.
 *
 * Side effects: network I/O when it connects; the driver opens sockets
 * as operations need them.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a running MongoDB replica set and ext-mongodb
 * use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
 * use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
 *
 * $connection = new MongoDbConnection(new DocumentConnectionParams(database: 'shop', replicaSet: 'rs0'));
 * $connection->connect();   // ConnectionException when no member answers in time
 *
 * assert($connection->isConnected() && $connection->databaseName() === 'shop');
 * $connection->disconnect();
 * ```
 *
 * References: ADR-017; ADR-018; MongoDB connection string specification.
 *
 * @api
 */
final class MongoDbConnection implements DocumentConnection
{
    private const array TYPE_MAP = ['root' => 'array', 'document' => 'array', 'array' => 'array'];

    private ?Client $client = null;

    public function __construct(
        private readonly DocumentConnectionParams $params,
    ) {}

    #[\Override]
    public function connect(): void
    {
        $client = $this->client();

        try {
            $client->getManager()->executeCommand('admin', new Command(['ping' => 1]));
        } catch (DriverException $error) {
            $this->client = null;

            throw ConnectionFailedException::toDocumentStore($this->params->endpoint(), $error);
        }
    }

    #[\Override]
    public function disconnect(): void
    {
        $this->client = null;
    }

    #[\Override]
    public function isConnected(): bool
    {
        return $this->client !== null;
    }

    #[\Override]
    public function ping(): bool
    {
        try {
            $this->connect();
        } catch (NoSqlException) {
            return false;
        }

        return true;
    }

    #[\Override]
    public function databaseName(): string
    {
        return $this->params->database;
    }

    #[\Override]
    public function database(): Database
    {
        return $this->client()->getDatabase($this->params->database);
    }

    #[\Override]
    public function startSession(): Session
    {
        try {
            return $this->client()->startSession();
        } catch (DriverException $error) {
            throw ConnectionFailedException::toDocumentStore($this->params->endpoint(), $error);
        }
    }

    private function client(): Client
    {
        if ($this->client !== null) {
            return $this->client;
        }

        if (!extension_loaded('mongodb') || !class_exists(Client::class)) {
            throw DriverUnavailableException::mongoDb();
        }

        try {
            $this->client = new Client(uri: $this->params->uri(), uriOptions: $this->params->uriOptions(), driverOptions: ['typeMap' => self::TYPE_MAP]);
        } catch (InvalidArgumentException $error) {
            throw InvalidOptionException::connectionStringRefused($error);
        }

        return $this->client;
    }
}
