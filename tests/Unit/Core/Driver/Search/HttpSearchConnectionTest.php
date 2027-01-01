<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Driver\Search;

use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Tests\Support\ScriptedTransport;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\ServiceClient\Enum\Protocol;
use KaririCode\ServiceClient\Exception\CircuitOpenException;
use KaririCode\ServiceClient\Exception\InvalidPathException;
use KaririCode\ServiceClient\Exception\ResponseException;
use KaririCode\ServiceClient\Exception\ResponseTooLargeException;
use KaririCode\ServiceClient\Exception\TimeoutException;
use KaririCode\ServiceClient\Exception\TransportErrorException;
use KaririCode\ServiceClient\Exception\TransportException;
use KaririCode\ServiceClient\Exception\UpstreamErrorException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(HttpSearchConnection::class)]
final class HttpSearchConnectionTest extends TestCase
{
    #[Test]
    public function aRequestGoesToTheHostWithItsHeadersQueryAndBody(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::answer(201, '{"_id":"1"}', ['Content-Type' => 'application/json']));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['https://s.internal:9200/prefix'], username: 'app', password: 'pw'), $transport);

        $response = $connection->send(new SearchRequest(method: 'PUT', path: '/o/_doc/1', query: ['refresh' => 'wait_for', 'routing' => 'a b'], body: '{"n":1}', operation: 'index'));

        self::assertSame([201, '{"_id":"1"}', null], [$response->status, $response->body, $response->retryAfterSeconds]);
        $sent = $transport->sent(0);
        self::assertSame(['search', 'PUT', Protocol::Http, '{"n":1}', null], [$sent->service, $sent->method, $sent->protocol, $sent->payload, $sent->timeoutSeconds]);
        self::assertSame('https://s.internal:9200/prefix/o/_doc/1?refresh=wait_for&routing=a%20b', $transport->url(0));
        self::assertSame(['Accept' => 'application/json', 'Authorization' => 'Basic ' . base64_encode('app:pw'), 'Content-Type' => 'application/json'], $sent->headers);
        self::assertSame(['s.internal', 9200, true], [$sent->metadata['_host'] ?? null, $sent->metadata['_port'] ?? null, $sent->metadata['_tls'] ?? null]);
        self::assertTrue($connection->isConnected());
    }

    #[Test]
    public function aRequestWithoutBodyOrCredentialsCarriesNeither(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::answer(200));

        (new HttpSearchConnection(new SearchConnectionParams(), $transport))->send(new SearchRequest('HEAD', '/o'));

        self::assertSame('http://127.0.0.1:9200/o', $transport->url(0));
        self::assertSame([['Accept' => 'application/json'], null], [$transport->sent(0)->headers, $transport->sent(0)->payload]);
    }

    #[Test]
    public function aBulkBodyIsSentAsNdjsonWithTheApiKey(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::answer(200, '{}'));

        (new HttpSearchConnection(new SearchConnectionParams(hosts: ['https://s'], apiKey: 'a2V5'), $transport))->send(new SearchRequest(method: 'POST', path: '/_bulk', body: "{}\n", contentType: SearchRequest::NDJSON));

        self::assertSame('application/x-ndjson', $transport->sent(0)->header('Content-Type'));
        self::assertSame('ApiKey a2V5', $transport->sent(0)->header('Authorization'));
        self::assertSame('https://s/_bulk', $transport->url(0));
    }

    #[Test]
    public function anErrorStatusIsAnAnswerAndRetryAfterIsRead(): void
    {
        $transport = new ScriptedTransport(
            ScriptedTransport::answer(429, '{"error":{}}', ['retry-after' => '30']),
            ScriptedTransport::answer(503, '', ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']),
            ScriptedTransport::answer(100),
            ScriptedTransport::answer(599),
        );
        $connection = new HttpSearchConnection(new SearchConnectionParams(), $transport);

        $first = $connection->send(new SearchRequest('GET', '/'));
        $second = $connection->send(new SearchRequest('GET', '/'));

        self::assertSame([429, '{"error":{}}', 30], [$first->status, $first->body, $first->retryAfterSeconds]);
        self::assertSame([503, null], [$second->status, $second->retryAfterSeconds]);
        self::assertSame([100, 599], [$connection->send(new SearchRequest('GET', '/'))->status, $connection->send(new SearchRequest('GET', '/'))->status]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnswerWithoutAStatusOrATextBodyIsUnexpected(): void
    {
        foreach ([[ScriptedTransport::answer(0), 'is not an HTTP status: it is int.'], [ScriptedTransport::answer(600), 'is not an HTTP status'], [ScriptedTransport::answer(200, ['decoded']), 'is not a body of text: it is an array of 1 elements.']] as [$answer, $message]) {
            try {
                (new HttpSearchConnection(new SearchConnectionParams(), new ScriptedTransport($answer)))->send(new SearchRequest(method: 'GET', path: '/', operation: 'get'));
                self::fail('The answer was read.');
            } catch (UnexpectedReplyException $error) {
                self::assertStringContainsString($message, $error->getMessage());
            }
        }
    }

    #[Test]
    public function aReadGoesToTheNextHostAndStaysThere(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::refused(), ScriptedTransport::answer(200, '{}'), ScriptedTransport::answer(201, '{}'));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $transport);

        self::assertSame(200, $connection->send(new SearchRequest('GET', '/o/_doc/1'))->status);
        self::assertSame(201, $connection->send(new SearchRequest('PUT', '/o/_doc/1'))->status);
        self::assertSame(['http://127.0.0.1:1/o/_doc/1', 'http://127.0.0.1:2/o/_doc/1', 'http://127.0.0.1:2/o/_doc/1'], [$transport->url(0), $transport->url(1), $transport->url(2)]);
    }

    #[Test]
    public function aSearchSentAsAPostIsAReadAndGoesToTheNextHost(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::refused(), ScriptedTransport::answer(200, '{}'));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $transport);

        self::assertSame(200, $connection->send(new SearchRequest(method: 'POST', path: '/o/_search', body: '{}', operation: 'search', safe: true))->status);
        self::assertSame(['http://127.0.0.1:1/o/_search', 'http://127.0.0.1:2/o/_search'], [$transport->url(0), $transport->url(1)]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aReadNoHostAnswersIsUnreachable(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::refused(), TimeoutException::timeout('search', 30.0));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $transport);

        try {
            $connection->send(new SearchRequest(method: 'GET', path: '/', operation: 'search'));
            self::fail('No host answered and nothing failed.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionFailed, $error->errorCode);
            self::assertSame('[NS_6200] search could not reach the search cluster: no host answered.', $error->getMessage());
            self::assertInstanceOf(TransportException::class, $error->getPrevious());
            self::assertStringContainsString('did not answer within 30 s', $error->getPrevious()->getMessage());
        }

        self::assertCount(2, $transport->requests);
        self::assertFalse($connection->isConnected());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWriteIsNeverSentTwice(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::refused(), ScriptedTransport::answer(200, '{}'));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $transport);

        try {
            $connection->send(new SearchRequest(method: 'POST', path: '/o/_doc', operation: 'index'));
            self::fail('A write was sent to a second host.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionLost, $error->errorCode);
            self::assertSame('[NS_6201] The connection to the search cluster broke while index ran; the server may or may not have run it.', $error->getMessage());
            self::assertInstanceOf(TransportException::class, $error->getPrevious());
        }

        self::assertCount(1, $transport->requests);
        self::assertSame(200, $connection->send(new SearchRequest('GET', '/'))->status);
        self::assertSame('http://127.0.0.1:2/', $transport->url(1));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnswerCutShortSendsAReadToTheNextHostAndLeavesAWriteOpen(): void
    {
        $params = new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']);
        $reads = new ScriptedTransport(TransportErrorException::bodyCutShort('search'), ScriptedTransport::answer(200, '{}'));
        $writes = new ScriptedTransport(TransportErrorException::bodyCutShort('search'), ScriptedTransport::answer(200, '{}'));

        self::assertSame(200, new HttpSearchConnection($params, $reads)->send(new SearchRequest('GET', '/o/_doc/1'))->status);
        self::assertSame('http://127.0.0.1:2/o/_doc/1', $reads->url(1));

        try {
            new HttpSearchConnection($params, $writes)->send(new SearchRequest(method: 'PUT', path: '/o/_doc/1', body: '{}', operation: 'index'));
            self::fail('A write whose answer was cut counted as done, or was sent again.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionLost, $error->errorCode);
        }

        self::assertCount(1, $writes->requests);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnswerPastTheSizeLimitIsAnAnswerAndGoesNowhereElse(): void
    {
        $transport = new ScriptedTransport(ResponseTooLargeException::responseTooLarge('search', 1024), ScriptedTransport::answer(200, '{}'));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $transport);

        try {
            $connection->send(new SearchRequest(method: 'POST', path: '/o/_search', body: '{}', operation: 'search', safe: true));
            self::fail('An answer past the limit was read or sent elsewhere.');
        } catch (UnexpectedReplyException $error) {
            self::assertSame('[NS_6307] The reply to search is not an answer within the size limit of the transport: it is null.', $error->getMessage());
            self::assertInstanceOf(TransportException::class, $error->getPrevious());
        }

        self::assertCount(1, $transport->requests);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRequestTheTransportRefusesIsAnArgumentFailure(): void
    {
        $transport = new ScriptedTransport(InvalidPathException::invalidPath(), ScriptedTransport::answer(200, '{}'));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $transport);

        try {
            $connection->send(new SearchRequest(method: 'GET', path: '/', operation: 'get'));
            self::fail('The refusal of the transport was not reported.');
        } catch (ArgumentException $error) {
            self::assertSame('[NS_6306] get: the HTTP transport refused to send the request; the previous exception says why.', $error->getMessage());
            self::assertInstanceOf(InvalidPathException::class, $error->getPrevious());
        }

        self::assertCount(1, $transport->requests);
    }

    #[Test]
    public function connectAsksForTheRootDocument(): void
    {
        $transport = new ScriptedTransport(ScriptedTransport::answer(200, '{"version":{}}'));
        $connection = new HttpSearchConnection(new SearchConnectionParams(), $transport);

        self::assertFalse($connection->isConnected());
        $connection->connect();

        self::assertTrue($connection->isConnected());
        self::assertSame(['GET', 'http://127.0.0.1:9200/'], [$transport->sent(0)->method, $transport->url(0)]);

        $connection->disconnect();
        self::assertFalse($connection->isConnected());
    }

    #[Test]
    #[Group('fail-closed')]
    public function connectFailsWithTheEndpointAndNoSecret(): void
    {
        foreach ([ScriptedTransport::refused(), ScriptedTransport::answer(401, '{}')] as $answer) {
            $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['https://s.internal'], username: 'app', password: 's3cr3t'), new ScriptedTransport($answer));

            try {
                $connection->connect();
                self::fail('The connection opened.');
            } catch (ConnectionException $error) {
                self::assertSame('[NS_6200] Could not connect to the search cluster at "https://s.internal".', $error->getMessage());
                self::assertStringNotContainsString('s3cr3t', $error->getMessage());
            }

            self::assertFalse($connection->isConnected());
        }
    }

    #[Test]
    public function pingNeverThrows(): void
    {
        $up = new ScriptedTransport(ScriptedTransport::answer(200));

        self::assertTrue((new HttpSearchConnection(new SearchConnectionParams(), $up))->ping());
        self::assertFalse((new HttpSearchConnection(new SearchConnectionParams(), new ScriptedTransport(ScriptedTransport::answer(401))))->ping());
        self::assertFalse((new HttpSearchConnection(new SearchConnectionParams(), new ScriptedTransport(ScriptedTransport::refused())))->ping());
        self::assertSame('HEAD', $up->sent(0)->method);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theDefaultTransportIsServiceClientsHttpTransport(): void
    {
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:9']));

        self::assertFalse($connection->ping());

        try {
            $connection->connect();
            self::fail('A port nothing listens on answered.');
        } catch (ConnectionException $error) {
            self::assertInstanceOf(TransportException::class, $error->getPrevious()?->getPrevious());
        }
    }

    /** All three came back as an argument failure, as if the request were wrong. */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('kindsOfRequest')]
    public function anOpenCircuitOfTheTransportIsAClusterThatCannotBeReached(string $method, string $operation): void
    {
        $open = CircuitOpenException::circuitOpen('search', 5);
        $transport = new ScriptedTransport(ScriptedTransport::answer(200, '{}'), $open, ScriptedTransport::answer(200, '{}'));
        $connection = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $transport);
        $connection->connect();

        try {
            $connection->send(new SearchRequest(method: $method, path: '/o/_doc/1', body: $method === 'GET' ? null : '{}', operation: $operation));
            self::fail('The open circuit was not reported.');
        } catch (ConnectionException $error) {
            self::assertSame("[NS_6200] {$operation} was not sent to the search cluster: a circuit breaker of the transport is open.", $error->getMessage());
            self::assertSame($open, $error->getPrevious());
        }

        self::assertCount(2, $transport->requests, 'one circuit stands for the whole cluster, so no other host is asked');
        self::assertFalse($connection->isConnected());
    }

    /** @return iterable<string, array{string, string}> */
    public static function kindsOfRequest(): iterable
    {
        yield 'a read' => ['GET', 'get'];
        yield 'a write' => ['PUT', 'index'];
    }

    #[Test]
    public function anAnswerThatACircuitBreakerCarriesInAnExceptionIsTheAnswer(): void
    {
        $answer = ScriptedTransport::answer(503, '{"error":"no master"}', ['Retry-After' => '7']);
        $connection = new HttpSearchConnection(new SearchConnectionParams(), new ScriptedTransport(UpstreamErrorException::serverError('search', $answer)));

        $response = $connection->send(new SearchRequest(method: 'GET', path: '/', operation: 'get'));

        self::assertSame([503, '{"error":"no master"}', 7], [$response->status, $response->body, $response->retryAfterSeconds]);
        self::assertTrue($connection->isConnected());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAnswerThatTheTransportCannotDecodeIsUnexpected(): void
    {
        $failure = ResponseException::bodyNotJson();
        $connection = new HttpSearchConnection(new SearchConnectionParams(), new ScriptedTransport($failure));

        try {
            $connection->send(new SearchRequest(method: 'GET', path: '/', operation: 'get'));
            self::fail('The answer was not reported.');
        } catch (UnexpectedReplyException $error) {
            self::assertSame([NoSqlCode::UnexpectedSearchReply, $failure], [$error->errorCode, $error->getPrevious()]);
        }
    }
}
