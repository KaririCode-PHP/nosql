<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\InvalidOptionException;

// ── ValueObject: KeyValueConnectionParams ────────────────────────────
// Where a Redis connection goes and how long it waits.
// ─────────────────────────────────────────────────────────────────────

/**
 * Address, database, credentials and timeouts of one connection to a
 * Redis-protocol store, for PhpRedisConnection and PredisConnection
 * alike. With a SentinelConfig the address is discovered and `host` and
 * `port` are not used. `username` is the ACL user of Redis 6 and later, and
 * needs a `password`: without one the connection would not sign in, and work
 * as the default user of the server.
 * `persistent` keeps the socket for the next request; through phpredis it
 * needs Redis 6.2 or later, the first release with RESET. Persistent
 * connections that one process holds at the same time each need a `name` of
 * their own, which changes nothing for the others.
 * The key prefix is not here: it belongs to the client, so clients with
 * different prefixes can share one connection (ADR-015). The password
 * stays out of debug dumps (`__debugInfo()`) and of stack traces.
 *
 * Preconditions: a host without spaces or control characters; a port
 * from 1 to 65535; a database index of 0 or more; timeouts above zero;
 * a username, when given, that is not empty and comes with a password; a
 * name of at most 64 letters, digits, ".", "_" or "-".
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
 *
 * $params = new KeyValueConnectionParams(host: 'cache.internal', database: 2, readTimeout: 10.0);
 * assert($params->endpoint() === 'cache.internal:6379');
 * assert($params->database === 2 && $params->readTimeout === 10.0);
 * ```
 *
 * References: ADR-003; ADR-009; ADR-015; phpredis connect(); Predis
 * connection parameters.
 *
 * @api
 */
final readonly class KeyValueConnectionParams
{
    /**
     * @throws ConfigurationException for a value out of range
     */
    public function __construct(
        public string $host = '127.0.0.1',
        public int $port = 6379,
        public int $database = 0,
        public ?string $username = null,
        #[\SensitiveParameter]
        public string $password = '',
        public float $timeout = 2.0,
        public float $readTimeout = 2.0,
        public bool $persistent = false,
        public ?SentinelConfig $sentinel = null,
        public string $name = '',
    ) {
        if (preg_match('/\A[^\s\x00-\x1F\x7F]{1,255}\z/', $host) !== 1) {
            throw InvalidOptionException::keyValueHost();
        }

        if ($port < 1 || $port > 65535) {
            throw InvalidOptionException::port();
        }

        if ($database < 0) {
            throw InvalidOptionException::negativeDatabase();
        }

        if ($username !== null && preg_match('/\A[^\s\x00-\x1F\x7F]+\z/', $username) !== 1) {
            throw InvalidOptionException::keyValueUsername();
        }

        if ($username !== null && $password === '') {
            throw InvalidOptionException::usernameWithoutPassword('username');
        }

        if (preg_match('/\A[A-Za-z0-9._-]{0,64}\z/', $name) !== 1) {
            throw InvalidOptionException::connectionName();
        }

        self::positive('timeout', $timeout);
        self::positive('readTimeout', $readTimeout);
    }

    /** The address the connection reports in its errors: `host:port`, or the Sentinel service. */
    public function endpoint(): string
    {
        return $this->sentinel === null ? "{$this->host}:{$this->port}" : "sentinel:{$this->sentinel->service}";
    }

    /** The same parameters at the master's address, as a Sentinel named it. */
    public function atAddress(string $host, int $port): self
    {
        return new self(
            host: $host,
            port: $port,
            database: $this->database,
            username: $this->username,
            password: $this->password,
            timeout: $this->timeout,
            readTimeout: $this->readTimeout,
            persistent: $this->persistent,
            name: $this->name,
        );
    }

    /**
     * What both drivers keep a persistent socket by. Two connections that the
     * process holds at the same time need two names: with one identifier they
     * can share a socket, and one could end the watch() of the other.
     */
    public function persistentId(): string
    {
        return 'kariricode-nosql:' . $this->database . ($this->name === '' ? '' : '/' . $this->name) . ':' . ($this->username ?? '');
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'host' => $this->host,
            'port' => $this->port,
            'database' => $this->database,
            'username' => $this->username,
            'password' => $this->password === '' ? '' : '********',
            'timeout' => $this->timeout,
            'readTimeout' => $this->readTimeout,
            'persistent' => $this->persistent,
            'sentinel' => $this->sentinel,
            'name' => $this->name,
        ];
    }

    private static function positive(string $option, float $seconds): void
    {
        if (!is_finite($seconds) || $seconds <= 0.0) {
            throw InvalidOptionException::secondsNotPositive($option);
        }
    }
}
