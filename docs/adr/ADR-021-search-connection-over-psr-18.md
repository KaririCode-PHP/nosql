# ADR-021: The Search Connection over PSR-18

## Status

Accepted — V4.2.0

## Date

2026-12-16

## Context

Elasticsearch and OpenSearch speak HTTP. PHP applications already hold
an HTTP client (Guzzle, Symfony HttpClient, others) configured with
their timeouts, proxies, TLS settings and connection pooling, and PSR-18
lets a library use it without choosing it. The vendors' clients each
bring a transport of their own (ADR-020).

A cluster has several nodes, with or without a load balancer in front,
so a connection takes several hosts. Moving a request to the next host
when one does not answer is safe only for a request that does not
change the cluster: a write whose answer was lost cannot be told from a
write that never arrived, and sending it again can index a document
twice (an index request without an id creates a new one each time) or
apply an update twice.

Both servers take credentials in the Authorization header: Basic for a
user, and Elasticsearch `ApiKey` with the encoded key it returns when
the key is created. A URL with `user:password@` ends up in logs, proxy
records and exception messages, and Basic over plain HTTP hands the
password to anyone on the path.

### Prior Art

- PSR-7 (HTTP messages), PSR-17 (HTTP factories), PSR-18 (HTTP client).
- RFC 9110: safe methods (GET, HEAD) and `Retry-After`; RFC 7617, the
  Basic scheme.
- elastic-transport-php: a node pool, retries on network failures,
  sniffing.
- ADR-018 (this package): credentials never in the connection string;
  fail-closed defaults.

## Decision

- `Driver\Search\HttpSearchConnection` takes SearchConnectionParams, a
  PSR-18 `ClientInterface` and PSR-17 request and stream factories. The
  package requires psr/http-client, psr/http-factory and
  psr/http-message, and suggests guzzlehttp/guzzle and
  symfony/http-client. Timeouts, TLS verification, proxies and pooling
  are the HTTP client's settings.
- Hosts are base URLs: `http` or `https`, a host, an optional port (1 to
  65535) and path, nothing else; a trailing slash is dropped and the
  request's path is appended.
- A request that only reads passes to the next host when a host does
  not answer (a PSR-18 `ClientExceptionInterface` that is not a
  `RequestExceptionInterface`), and the connection stays on the host
  that answered: GET, HEAD and the POSTs the client marks safe
  (`SearchRequest::$safe`: a search, a count, mget, a scan's first
  page). When no host answers, ConnectionException 6200. Any other
  request goes to one host; when it does not answer, 6201 says the
  server may or may not have run it, and nothing is sent again. There
  are no retries with backoff and no sniffing.
- An HTTP answer is never a connection failure: its status, body and
  `Retry-After` seconds go back to the client, which maps them
  (ADR-020).
- Credentials are a username and password (Basic) or an API key
  (`ApiKey`), never both. They travel in the Authorization header only;
  a host with credentials in it is refused. They are
  `#[\SensitiveParameter]` and masked in `__debugInfo()`, and messages
  name the hosts, which hold none. Credentials over plain HTTP are
  refused when the parameters are built (6370), unless every host is
  the loopback (127.0.0.1, [::1], localhost, in any case).
- `connect()` reads the cluster's root document, so a wrong host or
  refused credentials fail while the application boots (6200); `ping()`
  sends HEAD `/` and never throws; `isConnected()` says whether the last
  request was answered; `disconnect()` forgets it, since the sockets
  belong to the HTTP client.
- A request the HTTP client refuses to build (`RequestExceptionInterface`)
  is ArgumentException 6306, with the client's exception as the previous
  one.

## Consequences

### Positive

- Any PSR-18 client works; the suites run one server through Guzzle and
  the other through Symfony HttpClient's PSR-18 client.
- Searches keep working while one node is down; writes never run twice
  because of the connection.
- Credentials cannot leak through a URL, and cannot cross the network
  in clear text to another machine.

### Negative

- No node sniffing and no retries with backoff: a 429 is thrown with its
  Retry-After for the application to decide, and a write without an
  answer is the application's to check.
- TLS verification is as strict as the HTTP client is configured; the
  package cannot see it (SECURITY.md).

## Alternatives Considered

- **The vendors' transports:** a second HTTP stack next to the
  application's, and two of them for the two servers.
- **cURL directly:** a transport to keep correct, for nothing a PSR-18
  client lacks.
- **Retry every request on the next host:** duplicate documents and
  double updates when an answer is lost after the write.
- **Credentials in the host URLs:** they would reach logs and messages
  with the endpoint.

## References

- ADR-006; ADR-018; ADR-020; SPEC-001 §5.2.
- PSR-7, PSR-17, PSR-18; RFC 9110, "Safe Methods" and "Retry-After";
  RFC 7617; Elasticsearch, "Create API key" and "API key
  authentication".
