<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\InvalidOptionException;

// ── ValueObject: SentinelConfig ──────────────────────────────────────
// The Sentinels to ask, and the master they watch.
// ─────────────────────────────────────────────────────────────────────

/**
 * Where to discover the master of a Redis Sentinel deployment: the
 * Sentinel addresses (`host:port`, `[::1]:26379` for IPv6) and the name
 * of the monitored service. When a connection opens, it asks each
 * Sentinel in order for the master's address and connects there; the
 * credentials here are the Sentinels' own, apart from the master's.
 *
 * Preconditions: at least one address, each with a host and a port from
 * 1 to 65535; a service name of letters, digits, `.`, `_` or `-`.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
 * use KaririCode\NoSql\ValueObject\SentinelConfig;
 *
 * $sentinel = new SentinelConfig(['10.0.0.1:26379', '10.0.0.2:26379'], 'mymaster');
 * $params = new KeyValueConnectionParams(sentinel: $sentinel);
 *
 * assert(count($sentinel->addresses) === 2 && $params->sentinel?->service === 'mymaster');
 * ```
 *
 * References: ADR-009; Redis documentation, "High availability with Redis
 * Sentinel", "Sentinel clients guidelines".
 *
 * @api
 */
final readonly class SentinelConfig
{
    /** @var list<array{string, int}> host and port of each Sentinel, in the order given */
    public array $addresses;

    /**
     * @param list<string> $sentinels
     *
     * @throws ConfigurationException for an empty list, a malformed address or service name
     */
    public function __construct(
        public array $sentinels,
        public string $service,
        public ?string $username = null,
        #[\SensitiveParameter]
        public string $password = '',
    ) {
        if ($sentinels === [] || !array_is_list($sentinels)) {
            throw InvalidOptionException::noSentinels();
        }

        if (preg_match('/\A[A-Za-z0-9._-]+\z/', $service) !== 1) {
            throw InvalidOptionException::sentinelService();
        }

        if ($username !== null && preg_match('/\A[^\s\x00-\x1F\x7F]+\z/', $username) !== 1) {
            throw InvalidOptionException::sentinelUsername();
        }

        if ($username !== null && $password === '') {
            throw InvalidOptionException::usernameWithoutPassword('sentinel.username');
        }

        $this->addresses = array_map(self::address(...), $sentinels);
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['sentinels' => $this->sentinels, 'service' => $this->service, 'username' => $this->username, 'password' => '********'];
    }

    /** @return array{string, int} */
    private static function address(string $sentinel): array
    {
        $port = preg_match(pattern: '/\A\[?([^\s\[\]]+?)\]?:(\d{1,5})\z/', subject: $sentinel, matches: $match) === 1
            ? filter_var(value: $match[2], filter: FILTER_VALIDATE_INT, options: ['options' => ['min_range' => 1, 'max_range' => 65535]])
            : false;

        if ($port === false) {
            throw InvalidOptionException::sentinelAddress();
        }

        return [$match[1], $port];
    }
}
