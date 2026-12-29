<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Driver\KeyValue;

use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
use KaririCode\NoSql\Core\KeyValue\Replies;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\ConnectionLostException;
use KaririCode\NoSql\Exception\DriverUnavailableException;
use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
use KaririCode\NoSql\Exception\MasterNotResolvedException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
use KaririCode\NoSql\ValueObject\SentinelConfig;

// ── Driver: PhpRedisConnection ───────────────────────────────────────
// A RedisConnection over ext-redis (phpredis), through rawCommand().
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends commands through phpredis's rawCommand(), which writes them as
 * given: phpredis's own prefix and serializer options, which skip raw
 * commands, are never set, so RedisKeyValueClient alone prefixes and
 * encodes (ADR-012). Replies are brought to the RedisConnection shape:
 * phpredis returns false for nil, which becomes null, and false for an
 * error reply too, which its last-error slot tells apart and which
 * throws CommandFailedException, including one raised inside EXEC.
 * Empty array replies stay empty and nil arrays become null
 * (OPT_NULL_MULTIBULK_AS_NULL). The connection opens on first use;
 * with a SentinelConfig it asks each Sentinel for the master first.
 * A connection that is lost, or that the server closed while it was idle,
 * throws ConnectionLostException, and the next command opens another:
 * phpredis's own retries are off (OPT_MAX_RETRIES 0), because they would
 * drop WATCH and MULTI without a word.
 * phpredis pools persistent sockets by host and port, whatever the
 * database and the user, so a persistent connection sends RESET first:
 * the socket is then in database 0, as the default user, outside any
 * transaction and with no key watched. A server that refuses RESET fails
 * the connection. Where its pools are off
 * (redis.pconnect.pooling_enabled=0), two connections that one process
 * holds with the same parameters share one socket, and the RESET of the
 * second ends the WATCH of the first: open one and share it.
 *
 * Preconditions: ext-redis 6.1 or later is loaded (the first release
 * that builds on PHP 8.4); for persistent connections, Redis 6.2 or
 * later, the first release with RESET.
 *
 * Thread-safety: one command at a time; a persistent worker keeps the
 * connection across requests.
 *
 * Side effects: network I/O; keeps the open connection.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a running Redis server and ext-redis
 * use KaririCode\NoSql\Core\Driver\KeyValue\PhpRedisConnection;
 * use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
 *
 * $connection = new PhpRedisConnection(new KeyValueConnectionParams(host: 'redis.internal'));
 * $connection->connect();   // fail fast while booting
 *
 * assert($connection->execute('PING', []) === true);
 * $connection->disconnect();
 * ```
 *
 * References: ADR-003; ADR-009; ADR-012; phpredis rawCommand(),
 * getLastError(), OPT_NULL_MULTIBULK_AS_NULL, OPT_MAX_RETRIES,
 * pconnect(); Redis RESET.
 *
 * @api
 */
final class PhpRedisConnection implements RedisConnection
{
    private const string DRIVER = 'phpredis';

    private ?\Redis $redis = null;

    /**
     * @param (\Closure(): \Redis)|null $factory creates each \Redis object; tests and instrumented setups pass their own
     */
    public function __construct(
        private readonly KeyValueConnectionParams $params,
        private readonly ?\Closure $factory = null,
    ) {}

    #[\Override]
    public function connect(): void
    {
        $this->client();
    }

    #[\Override]
    public function disconnect(): void
    {
        $redis = $this->redis;
        $this->redis = null;

        try {
            $redis?->close();
        } catch (\RedisException) {
            // The socket is already gone.
        }
    }

    #[\Override]
    public function isConnected(): bool
    {
        return $this->redis !== null && $this->redis->isConnected();
    }

    #[\Override]
    public function ping(): bool
    {
        try {
            return $this->execute('PING', []) === true;
        } catch (NoSqlException) {
            return false;
        }
    }

    #[\Override]
    public function execute(string $command, array $arguments): bool|int|string|array|null
    {
        $redis = $this->client();
        $redis->clearLastError();

        try {
            $reply = self::normalise($command, $redis->rawcommand($command, ...$arguments));
        } catch (\RedisException $error) {
            // phpredis throws for some error replies (a Lua error table,
            // NOAUTH) on a healthy connection, and for a broken one.
            if ($redis->isConnected()) {
                throw KeyValueCommandFailedException::errorReply($command, $redis->getLastError() ?? $error->getMessage());
            }

            $this->redis = null;

            throw ConnectionLostException::whileRunning(driver: self::DRIVER, command: $command, previous: $error);
        }

        $failure = $redis->getLastError();

        return $failure === null ? $reply : throw KeyValueCommandFailedException::errorReply($command, $failure);
    }

    // ── Opening ──────────────────────────────────────────────────────────

    private function client(): \Redis
    {
        $redis = $this->redis;

        if ($redis === null || !$redis->isConnected()) {
            $redis = $this->redis = $this->open();
        }

        return $redis;
    }

    private function open(): \Redis
    {
        if (!extension_loaded('redis')) {
            throw DriverUnavailableException::phpRedis();
        }

        $params = $this->params->sentinel === null ? $this->params : $this->master($this->params->sentinel);
        $redis = $this->newRedis();

        try {
            if (!$this->dial($redis, $params) || !$this->authenticate(redis: $redis, username: $params->username, password: $params->password) || !self::select($redis, $params->database)) {
                throw ConnectionFailedException::toKeyValueStore(driver: self::DRIVER, endpoint: $params->endpoint());
            }

            $redis->setOption(\Redis::OPT_NULL_MULTIBULK_AS_NULL, true);
        } catch (KeyValueCommandFailedException|\RedisException $error) {
            throw ConnectionFailedException::toKeyValueStore(driver: self::DRIVER, endpoint: $params->endpoint(), previous: $error);
        }

        return $redis;
    }

    private function dial(\Redis $redis, KeyValueConnectionParams $params): bool
    {
        $open = $params->persistent
            ? $redis->pconnect(host: $params->host, port: $params->port, timeout: $params->timeout, persistent_id: self::persistentId($params), retry_interval: 0, read_timeout: $params->readTimeout)
            : $redis->connect(host: $params->host, port: $params->port, timeout: $params->timeout, persistent_id: null, retry_interval: 0, read_timeout: $params->readTimeout);

        if (!$open) {
            return false;
        }

        // Before the first command: phpredis would replace a lost socket by itself, and nobody would learn that WATCH and MULTI are gone.
        $redis->setOption(\Redis::OPT_MAX_RETRIES, 0);

        return !$params->persistent || self::reset($redis);
    }

    /** Clears what the connection before left on a pooled socket: its database, its user, its transaction and its watched keys. */
    private static function reset(\Redis $redis): bool
    {
        if ($redis->rawcommand('RESET') === true) {
            return true;
        }

        $refusal = KeyValueCommandFailedException::errorReply('RESET', $redis->getLastError() ?? '');
        $redis->close(); // not back to the pool

        throw $refusal;
    }

    private function authenticate(\Redis $redis, ?string $username, #[\SensitiveParameter] string $password): bool
    {
        if ($password === '') {
            return true;
        }

        return $redis->auth($username === null ? $password : [$username, $password]);
    }

    private static function select(\Redis $redis, int $database): bool
    {
        return $database === 0 || $redis->select($database);
    }

    /** What phpredis keys its persistent sockets by where its pools are off (redis.pconnect.pooling_enabled=0). */
    private static function persistentId(KeyValueConnectionParams $params): string
    {
        return 'kariricode-nosql:' . $params->database . ':' . ($params->username ?? '');
    }

    private function newRedis(): \Redis
    {
        return $this->factory === null ? new \Redis() : ($this->factory)();
    }

    // ── Sentinel ─────────────────────────────────────────────────────────

    private function master(SentinelConfig $sentinel): KeyValueConnectionParams
    {
        $failure = null;

        foreach ($sentinel->addresses as [$host, $port]) {
            try {
                $address = $this->askSentinel(sentinel: $sentinel, host: $host, port: $port);
            } catch (\RedisException $error) {
                $failure = $error;

                continue;
            }

            if ($address !== null) {
                return $this->params->atAddress($address[0], $address[1]);
            }
        }

        throw MasterNotResolvedException::bySentinels(service: $sentinel->service, sentinels: count($sentinel->addresses), previous: $failure);
    }

    /** @return array{string, int}|null the master's address, or null when this Sentinel does not know it */
    private function askSentinel(SentinelConfig $sentinel, string $host, int $port): ?array
    {
        $redis = $this->newRedis();

        try {
            if (!$redis->connect(host: $host, port: $port, timeout: $this->params->timeout, persistent_id: null, retry_interval: 0, read_timeout: $this->params->readTimeout)
                || !$this->authenticate(redis: $redis, username: $sentinel->username, password: $sentinel->password)) {
                return null;
            }

            $reply = self::normalise('SENTINEL', $redis->rawcommand('SENTINEL', ...['get-master-addr-by-name', $sentinel->service]));
        } finally {
            $redis->close();
        }

        if (!is_array($reply)) {
            return null; // nil: this Sentinel does not monitor the service
        }

        $address = Replies::strings('SENTINEL', $reply);

        return count($address) === 2 && ctype_digit($address[1]) ? [$address[0], (int) $address[1]] : null;
    }

    // ── Replies ──────────────────────────────────────────────────────────

    /**
     * nil comes back as false from rawcommand(); statuses as true; the
     * rest keeps its shape, and anything else is not a Redis reply.
     *
     * @return true|int|string|list<mixed>|null
     */
    private static function normalise(string $command, mixed $reply): bool|int|string|array|null
    {
        return match (true) {
            $reply === false, $reply === null => null,
            $reply === true => true,
            is_int($reply) => $reply,
            is_string($reply) => $reply,
            is_array($reply) => array_values(array_map(static fn(mixed $item): bool|int|string|array|null => self::normalise($command, $item), $reply)),
            default => throw UnexpectedKeyValueReplyException::forCommand(command: $command, expected: ReplyShape::RedisReply, reply: $reply),
        };
    }
}
