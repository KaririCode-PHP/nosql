<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use Closure;
use KaririCode\NoSql\Enum\ReadConcern;
use KaririCode\NoSql\Enum\ReadPreference;
use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\NoSql\Exception\InvalidOptionException;

// ── ValueObject: DocumentConnectionParams ────────────────────────────
// Where a MongoDB deployment is, which database to use and how to talk.
// ─────────────────────────────────────────────────────────────────────

/**
 * The settings of one MongoDB connection: the hosts of a replica set
 * (or one `mongodb+srv` host), the database every operation uses, the
 * credentials, TLS, the timeouts and the concerns. The credentials never
 * enter the connection string: they reach the driver as options, so an
 * error that quotes the string quotes no secret. The defaults fail
 * closed (ADR-018): majority writes with a time limit, primary reads,
 * five seconds to find a server rather than the driver's thirty.
 *
 * Preconditions: a database name MongoDB accepts; hosts as `host` or
 * `host:port` (`[::1]:27017` for IPv6); with `$srv`, exactly one host
 * and no port; timeouts above zero seconds.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
 *
 * $params = new DocumentConnectionParams(database: 'shop', hosts: ['db1.internal:27017'], replicaSet: 'rs0', tls: true);
 * assert($params->uri() === 'mongodb://db1.internal:27017/');
 * $options = $params->uriOptions();
 * assert($options['w'] === 'majority' && $options['wtimeoutMS'] === 10000);
 * assert($options['tls'] === true && $options['replicaSet'] === 'rs0');
 * ```
 *
 * References: ADR-017; ADR-018; MongoDB connection string specification.
 *
 * @api
 */
