<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Driver\Search;

use KaririCode\NoSql\Contract\Search\SearchConnection;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResponse;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Client\RequestExceptionInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

// ── Driver: HttpSearchConnection ─────────────────────────────────────
// An Elasticsearch or OpenSearch cluster through any PSR-18 HTTP client.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends each request to a host of the parameters with the PSR-18 client
 * it is given (Guzzle, Symfony HttpClient, any other), which also holds
 * the timeouts and the TLS settings. The credentials go in the
 * Authorization header and never in a URL. A host that does not answer
 * a read passes it to the next host, and the connection stays on the
 * one that answered; a write goes to one host only, since a write whose
 * answer was lost may have run (6201). `connect()` asks the cluster for
 * its root document, so a wrong host or refused credentials surface
 * there (6200).
 *
 * Preconditions: a PSR-18 client and PSR-17 request and stream factories.
 *
 * Thread-safety: keeps the host in use; one request at a time.
 *
 * Side effects: network I/O.
 *
 * Example:
 *
 *     $factory = new \GuzzleHttp\Psr7\HttpFactory();
 *     $connection = new HttpSearchConnection(
 *         new SearchConnectionParams(hosts: ['https://search.internal:9200'], apiKey: $key),
 *         new \GuzzleHttp\Client(['timeout' => 10, 'connect_timeout' => 2]),
 *         $factory,
 *         $factory,
 *     );
 *
 * References: ADR-020; ADR-021; PSR-17; PSR-18.
 *
 * @api
 */
final class HttpSearchConnection implements SearchConnection
{
    private bool $connected = false;

    private int $current = 0;

    public function __construct(
        private readonly SearchConnectionParams $params,
        private readonly ClientInterface $http,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
    ) {}

    #[\Override]
    public function connect(): void
    {
        try {
            $response = $this->send(new SearchRequest(method: 'GET', path: '/', operation: 'connect'));
        } catch (ConnectionException $error) {
            throw ConnectionException::searchConnectionFailed($this->params->endpoint(), $error);
        }

        if ($response->status !== 200) {
            $this->connected = false;

            throw ConnectionException::searchConnectionFailed($this->params->endpoint());
        }
    }

    #[\Override]
    public function disconnect(): void
    {
        $this->connected = false;
    }

    #[\Override]
    public function isConnected(): bool
    {
        return $this->connected;
    }

    #[\Override]
    public function ping(): bool
    {
        try {
            return $this->send(new SearchRequest(method: 'HEAD', path: '/', operation: 'ping'))->status === 200;
        } catch (NoSqlException) {
            return false;
        }
    }

    #[\Override]
    public function send(SearchRequest $request): SearchResponse
    {
        $attempts = $request->reads() ? count($this->params->hosts) : 1;
        $failure = null;

        for ($attempt = 0; $attempt < $attempts; ++$attempt) {
            try {
                return $this->exchange($request);
            } catch (RequestExceptionInterface $error) {
                throw ArgumentException::invalidSearch(command: $request->operation, rule: 'the HTTP client refused to build the request; the previous exception says why.', previous: $error);
            } catch (ClientExceptionInterface $error) {
                $failure = $error;
                $this->connected = false;
                $this->current = ($this->current + 1) % count($this->params->hosts);
            }
        }

        throw $request->reads()
            ? ConnectionException::searchUnreachable($request->operation, $failure)
            : ConnectionException::searchConnectionLost($request->operation, $failure);
    }

    /**
     * @throws ClientExceptionInterface when the host does not answer
     */
    private function exchange(SearchRequest $request): SearchResponse
    {
        $response = $this->http->sendRequest($this->build($request));
        $this->connected = true;
        $retryAfter = $response->getHeaderLine('Retry-After');

        return new SearchResponse(
            status: $response->getStatusCode(),
            body: (string) $response->getBody(),
            retryAfterSeconds: preg_match('/\A\d{1,9}\z/', $retryAfter) === 1 ? (int) $retryAfter : null,
        );
    }

    private function build(SearchRequest $request): RequestInterface
    {
        $query = $request->query === [] ? '' : '?' . http_build_query(data: $request->query, numeric_prefix: '', arg_separator: '&', encoding_type: PHP_QUERY_RFC3986);
        $built = $this->requests->createRequest($request->method, $this->params->hosts[$this->current] . $request->path . $query)
            ->withHeader('Accept', 'application/json');
        $authorization = $this->params->authorization();

        if ($authorization !== null) {
            $built = $built->withHeader('Authorization', $authorization);
        }

        return $request->body === null
            ? $built
            : $built->withHeader('Content-Type', $request->contentType)->withBody($this->streams->createStream($request->body));
    }
}
