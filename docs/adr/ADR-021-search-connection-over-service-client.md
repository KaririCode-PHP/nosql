# ADR-021: The Search Connection over kariricode/service-client

## Status

Accepted — V4.2.0

## Date

2026-12-16

## Context

Elasticsearch and OpenSearch speak HTTP. The ecosystem already has an
outbound HTTP transport: kariricode/service-client's HttpTransport sends
HTTP/1.1 over PHP streams, without ext-curl; it verifies TLS peers and
their names, returns redirects instead of following them, so
credentials never reach another origin, refuses header values that
could inject a line, caps the size of an answer, and names no URL in
its messages. It depends only on kariricode/contract and
kariricode/exception, which this package already requires. A PSR-18
client (Guzzle, Symfony HttpClient) would bring an HTTP stack from
outside the ecosystem for the same job, and the vendors' clients bring
transports of their own (ADR-020).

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

- kariricode/service-client 4.2 (6.0 since 6.1.0): the `Transport` contract, which takes a
  `ServiceRequest` carrying the endpoint metadata (`_endpoint`, `_host`,
  `_port`, `_tls`) and returns a `ServiceResponse`, 4xx and 5xx
  included; `HttpTransport`; `ServiceEndpoint`; its ADR-008, the
  hardening of the HTTP transport.
- RFC 9110: safe methods (GET, HEAD) and `Retry-After`; RFC 7617, the
  Basic scheme.
- ADR-018 (this package): credentials never in the connection string;
  fail-closed defaults.

## Decision

- kariricode/service-client is a requirement, and the package requires
  no HTTP library from outside the ecosystem.
  `Driver\Search\HttpSearchConnection` takes SearchConnectionParams and
  a service-client `Transport`, `HttpTransport` by default; the
  transport is the seam the suites replace with a scripted one. The
  connection sends to the transport directly, with the metadata the
  `Transport` contract names: it picks the host itself, so the
  resolver of `ServiceClient` and its retries have no part in it.
- Each host is a base URL (`http` or `https`, a host, an optional port
  and path, nothing else) and a `ServiceEndpoint` built from it when the
  parameters are built; a host the endpoint refuses, such as a name
  with an underscore, fails there (6370, with service-client's exception
  as the previous one).
- A request that only reads passes to the next host when a host does
  not answer (a `TransportException`: no connection, a time-out, a
  broken read), and the connection stays on the host that answered: GET,
  HEAD and the POSTs the client marks safe (`SearchRequest::$safe`: a
  search, a count, mget, a scan's first page). When no host answers,
  ConnectionException 6200. Any other request goes to one host; when it
  does not answer, 6201 says the server may or may not have run it, and
  nothing is sent again. An answer past the transport's size limit is
  an answer: 6307, sent to no other host. There are no retries with
  backoff and no sniffing.
- An HTTP answer is never a connection failure: its status, body and
  `Retry-After` seconds go back to the client, which maps them
  (ADR-020).
- Credentials are a username and password (Basic) or an API key
  (`ApiKey`), never both. They travel in the Authorization header only;
  a host with credentials in it is refused. They are
  `#[\SensitiveParameter]` and masked in `__debugInfo()`, and messages
  name the hosts, which hold none. Credentials over plain HTTP are
  refused when the parameters are built (6370), unless every host is
  the loopback (127.0.0.1, ::1, localhost, in any case).
- The time limit of a request and the size limit of an answer are the
  transport's: `new HttpTransport(defaultTimeoutSeconds: …,
  maxResponseBytes: …)`, 30 seconds and 16 MiB by default. TLS peers are
  checked against the certificates PHP's OpenSSL trusts (`openssl.cafile`,
  `openssl.capath`, or the system's store), so a cluster signed by a
  private authority, as Elasticsearch's own security setup does, needs
  that authority there.
- `connect()` reads the cluster's root document, so a wrong host or
  refused credentials fail while the application boots (6200); `ping()`
  sends HEAD `/` and never throws; `isConnected()` says whether the last
  request was answered; `disconnect()` forgets it, since each request
  opens its own connection.
- A request the transport refuses to send (a header, a method or a path
  it cannot carry) is ArgumentException 6306, with service-client's
  exception as the previous one.

## Amendment — service-client 6 (2026-12-29)

Since 6.1.0 the package requires kariricode/service-client ^6.0, whose
transports report an answer that stops before its end, or whose headers or
length are malformed, instead of returning what arrived. The connection treats
it as a host that does not answer: a request that only reads passes to the next
host, and any other ends in ConnectionLostException 6201. 6.0.1 with
service-client 5 could take the part for the whole; refusing it within 6.x is an
exception to Specification 4.11.0 §32.3, made to correct a wrong result.

## Amendment — 6.2.0 (2027-01-01): what a transport of the application can say

A transport that the application builds with the interceptors or the circuit breakers of
service-client has three failures that the default one never has. All were
ArgumentException 6306, as if the request were wrong:

- `CircuitOpenException`: the request was not sent, so a read and a write both end in
  ConnectionFailedException 6200. No other host is asked, because one circuit stands for
  the service, not for a host.
- `UpstreamErrorException` holds the answer of the cluster, a 5xx: the connection returns
  that answer, and the client reads its error as any other.
- `ResponseException`: the transport could not decode the answer, UnexpectedReplyException
  6307.

Another code for the same failure is an exception to Specification 4.11.0 §32.3.

## Consequences

### Positive

- The Search family adds one KaririCode requirement and no HTTP stack
  from outside the ecosystem; its requests get the same transport
  hardening as every other outbound call of a KaririCode application.
- Searches keep working while one node is down; writes never run twice
  because of the connection.
- Credentials cannot leak through a URL, and cannot cross the network
  in clear text to another machine.

### Negative

- Each request opens its own connection, with its own TCP and TLS
  handshakes: no keep-alive.
- The certificate authority is set through PHP's OpenSSL settings, not
  per connection.
- No node sniffing and no retries with backoff: a 429 is thrown with its
  Retry-After for the application to decide, and a write without an
  answer is the application's to check. ServiceClient's interceptors
  (tracing, circuit breaker) do not see the search requests; the
  package's events (ADR-013) are where they are observed.

## Alternatives Considered

- **A PSR-18 client (Guzzle, Symfony HttpClient):** a second HTTP stack,
  from outside the ecosystem, for what kariricode/service-client
  already does.
- **ServiceClient with a resolver:** one endpoint per service name and
  retries by its own rules, where the connection must pick the host and
  must never send a write twice.
- **The vendors' transports:** a stack per server (ADR-020).
- **cURL directly:** a transport to keep correct, for nothing
  service-client's lacks.
- **Retry every request on the next host:** duplicate documents and
  double updates when an answer is lost after the write.

## References

- ADR-006; ADR-013; ADR-018; ADR-020; SPEC-001 §5.2.
- kariricode/service-client 4.2 (`Transport`, `HttpTransport`,
  `ServiceEndpoint`, ADR-008); RFC 9110, "Safe Methods" and
  "Retry-After"; RFC 7617; Elasticsearch, "Create API key" and "API key
  authentication"; PHP manual, "SSL context options" and the
  `openssl.cafile` setting.