final readonly class DocumentConnectionParams
{
    private const string DATABASE = '/\A[^\x00-\x20\/\\\\."$*<>:|?]{1,63}\z/';

    private const string HOST = '/\A(?:\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9._-]{1,253})(?::(\d{1,5}))?\z/';

    /**
     * @param list<string> $hosts
     *
     * @throws ConfigurationException for a value out of range
     */
    public function __construct(
        public string $database,
        public array $hosts = ['127.0.0.1:27017'],
        public bool $srv = false,
        public ?string $replicaSet = null,
        public ?string $username = null,
        #[\SensitiveParameter]
        public string $password = '',
        public string $authSource = 'admin',
        public bool $tls = false,
        public ?string $tlsCaFile = null,
        public bool $directConnection = false,
        public ?string $appName = null,
        public float $serverSelectionTimeout = 5.0,
        public float $connectTimeout = 10.0,
        public float $socketTimeout = 30.0,
        public WriteConcern $writeConcern = new WriteConcern(),
        public ReadPreference $readPreference = ReadPreference::Primary,
        public ?ReadConcern $readConcern = null,
    ) {
        self::check(value: $database, pattern: self::DATABASE, refused: InvalidOptionException::databaseName(...));
        self::check(value: $authSource, pattern: '/\A(?:\$external|[^\x00-\x20\/\\\\."$*<>:|?]{1,63})\z/', refused: InvalidOptionException::authSource(...));
        self::checkHosts(hosts: $hosts, srv: $srv, direct: $directConnection);
        self::checkNames(replicaSet: $replicaSet, username: $username, appName: $appName);

        if ($tlsCaFile !== null && (!$tls || preg_match('/\A[^\x00]{1,4096}\z/', $tlsCaFile) !== 1)) {
            throw InvalidOptionException::tlsCaFile();
        }

        self::positive('serverSelectionTimeout', $serverSelectionTimeout);
        self::positive('connectTimeout', $connectTimeout);
        self::positive('socketTimeout', $socketTimeout);
    }

    /** The connection string, with the hosts and nothing else: no credential, no option. */
    public function uri(): string
    {
        return ($this->srv ? 'mongodb+srv://' : 'mongodb://') . implode(',', $this->hosts) . '/';
    }

    /** The address the connection reports in its errors: the connection string, which holds no secret. */
    public function endpoint(): string
    {
        return $this->uri();
    }

    /**
     * The options the driver takes beside the connection string, the
     * credentials among them.
     *
     * @return array{authSource: string, tls: bool, serverSelectionTimeoutMS: int, connectTimeoutMS: int, socketTimeoutMS: int, w: int|string, wtimeoutMS: int, readPreference: string, retryWrites: true, retryReads: true, replicaSet?: string, username?: string, password?: string, tlsCAFile?: string, appname?: string, journal?: bool, readConcernLevel?: string, directConnection?: true}
     */
    public function uriOptions(): array
    {
        $options = [
            'authSource' => $this->authSource,
            'tls' => $this->tls,
            'serverSelectionTimeoutMS' => self::milliseconds($this->serverSelectionTimeout),
            'connectTimeoutMS' => self::milliseconds($this->connectTimeout),
            'socketTimeoutMS' => self::milliseconds($this->socketTimeout),
            'w' => $this->writeConcern->w,
            'wtimeoutMS' => $this->writeConcern->timeoutMs,
            'readPreference' => $this->readPreference->value,
            'retryWrites' => true,
            'retryReads' => true,
        ];

        if ($this->replicaSet !== null) {
            $options['replicaSet'] = $this->replicaSet;
        }

        if ($this->username !== null) {
            $options['username'] = $this->username;
            $options['password'] = $this->password;
        }

        if ($this->tlsCaFile !== null) {
            $options['tlsCAFile'] = $this->tlsCaFile;
        }

        if ($this->appName !== null) {
            $options['appname'] = $this->appName;
        }

        if ($this->writeConcern->journal !== null) {
            $options['journal'] = $this->writeConcern->journal;
        }

        if ($this->readConcern !== null) {
            $options['readConcernLevel'] = $this->readConcern->value;
        }

        if ($this->directConnection) {
            $options['directConnection'] = true;
        }

        return $options;
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'database' => $this->database,
            'hosts' => $this->hosts,
            'srv' => $this->srv,
            'replicaSet' => $this->replicaSet,
            'username' => $this->username,
            'password' => $this->password === '' ? '' : '********',
            'authSource' => $this->authSource,
            'tls' => $this->tls,
            'tlsCaFile' => $this->tlsCaFile,
            'directConnection' => $this->directConnection,
            'appName' => $this->appName,
            'serverSelectionTimeout' => $this->serverSelectionTimeout,
            'connectTimeout' => $this->connectTimeout,
            'socketTimeout' => $this->socketTimeout,
            'writeConcern' => $this->writeConcern,
            'readPreference' => $this->readPreference,
            'readConcern' => $this->readConcern,
        ];
    }

    /**
     * @param array<array-key, mixed> $hosts
     */
    private static function checkHosts(array $hosts, bool $srv, bool $direct): void
    {
        if ($hosts === [] || !array_is_list($hosts)) {
            throw InvalidOptionException::noDocumentHosts();
        }

        self::checkTopology(hosts: count($hosts), srv: $srv, direct: $direct);
        $ports = array_map(self::port(...), $hosts);

        if (in_array(needle: null, haystack: $ports, strict: true) || ($srv && $ports !== [0])) {
            throw InvalidOptionException::documentHost();
        }
    }

    private static function checkTopology(int $hosts, bool $srv, bool $direct): void
    {
        if (($srv || $direct) && $hosts > 1) {
            throw InvalidOptionException::oneHostForSrvOrDirect();
        }

        if ($srv && $direct) {
            throw InvalidOptionException::directConnectionWithSrv();
        }
    }

    /** The port a host names, 0 when it names none, null when the host is malformed. */
    private static function port(mixed $host): ?int
    {
        // The backslash is needed: without it, the tracing JIT of PHP before 8.4.29 and 8.5.14 loses $match (php-src GH-25359).
        if (!is_string($host) || \preg_match(pattern: self::HOST, subject: $host, matches: $match) !== 1) {
            return null;
        }

        $port = isset($match[1]) ? (int) $match[1] : 0;

        return isset($match[1]) && ($port < 1 || $port > 65535) ? null : $port;
    }

    private static function checkNames(?string $replicaSet, ?string $username, ?string $appName): void
    {
        if ($replicaSet !== null) {
            self::check(value: $replicaSet, pattern: '/\A[A-Za-z0-9_.-]{1,64}\z/', refused: InvalidOptionException::replicaSet(...));
        }

        if ($username !== null) {
            self::check(value: $username, pattern: '/\A[^\x00-\x1F\x7F]{1,1024}\z/', refused: InvalidOptionException::documentUsername(...));
        }

        if ($appName !== null) {
            self::check(value: $appName, pattern: '/\A[\x20-\x7E]{1,128}\z/', refused: InvalidOptionException::appName(...));
        }
    }

    /**
     * @param non-empty-string                     $pattern
     * @param Closure(): InvalidOptionException $refused the rule of the option
     */
    private static function check(string $value, string $pattern, Closure $refused): void
    {
        if (preg_match($pattern, $value) !== 1) {
            throw $refused();
        }
    }

    private static function positive(string $option, float $seconds): void
    {
        if (!is_finite($seconds) || $seconds <= 0.0) {
            throw InvalidOptionException::secondsNotPositive($option);
        }
    }

    private static function milliseconds(float $seconds): int
    {
        return max(1, (int) round($seconds * 1000.0));
    }
}
