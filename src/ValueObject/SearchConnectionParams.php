<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ConfigurationException;

// ── ValueObject: SearchConnectionParams ──────────────────────────────
// The hosts of a search cluster and the credentials to send them.
// ─────────────────────────────────────────────────────────────────────

/**
 * The settings of one Elasticsearch or OpenSearch connection: the base
 * URL of each host (`https://search1.internal:9200`, a path prefix
 * allowed), and either a user with a password (HTTP Basic) or an API key
 * (`Authorization: ApiKey`). Credentials never go in a URL, so a message
 * that names the hosts names no secret, and they travel only over HTTPS,
 * except to the loopback. Timeouts and TLS settings belong to the PSR-18
 * client the connection is given.
 *
 * Preconditions: at least one host, each `http` or `https` with a host
 * name and nothing after the path; a user and an API key are not set
 * together.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $params = new SearchConnectionParams(
 *         hosts: ['https://search1.internal:9200', 'https://search2.internal:9200'],
 *         username: 'app',
 *         password: $secret,
 *     );
 *
 * References: ADR-020; ADR-021; RFC 7617; Elasticsearch, "API keys".
 *
 * @api
 */
final readonly class SearchConnectionParams
{
    /** @var list<string> */
    public array $hosts;

    /**
     * @param list<string> $hosts
     *
     * @throws ConfigurationException for a host out of the rules, both kinds of credential, or credentials over plain HTTP to another machine
     */
    public function __construct(
        array $hosts = ['http://127.0.0.1:9200'],
        public ?string $username = null,
        #[\SensitiveParameter]
        public string $password = '',
        #[\SensitiveParameter]
        public string $apiKey = '',
    ) {
        if ($hosts === [] || !array_is_list($hosts)) {
            throw ConfigurationException::invalidOption('hosts', 'must be a list of at least one base URL');
        }

        $this->hosts = array_map(self::host(...), $hosts);
        self::checkCredentials(username: $username, password: $password, apiKey: $apiKey);

        if (($username !== null || $apiKey !== '') && array_filter($this->hosts, self::exposed(...)) !== []) {
            throw ConfigurationException::invalidOption('hosts', 'must use https to send credentials, unless the host is the loopback');
        }
    }

    /** The hosts, for messages: base URLs only, which hold no credential. */
    public function endpoint(): string
    {
        return implode(',', $this->hosts);
    }

    /** The value of the Authorization header, or null without credentials. */
    public function authorization(): ?string
    {
        return match (true) {
            $this->apiKey !== '' => 'ApiKey ' . $this->apiKey,
            $this->username !== null => 'Basic ' . base64_encode($this->username . ':' . $this->password),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'hosts' => $this->hosts,
            'username' => $this->username,
            'password' => $this->password === '' ? '' : '********',
            'apiKey' => $this->apiKey === '' ? '' : '********',
        ];
    }

    /** The base URL, checked, without a trailing slash. */
    private static function host(mixed $url): string
    {
        $parts = is_string($url) && preg_match('/\A[\x21-\x7E]{1,2048}\z/', $url) === 1 ? parse_url($url) : false;

        if (!is_string($url) || !is_array($parts) || !self::base($parts)) {
            throw ConfigurationException::invalidOption('hosts', 'must hold http or https URLs with a host, an optional port and path, and no credentials, query or fragment');
        }

        return rtrim($url, '/');
    }

    /**
     * A scheme of http or https, a host, a port in range, and nothing that does not belong in a base URL.
     *
     * @param array{scheme?: string, host?: string, port?: int, user?: string, pass?: string, path?: string, query?: string, fragment?: string} $parts
     */
    private static function base(array $parts): bool
    {
        $extra = array_intersect_key($parts, ['user' => true, 'pass' => true, 'query' => true, 'fragment' => true]);
        $port = $parts['port'] ?? 80;

        return in_array(needle: $parts['scheme'] ?? '', haystack: ['http', 'https'], strict: true)
            && ($parts['host'] ?? '') !== ''
            && $extra === []
            && $port >= 1 && $port <= 65535;
    }

    private static function checkCredentials(?string $username, string $password, string $apiKey): void
    {
        if ($username !== null && $apiKey !== '') {
            throw ConfigurationException::invalidOption('apiKey', 'cannot be used with a username');
        }

        if ($username !== null && preg_match('/\A[^\x00-\x1F\x7F:]{1,1024}\z/', $username) !== 1) {
            throw ConfigurationException::invalidOption('username', 'must not be empty or hold a colon or a control character');
        }

        if ($username === null && $password !== '') {
            throw ConfigurationException::invalidOption('password', 'needs a username');
        }

        if ($apiKey !== '' && preg_match('/\A[A-Za-z0-9+\/=_.:-]{1,4096}\z/', $apiKey) !== 1) {
            throw ConfigurationException::invalidOption('apiKey', 'must be the encoded key the cluster returned');
        }
    }

    /** Plain HTTP to a machine other than this one. */
    private static function exposed(string $host): bool
    {
        $parts = parse_url($host);
        $name = is_array($parts) ? strtolower($parts['host'] ?? '') : '';

        return str_starts_with($host, 'http://') && !in_array(needle: $name, haystack: ['127.0.0.1', '[::1]', 'localhost'], strict: true);
    }
}
