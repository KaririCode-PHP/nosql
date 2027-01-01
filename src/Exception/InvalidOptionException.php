<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ConfigurationException as ConfigurationBase;
use Throwable;

// ── Exception: InvalidOptionException ────────────────────────────────
// A connection or client option out of range (code 6370).
// ─────────────────────────────────────────────────────────────────────

/**
 * An option of a connection, a Sentinel configuration, a write concern or
 * a client outside its range.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Configuration failure, code NS_6370
 * (NoSqlCode::InvalidOption). Its private constructor fixes the code; each
 * named constructor states one rule. It implements ConfigurationException,
 * so a catch of that name takes it with the other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Exception\InvalidOptionException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\ValueObject\KeyValueConnectionParams;
 *
 * try {
 *     new KeyValueConnectionParams('cache', port: 0);
 * } catch (InvalidOptionException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::InvalidOption);
 * ```
 *
 * References: ADR-003; ADR-009; ADR-018; ADR-021; KaririCode Specification
 * 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
final class InvalidOptionException extends ConfigurationBase implements ConfigurationException
{
    /** The option at fault, as the parameters name it. */
    public private(set) string $option = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::InvalidOption, message: $message, previous: $previous);
    }

    public static function noSentinels(): self
    {
        $failure = new self('The option "sentinel.sentinels" must list at least one Sentinel address.');
        $failure->option = 'sentinel.sentinels';

        return $failure;
    }

    public static function sentinelAddress(): self
    {
        $failure = new self('The option "sentinel.sentinels" must hold "host:port" addresses, with ports from 1 to 65535.');
        $failure->option = 'sentinel.sentinels';

        return $failure;
    }

    public static function sentinelService(): self
    {
        $failure = new self('The option "sentinel.service" must hold only letters, digits, ".", "_" or "-".');
        $failure->option = 'sentinel.service';

        return $failure;
    }

    public static function sentinelUsername(): self
    {
        $failure = new self('The option "sentinel.username" must not be empty or hold spaces or control characters.');
        $failure->option = 'sentinel.username';

        return $failure;
    }

    /** Redis would take the commands as its default user. */
    public static function usernameWithoutPassword(string $option): self
    {
        $failure = new self('The option ' . self::quote($option) . ' needs a password: without one the connection would work as the default user. A user that Redis holds as nopass takes any.');
        $failure->option = $option;

        return $failure;
    }

    public static function connectionName(): self
    {
        $failure = new self('The option "name" must be at most 64 letters, digits, ".", "_" or "-".');
        $failure->option = 'name';

        return $failure;
    }

    public static function unacknowledgedWrite(): self
    {
        $failure = new self('The option "w" must be at least 1: an unacknowledged write hides its failures.');
        $failure->option = 'w';

        return $failure;
    }

    public static function writeConcernTag(): self
    {
        $failure = new self('The option "w" must be "majority" or a tag name of letters, digits, ".", "_" or "-".');
        $failure->option = 'w';

        return $failure;
    }

    public static function negativeWriteTimeout(): self
    {
        $failure = new self('The option "timeoutMs" must be 0 or more milliseconds.');
        $failure->option = 'timeoutMs';

        return $failure;
    }

    public static function connectionStringRefused(Throwable $previous): self
    {
        $failure = new self('The option "hosts" must form a connection string the driver accepts; the previous exception says why.', $previous);
        $failure->option = 'hosts';

        return $failure;
    }

    public static function tlsCaFile(): self
    {
        $failure = new self('The option "tlsCaFile" must be a file path, and needs tls.');
        $failure->option = 'tlsCaFile';

        return $failure;
    }

    public static function noDocumentHosts(): self
    {
        $failure = new self('The option "hosts" must be a list of at least one host.');
        $failure->option = 'hosts';

        return $failure;
    }

    public static function documentHost(): self
    {
        $failure = new self('The option "hosts" must hold "host" or "host:port" entries, with a port from 1 to 65535 and none with srv.');
        $failure->option = 'hosts';

        return $failure;
    }

    public static function oneHostForSrvOrDirect(): self
    {
        $failure = new self('The option "hosts" must hold exactly one host with srv or directConnection.');
        $failure->option = 'hosts';

        return $failure;
    }

    public static function directConnectionWithSrv(): self
    {
        $failure = new self('The option "directConnection" cannot be used with srv.');
        $failure->option = 'directConnection';

        return $failure;
    }

    public static function databaseName(): self
    {
        $failure = new self('The option "database" must be 1 to 63 characters, none of them a space, a control character or one of /\\."$*<>:|?.');
        $failure->option = 'database';

        return $failure;
    }

    public static function authSource(): self
    {
        $failure = new self('The option "authSource" must be a database name or "$external".');
        $failure->option = 'authSource';

        return $failure;
    }

    public static function replicaSet(): self
    {
        $failure = new self('The option "replicaSet" must be 1 to 64 letters, digits, ".", "_" or "-".');
        $failure->option = 'replicaSet';

        return $failure;
    }

    public static function documentUsername(): self
    {
        $failure = new self('The option "username" must not be empty or hold control characters.');
        $failure->option = 'username';

        return $failure;
    }

    public static function appName(): self
    {
        $failure = new self('The option "appName" must be 1 to 128 printable ASCII characters.');
        $failure->option = 'appName';

        return $failure;
    }

    public static function secondsNotPositive(string $option): self
    {
        $failure = new self('The option ' . self::quote($option) . ' must be a number of seconds above zero.');
        $failure->option = $option;

        return $failure;
    }

    public static function noSearchHosts(): self
    {
        $failure = new self('The option "hosts" must be a list of at least one base URL.');
        $failure->option = 'hosts';

        return $failure;
    }

    public static function credentialsOverHttp(): self
    {
        $failure = new self('The option "hosts" must use https to send credentials, unless the host is the loopback.');
        $failure->option = 'hosts';

        return $failure;
    }

    public static function searchHostUrl(): self
    {
        $failure = new self('The option "hosts" must hold http or https URLs with a host, an optional port and path, and no credentials, query or fragment.');
        $failure->option = 'hosts';

        return $failure;
    }

    public static function searchHostName(Throwable $previous): self
    {
        $failure = new self('The option "hosts" must name each host by a host name or an IP address.', $previous);
        $failure->option = 'hosts';

        return $failure;
    }

    public static function apiKeyWithUsername(): self
    {
        $failure = new self('The option "apiKey" cannot be used with a username.');
        $failure->option = 'apiKey';

        return $failure;
    }

    public static function searchUsername(): self
    {
        $failure = new self('The option "username" must not be empty or hold a colon or a control character.');
        $failure->option = 'username';

        return $failure;
    }

    public static function passwordWithoutUsername(): self
    {
        $failure = new self('The option "password" needs a username.');
        $failure->option = 'password';

        return $failure;
    }

    public static function apiKeyEncoding(): self
    {
        $failure = new self('The option "apiKey" must be the encoded key the cluster returned.');
        $failure->option = 'apiKey';

        return $failure;
    }

    public static function keyValueHost(): self
    {
        $failure = new self('The option "host" must be 1 to 255 characters, with no spaces or control characters.');
        $failure->option = 'host';

        return $failure;
    }

    public static function port(): self
    {
        $failure = new self('The option "port" must be between 1 and 65535.');
        $failure->option = 'port';

        return $failure;
    }

    public static function negativeDatabase(): self
    {
        $failure = new self('The option "database" must not be negative.');
        $failure->option = 'database';

        return $failure;
    }

    public static function keyValueUsername(): self
    {
        $failure = new self('The option "username" must not be empty or hold spaces or control characters.');
        $failure->option = 'username';

        return $failure;
    }

    public static function connectionNames(): self
    {
        $failure = new self('The option "connections" must be keyed by names of letters, digits, ".", "_" or "-", not only digits.');
        $failure->option = 'connections';

        return $failure;
    }

    public static function keyPrefix(): self
    {
        $failure = new self('The option "prefix" must be at most 256 bytes, with no spaces or control characters.');
        $failure->option = 'prefix';

        return $failure;
    }
}
