<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Enum\ReadConcern;
use KaririCode\NoSql\Enum\ReadPreference;
use KaririCode\NoSql\Exception\ConfigurationException;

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
 *     $params = new DocumentConnectionParams(
 *         database: 'shop',
 *         hosts: ['db1.internal:27017', 'db2.internal:27017'],
 *         replicaSet: 'rs0',
 *         username: 'shop',
 *         password: $secret,
 *         tls: true,
 *     );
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
        self::check(option: 'database', value: $database, pattern: self::DATABASE, rule: 'must be 1 to 63 characters, none of them a space, a control character or one of /\\."$*<>:|?');
        self::check(option: 'authSource', value: $authSource, pattern: '/\A(?:\$external|[^\x00-\x20\/\\\\."$*<>:|?]{1,63})\z/', rule: 'must be a database name or "$external"');
        self::checkHosts(hosts: $hosts, srv: $srv, direct: $directConnection);
        self::checkNames(replicaSet: $replicaSet, username: $username, appName: $appName);

        if ($tlsCaFile !== null && (!$tls || preg_match('/\A[^\x00]{1,4096}\z/', $tlsCaFile) !== 1)) {
            throw ConfigurationException::invalidOption('tlsCaFile', 'must be a file path, and needs tls');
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
            throw ConfigurationException::invalidOption('hosts', 'must be a list of at least one host');
        }

        self::checkTopology(hosts: count($hosts), srv: $srv, direct: $direct);
        $ports = array_map(self::port(...), $hosts);

        if (in_array(needle: null, haystack: $ports, strict: true) || ($srv && $ports !== [0])) {
            throw ConfigurationException::invalidOption('hosts', 'must hold "host" or "host:port" entries, with a port from 1 to 65535 and none with srv');
        }
    }

    private static function checkTopology(int $hosts, bool $srv, bool $direct): void
    {
        if (($srv || $direct) && $hosts > 1) {
            throw ConfigurationException::invalidOption('hosts', 'must hold exactly one host with srv or directConnection');
        }

        if ($srv && $direct) {
            throw ConfigurationException::invalidOption('directConnection', 'cannot be used with srv');
        }
    }

    /** The port a host names, 0 when it names none, null when the host is malformed. */
    private static function port(mixed $host): ?int
    {
        if (!is_string($host) || preg_match(pattern: self::HOST, subject: $host, matches: $match) !== 1) {
            return null;
        }

        $port = isset($match[1]) ? (int) $match[1] : 0;

        return isset($match[1]) && ($port < 1 || $port > 65535) ? null : $port;
    }

    private static function checkNames(?string $replicaSet, ?string $username, ?string $appName): void
    {
        if ($replicaSet !== null) {
            self::check(option: 'replicaSet', value: $replicaSet, pattern: '/\A[A-Za-z0-9_.-]{1,64}\z/', rule: 'must be 1 to 64 letters, digits, ".", "_" or "-"');
        }

        if ($username !== null) {
            self::check(option: 'username', value: $username, pattern: '/\A[^\x00-\x1F\x7F]{1,1024}\z/', rule: 'must not be empty or hold control characters');
        }

        if ($appName !== null) {
            self::check(option: 'appName', value: $appName, pattern: '/\A[\x20-\x7E]{1,128}\z/', rule: 'must be 1 to 128 printable ASCII characters');
        }
    }

    /**
     * @param non-empty-string $pattern
     */
    private static function check(string $option, string $value, string $pattern, string $rule): void
    {
        if (preg_match($pattern, $value) !== 1) {
            throw ConfigurationException::invalidOption($option, $rule);
        }
    }

    private static function positive(string $option, float $seconds): void
    {
        if (!is_finite($seconds) || $seconds <= 0.0) {
            throw ConfigurationException::invalidOption($option, 'must be a number of seconds above zero');
        }
    }

    private static function milliseconds(float $seconds): int
    {
        return max(1, (int) round($seconds * 1000.0));
    }
}
