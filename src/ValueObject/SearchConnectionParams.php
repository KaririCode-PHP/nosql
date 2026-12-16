<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

use KaririCode\NoSql\Exception\ConfigurationException;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\ValueObject\ServiceEndpoint;

// ── ValueObject: SearchConnectionParams ──────────────────────────────
// The hosts of a search cluster and the credentials to send them.
// ─────────────────────────────────────────────────────────────────────

/**
 * The settings of one Elasticsearch or OpenSearch connection: the base
 * URL of each host (`https://search1.internal:9200`, a path prefix
 * allowed), and either a user with a password (HTTP Basic) or an API key
 * (`Authorization: ApiKey`). Each host is also an endpoint of
 * kariricode/service-client (`$endpoints`), which its HTTP transport
 * sends to; the time limit and the size limit of an answer are the
 * transport's. Credentials never go in a URL, so a message that names
 * the hosts names no secret, and they travel only over HTTPS, except to
 * the loopback.
 *
 * Preconditions: at least one host, each `http` or `https` with a host
 * name or an IP address and nothing after the path; a user and an API
 * key are not set together.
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
 * References: ADR-020; ADR-021; RFC 7617; Elasticsearch, "API keys";
 * kariricode/service-client, ServiceEndpoint.
 *
 * @api
 */
final readonly class SearchConnectionParams
{
    /** @var list<string> the base URLs, without a trailing slash or a default port */
    public array $hosts;

    /** @var list<ServiceEndpoint> the hosts, in the same order, as service-client endpoints */
    public array $endpoints;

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

        $this->endpoints = array_map(self::endpointOf(...), $hosts);
        $this->hosts = array_map(static fn(ServiceEndpoint $endpoint): string => $endpoint->baseUri(), $this->endpoints);
        self::checkCredentials(username: $username, password: $password, apiKey: $apiKey);

        if (($username !== null || $apiKey !== '') && array_filter($this->endpoints, self::exposed(...)) !== []) {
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

    /** A base URL, checked, as the endpoint the HTTP transport sends to. */
    private static function endpointOf(mixed $url): ServiceEndpoint
    {
        if (!is_string($url) || preg_match('/\A[\x21-\x7E]{1,2048}\z/', $url) !== 1) {
            throw self::badHost();
        }

        $parts = parse_url($url);

        if (!self::base($parts)) {
            throw self::badHost();
        }

        $tls = $parts['scheme'] === 'https';

        try {
            return new ServiceEndpoint(
                host: trim($parts['host'], '[]'),
                port: $parts['port'] ?? ($tls ? 443 : 80),
                protocol: Protocol::Http,
                tls: $tls,
                basePath: rtrim($parts['path'] ?? '', '/'),
            );
        } catch (ServiceClientException $error) {
            throw ConfigurationException::invalidOption(option: 'hosts', rule: 'must name each host by a host name or an IP address', previous: $error);
        }
    }

    private static function badHost(): ConfigurationException
    {
        return ConfigurationException::invalidOption('hosts', 'must hold http or https URLs with a host, an optional port and path, and no credentials, query or fragment');
    }

    /**
     * A scheme of http or https, a host, a port in range, and nothing that does not belong in a base URL.
     *
     * @param array{scheme?: string, host?: string, port?: int, user?: string, pass?: string, path?: string, query?: string, fragment?: string}|false $parts
     *
     * @phpstan-assert-if-true array{scheme: string, host: string, port?: int, path?: string} $parts
     *
     * @psalm-assert-if-true array{scheme: string, host: string, port?: int, path?: string} $parts
     */
    private static function base(array|false $parts): bool
    {
        return is_array($parts)
            && in_array(needle: $parts['scheme'] ?? '', haystack: ['http', 'https'], strict: true)
            && ($parts['host'] ?? '') !== ''
            && array_diff(array_keys($parts), ['scheme', 'host', 'port', 'path']) === []
            && (!isset($parts['port']) || ($parts['port'] >= 1 && $parts['port'] <= 65535));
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
    private static function exposed(ServiceEndpoint $endpoint): bool
    {
        return !$endpoint->tls && !in_array(needle: strtolower($endpoint->host), haystack: ['127.0.0.1', '::1', 'localhost'], strict: true);
    }
}
