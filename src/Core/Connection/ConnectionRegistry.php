<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Connection;

use KaririCode\NoSql\Contract\Document\DocumentConnection;
use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Contract\NoSqlConnection;
use KaririCode\NoSql\Contract\Search\SearchConnection;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\ConnectionNotFoundException;

// ── Connection: ConnectionRegistry ───────────────────────────────────
// The application's named store connections, and their health.
// ─────────────────────────────────────────────────────────────────────

/**
 * Holds the connections an application uses under the names its
 * configuration gives them, hands each out by name, typed for its family
 * (`keyValue()`, `document()`), reports whether each store answers (`healthCheck()`,
 * for readiness probes) and closes them all at shutdown. It replaces the
 * 4.0.0 tarball's NoSqlConnectionManager: the set of connections is fixed
 * when the registry is built, so no request can swap a connection under
 * another, and connections open themselves on first use.
 *
 * Preconditions: names of letters, digits, `.`, `_` or `-`; every value
 * is a NoSqlConnection.
 *
 * Thread-safety: immutable; the connections it holds serve one command
 * at a time.
 *
 * Side effects: `healthCheck()` pings every store; `disconnectAll()`
 * closes every connection.
 *
 * Example:
 *
 *     $connections = new ConnectionRegistry([
 *         'cache' => new PhpRedisConnection(new KeyValueConnectionParams()),
 *         'catalog' => new MongoDbConnection(new DocumentConnectionParams(database: 'catalog')),
 *     ]);
 *     $redis = new RedisKeyValueClient($connections->keyValue('cache'), prefix: 'shop:');
 *     $mongo = new MongoDocumentClient($connections->document('catalog'));
 *     $ready = !in_array(false, $connections->healthCheck(), true);
 *
 * References: ADR-001; ADR-003; ADR-017; SPEC-001 §2.
 *
 * @api
 */
final readonly class ConnectionRegistry
{
    /** @var array<string, NoSqlConnection> */
    private array $connections;

    /**
     * @param array<array-key, NoSqlConnection> $connections name => connection
     *
     * @throws ConfigurationException for a malformed name or a value that is not a connection
     */
    public function __construct(array $connections = [])
    {
        $named = [];

        foreach ($connections as $name => $connection) {
            // Checked at run time: the map usually comes from configuration,
            // and a decimal name would turn into an integer key.
            if (!is_string($name) || preg_match('/\A[A-Za-z0-9._-]+\z/', $name) !== 1) {
                throw ConfigurationException::invalidOption('connections', 'must be keyed by names of letters, digits, ".", "_" or "-", not only digits');
            }

            if (!$connection instanceof NoSqlConnection) {
                throw ConfigurationException::wrongConnectionType(name: $name, expected: 'a ' . NoSqlConnection::class, actual: get_debug_type($connection));
            }

            $named[$name] = $connection;
        }

        $this->connections = $named;
    }

    public function has(string $name): bool
    {
        return isset($this->connections[$name]);
    }

    /**
     * @throws ConnectionNotFoundException when no connection has that name
     */
    public function get(string $name): NoSqlConnection
    {
        return $this->connections[$name] ?? throw ConnectionNotFoundException::forName($name);
    }

    /**
     * @throws ConnectionNotFoundException when no connection has that name
     * @throws ConfigurationException      when the connection is not a key-value one
     */
    public function keyValue(string $name): RedisConnection
    {
        $connection = $this->get($name);

        return $connection instanceof RedisConnection
            ? $connection
            : throw ConfigurationException::wrongConnectionType(name: $name, expected: 'a key-value connection', actual: get_debug_type($connection));
    }

    /**
     * @throws ConnectionNotFoundException when no connection has that name
     * @throws ConfigurationException      when the connection is not a document one
     */
    public function document(string $name): DocumentConnection
    {
        $connection = $this->get($name);

        return $connection instanceof DocumentConnection
            ? $connection
            : throw ConfigurationException::wrongConnectionType(name: $name, expected: 'a document connection', actual: get_debug_type($connection));
    }

    /**
     * @throws ConnectionNotFoundException when no connection has that name
     * @throws ConfigurationException      when the connection is not a search one
     */
    public function search(string $name): SearchConnection
    {
        $connection = $this->get($name);

        return $connection instanceof SearchConnection
            ? $connection
            : throw ConfigurationException::wrongConnectionType(name: $name, expected: 'a search connection', actual: get_debug_type($connection));
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->connections);
    }

    /** @return array<string, bool> name => whether the store answered PING */
    public function healthCheck(): array
    {
        return array_map(static fn(NoSqlConnection $connection): bool => $connection->ping(), $this->connections);
    }

    public function disconnectAll(): void
    {
        foreach ($this->connections as $connection) {
            $connection->disconnect();
        }
    }
}
