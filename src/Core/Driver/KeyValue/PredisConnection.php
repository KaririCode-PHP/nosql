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
use Predis\Client;
use Predis\ClientInterface;
use Predis\Command\RawCommand;
use Predis\PredisException;
use Predis\Response\ErrorInterface;
use Predis\Response\ResponseInterface;
use Predis\Response\ServerException;
use RuntimeException;

// ── Driver: PredisConnection ─────────────────────────────────────────
// A RedisConnection over predis/predis, through raw commands.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends commands through Predis as raw commands, which Predis writes as
 * given: its prefix option, which skips raw commands (so the 4.0.0
 * tarball left streams unprefixed on Predis), is never set, and
 * RedisKeyValueClient alone prefixes and encodes (ADR-012). Replies are
 * brought to the RedisConnection shape: a status response becomes true,
 * an error reply throws CommandFailedException, including one inside
 * EXEC, which Predis returns as an object in the list. The connection
 * opens on first use, authenticating and selecting the database as it
 * does; with a SentinelConfig it asks each Sentinel for the master
 * first. A persistent connection is shared per database and user: from
 * Predis 3.1 on, two of them that one process holds at the same time, with
 * the same parameters, use one socket, and with it one WATCH, so open one
 * and share it. It asks for an echo when it opens, and closes and replaces a
 * socket that a request left half-way.
 *
 * Preconditions: predis/predis 3.0 or later is installed.
 *
 * Thread-safety: one command at a time; a persistent worker keeps the
 * connection across requests.
 *
 * Side effects: network I/O; keeps the open connection.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a running Redis server
 * use KaririCode\NoSql\Core\Driver\KeyValue\PredisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
 *
 * $connection = new PredisConnection(new KeyValueConnectionParams(host: 'redis.internal'));
 * $redis = new RedisKeyValueClient($connection, prefix: 'shop:');
 * $redis->set('cart:42', 'open', ttl: 3600);
 *
 * assert($redis->get('cart:42') === 'open');
 * ```
 *
 * References: ADR-003; ADR-009; ADR-012; Predis Client::executeCommand(),
 * RawCommand, connection parameters.
 *
 * @api
 */
final class PredisConnection implements RedisConnection
{
    private const string DRIVER = 'Predis';

    private ?ClientInterface $client = null;

    /**
     * @param (\Closure(array<string, mixed>): ClientInterface)|null $factory creates each Predis client from its parameters; tests and instrumented setups pass their own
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
        $client = $this->client;
        $this->client = null;
        $client?->disconnect();
    }

    #[\Override]
    public function isConnected(): bool
    {
        return $this->client !== null && $this->client->getConnection()->isConnected();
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
        $client = $this->client();

        try {
            return self::normalise($command, $client->executeCommand(new RawCommand($command, $arguments)));
        } catch (ServerException $error) {
            throw KeyValueCommandFailedException::errorReply($command, $error->getMessage());
        } catch (NoSqlException $error) {
            throw $error; // what normalise() says of an answer that came
        } catch (PredisException|RuntimeException $error) {
            // A plain RuntimeException is how Predis 3.0.0 and 3.0.1 report a socket that is gone.
            $this->client = null;

            throw ConnectionLostException::whileRunning(driver: self::DRIVER, command: $command, previous: $error);
        }
    }

    // ── Opening ──────────────────────────────────────────────────────────

    private function client(): ClientInterface
    {
        $client = $this->client;

        if ($client === null || !$client->getConnection()->isConnected()) {
            $client = $this->client = $this->open();
        }

        return $client;
    }

    private function open(): ClientInterface
    {
        if (!class_exists(Client::class)) {
            throw DriverUnavailableException::predis();
        }

        $params = $this->params->sentinel === null ? $this->params : $this->master($this->params->sentinel);
        $client = $this->newClient(self::parameters($params));

        try {
            // Opening the socket also sends AUTH and SELECT.
            $client->connect();

            if ($params->persistent && !self::inStep($client)) {
                $client->disconnect(); // closes a persistent socket for good
                $client->connect();
            }
        } catch (PredisException|RuntimeException $error) {
            throw ConnectionFailedException::toKeyValueStore(driver: self::DRIVER, endpoint: $params->endpoint(), previous: $error);
        }

        return $client;
    }

    /**
     * Whether the socket answers what it is asked. A request that ended
     * half-way (a fatal error, a time limit) can leave an open transaction
     * on a persistent socket, which would take the commands of the next
     * one, or an unread reply, which the next one would take for its own.
     * Predis checks this itself since 3.9.0, not in the releases before.
     */
    private static function inStep(ClientInterface $client): bool
    {
        $token = bin2hex(random_bytes(8));

        try {
            return $client->executeCommand(new RawCommand('ECHO', [$token])) === $token;
        } catch (PredisException|RuntimeException) {
            return false;
        }
    }

    /** @return array<string, mixed> */
    private static function parameters(KeyValueConnectionParams $params): array
    {
        return [
            'scheme' => 'tcp',
            'host' => $params->host,
            'port' => $params->port,
            'database' => $params->database,
            'username' => $params->username,
            'password' => $params->password === '' ? null : $params->password,
            'timeout' => $params->timeout,
            'read_write_timeout' => $params->readTimeout,
            // A string makes Predis keep one persistent socket per id.
            'persistent' => $params->persistent ? $params->persistentId() : false,
        ];
    }

    /** @param array<string, mixed> $parameters */
    private function newClient(array $parameters): ClientInterface
    {
        return $this->factory === null ? new Client($parameters) : ($this->factory)($parameters);
    }

    // ── Sentinel ─────────────────────────────────────────────────────────

    private function master(SentinelConfig $sentinel): KeyValueConnectionParams
    {
        $failure = null;

        foreach ($sentinel->addresses as [$host, $port]) {
            try {
                $address = $this->askSentinel(sentinel: $sentinel, host: $host, port: $port);
            } catch (NoSqlException $error) {
                throw $error; // an answer, but not that of a Sentinel
            } catch (PredisException|RuntimeException $error) {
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
        $client = $this->newClient([
            'scheme' => 'tcp',
            'host' => $host,
            'port' => $port,
            'username' => $sentinel->username,
            'password' => $sentinel->password === '' ? null : $sentinel->password,
            'timeout' => $this->params->timeout,
            'read_write_timeout' => $this->params->readTimeout,
        ]);

        try {
            $reply = self::normalise('SENTINEL', $client->executeCommand(new RawCommand('SENTINEL', ['get-master-addr-by-name', $sentinel->service])));
        } finally {
            $client->disconnect();
        }

        if (!is_array($reply)) {
            return null; // nil: this Sentinel does not monitor the service
        }

        $address = Replies::strings('SENTINEL', $reply);

        return count($address) === 2 && ctype_digit($address[1]) ? [$address[0], (int) $address[1]] : null;
    }

    // ── Replies ──────────────────────────────────────────────────────────

    /**
     * Status responses become true; an error response anywhere in the
     * reply throws; anything else is not a Redis reply.
     *
     * @return true|int|string|list<mixed>|null
     */
    private static function normalise(string $command, mixed $reply): bool|int|string|array|null
    {
        return match (true) {
            $reply instanceof ErrorInterface => throw KeyValueCommandFailedException::errorReply($command, $reply->getMessage()),
            $reply instanceof ResponseInterface => true,
            $reply === null => null,
            is_int($reply) => $reply,
            is_string($reply) => $reply,
            is_array($reply) => array_values(array_map(static fn(mixed $item): bool|int|string|array|null => self::normalise($command, $item), $reply)),
            default => throw UnexpectedKeyValueReplyException::forCommand(command: $command, expected: ReplyShape::RedisReply, reply: $reply),
        };
    }
}
