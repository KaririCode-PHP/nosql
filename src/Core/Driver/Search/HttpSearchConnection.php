<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Driver\Search;

use KaririCode\NoSql\Contract\Search\SearchConnection;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\ConnectionLostException;
use KaririCode\NoSql\Exception\InvalidSearchArgumentException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResponse;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\Exception\ScCode;
use KaririCode\ServiceClient\Exception\ServiceClientException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Exception\UpstreamErrorException;
use KaririCode\ServiceClient\ValueObject\ServiceRequest;
use KaririCode\ServiceClient\ValueObject\ServiceResponse;

// ── Driver: HttpSearchConnection ─────────────────────────────────────
// An Elasticsearch or OpenSearch cluster through kariricode/service-client.
// ─────────────────────────────────────────────────────────────────────

/**
 * Sends each request to a host of the parameters through a transport of
 * kariricode/service-client: by default its HttpTransport, HTTP/1.1 over
 * PHP streams, which verifies TLS peers and their names and never follows
 * a redirect. The credentials go in the Authorization header and never in
 * a URL. A host that does not answer a read passes it to the next host,
 * and the connection stays on the one that answered; a write goes to one
 * host only, since a write whose answer was lost may have run (6201).
 * `connect()` asks the cluster for its root document, so a wrong host or
 * refused credentials surface there (6200).
 *
 * Preconditions: a transport that supports HTTP. The transport holds the
 * time limit of a request and the size limit of an answer: the default
 * HttpTransport waits 30 seconds and reads up to 16 MiB, so pass
 * `new HttpTransport(defaultTimeoutSeconds: …, maxResponseBytes: …)` for
 * other limits.
 *
 * Thread-safety: keeps the host in use; one request at a time.
 *
 * Side effects: network I/O.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
 * use KaririCode\NoSql\ValueObject\SearchConnectionParams;
 * use KaririCode\NoSql\ValueObject\SearchRequest;
 * use KaririCode\ServiceClient\Contract\Transport;
 * use KaririCode\ServiceClient\Enum\Protocol;
 * use KaririCode\ServiceClient\ValueObject\ServiceRequest;
 * use KaririCode\ServiceClient\ValueObject\ServiceResponse;
 *
 * // stands in for the network
 * $transport = new class implements Transport {
 *     public function send(ServiceRequest $request): ServiceResponse
 *     {
 *         return $request->method === 'GET'
 *             ? new ServiceResponse(200, '{"cluster_name":"shop"}')
 *             : new ServiceResponse(429, '', ['Retry-After' => '30']);
 *     }
 *
 *     public function supports(Protocol $protocol): bool
 *     {
 *         return true;
 *     }
 * };
 *
 * $params = new SearchConnectionParams(hosts: ['https://search.internal:9200']);
 * $connection = new HttpSearchConnection($params, $transport);
 *
 * assert($connection->send(new SearchRequest('GET', '/'))->body === '{"cluster_name":"shop"}');
 * assert($connection->send(new SearchRequest('POST', '/_bulk'))->retryAfterSeconds === 30);
 * ```
 *
 * References: ADR-020; ADR-021; kariricode/service-client, Transport and
 * HttpTransport; RFC 9110.
 *
 * @api
 */
final class HttpSearchConnection implements SearchConnection
{
    private bool $connected = false;

    private int $current = 0;

    public function __construct(
        private readonly SearchConnectionParams $params,
        private readonly Transport $transport = new HttpTransport(),
    ) {}

    #[\Override]
    public function connect(): void
    {
        try {
            $response = $this->send(new SearchRequest(method: 'GET', path: '/', operation: 'connect'));
        } catch (ConnectionException $error) {
            throw ConnectionFailedException::toSearchCluster($this->params->endpoint(), $error);
        }

        if ($response->status !== 200) {
            $this->connected = false;

            throw ConnectionFailedException::toSearchCluster($this->params->endpoint());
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

    /**
     * @throws ConnectionException      when no host answered a read or the transport sent nothing (6200), or the write got no answer (6201)
     * @throws ArgumentException        when the transport refused to send the request (6306)
     * @throws UnexpectedReplyException when the answer is not one the client can read (6307)
     */
    #[\Override]
    public function send(SearchRequest $request): SearchResponse
    {
        $attempts = $request->reads() ? count($this->params->endpoints) : 1;
        $failure = null;

        for ($attempt = 0; $attempt < $attempts; ++$attempt) {
            try {
                return $this->exchange($request);
            } catch (TransportException $error) {
                $failure = self::unanswered($request, $error);
                $this->connected = false;
                $this->current = ($this->current + 1) % count($this->params->endpoints);
            } catch (ServiceClientException $error) {
                throw InvalidSearchArgumentException::refusedByTransport(command: $request->operation, previous: $error);
            }
        }

        throw $request->reads()
            ? ConnectionFailedException::searchUnreachable($request->operation, $failure)
            : ConnectionLostException::searchWrite($request->operation, $failure);
    }

    /**
     * @throws ServiceClientException   when the host does not answer (a TransportException) or the transport refuses the request
     * @throws ConnectionException      when a circuit breaker of the transport kept the request back
     * @throws UnexpectedReplyException when the answer has no HTTP status or no body of text
     */
    private function exchange(SearchRequest $request): SearchResponse
    {
        $response = $this->answer($request);
        $this->connected = true;
        $retryAfter = $response->header('Retry-After') ?? '';

        return new SearchResponse(
            status: self::status($request, $response),
            body: is_string($response->body) ? $response->body : throw UnexpectedSearchReplyException::forRequest(command: $request->operation, expected: ReplyShape::TextBody, reply: $response->body),
            retryAfterSeconds: preg_match('/\A\d{1,9}\z/', $retryAfter) === 1 ? (int) $retryAfter : null,
        );
    }

    /** What the transport gives back. One that the application built with interceptors or a circuit breaker can also say it with an exception. */
    private function answer(SearchRequest $request): ServiceResponse
    {
        try {
            return $this->transport->send($this->outgoing($request));
        } catch (UpstreamErrorException $error) {
            return $error->response;
        } catch (CircuitOpenException $error) {
            $this->connected = false;

            throw ConnectionFailedException::searchNotSent($request->operation, $error);
        } catch (ResponseException $error) {
            throw UnexpectedSearchReplyException::forRequest(command: $request->operation, expected: ReplyShape::JsonObject, reply: null, previous: $error);
        }
    }

    /** The request as service-client takes it: the endpoint in use and the headers. */
    private function outgoing(SearchRequest $request): ServiceRequest
    {
        $endpoint = $this->params->endpoints[$this->current];
        $query = $request->query === [] ? '' : '?' . http_build_query(data: $request->query, numeric_prefix: '', arg_separator: '&', encoding_type: PHP_QUERY_RFC3986);
        $headers = ['Accept' => 'application/json'];
        $authorization = $this->params->authorization();

        if ($authorization !== null) {
            $headers['Authorization'] = $authorization;
        }

        if ($request->body !== null) {
            $headers['Content-Type'] = $request->contentType;
        }

        return new ServiceRequest(
            service: 'search',
            method: $request->method,
            protocol: Protocol::Http,
            payload: $request->body,
            headers: $headers,
            metadata: ['path' => $request->path . $query, '_endpoint' => $endpoint->baseUri(), '_host' => $endpoint->host, '_port' => $endpoint->port, '_tls' => $endpoint->tls],
        );
    }

    private static function status(SearchRequest $request, ServiceResponse $response): int
    {
        return $response->statusCode >= 100 && $response->statusCode <= 599
            ? $response->statusCode
            : throw UnexpectedSearchReplyException::forRequest(command: $request->operation, expected: ReplyShape::HttpStatus, reply: $response->statusCode);
    }

    /**
     * A transport failure that left the request without an answer; an
     * answer longer than the transport takes is an answer, so it fails
     * here instead of passing to another host.
     *
     * @throws UnexpectedReplyException for an answer past the transport's size limit
     */
    private static function unanswered(SearchRequest $request, TransportException $error): TransportException
    {
        return $error->errorCode === ScCode::ResponseTooLarge
            ? throw UnexpectedSearchReplyException::forRequest(command: $request->operation, expected: ReplyShape::WithinSizeLimit, reply: null, previous: $error)
            : $error;
    }
}
