<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Driver\Search;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use KaririCode\NoSql\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;
use KaririCode\NoSql\ValueObject\SearchRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Throwable;

#[CoversClass(HttpSearchConnection::class)]
final class HttpSearchConnectionTest extends TestCase
{
    /** @var list<RequestInterface> */
    private array $history = [];

    #[Test]
    public function aRequestGoesToTheHostWithItsHeadersQueryAndBody(): void
    {
        $connection = $this->connection(new SearchConnectionParams(hosts: ['https://s.internal:9200/prefix'], username: 'app', password: 'pw'), new Response(201, ['Content-Type' => 'application/json'], '{"_id":"1"}'));

        $response = $connection->send(new SearchRequest(method: 'PUT', path: '/o/_doc/1', query: ['refresh' => 'wait_for', 'routing' => 'a b'], body: '{"n":1}', operation: 'index'));

        self::assertSame([201, '{"_id":"1"}', null], [$response->status, $response->body, $response->retryAfterSeconds]);
        $sent = $this->sent(0);
        self::assertSame('PUT', $sent->getMethod());
        self::assertSame('https://s.internal:9200/prefix/o/_doc/1?refresh=wait_for&routing=a%20b', (string) $sent->getUri());
        self::assertSame(['application/json'], $sent->getHeader('Accept'));
        self::assertSame(['application/json'], $sent->getHeader('Content-Type'));
        self::assertSame(['Basic ' . base64_encode('app:pw')], $sent->getHeader('Authorization'));
        self::assertSame('{"n":1}', (string) $sent->getBody());
        self::assertTrue($connection->isConnected());
    }

    #[Test]
    public function aRequestWithoutBodyOrCredentialsCarriesNeither(): void
    {
        $connection = $this->connection(new SearchConnectionParams(), new Response(200));

        $connection->send(new SearchRequest('HEAD', '/o'));

        $sent = $this->sent(0);
        self::assertSame('http://127.0.0.1:9200/o', (string) $sent->getUri());
        self::assertSame([[], [], ''], [$sent->getHeader('Content-Type'), $sent->getHeader('Authorization'), (string) $sent->getBody()]);
    }

    #[Test]
    public function aBulkBodyIsSentAsNdjsonWithTheApiKey(): void
    {
        $connection = $this->connection(new SearchConnectionParams(hosts: ['https://s'], apiKey: 'a2V5'), new Response(200, [], '{}'));

        $connection->send(new SearchRequest(method: 'POST', path: '/_bulk', body: "{}\n", contentType: SearchRequest::NDJSON));

        self::assertSame(['application/x-ndjson'], $this->sent(0)->getHeader('Content-Type'));
        self::assertSame(['ApiKey a2V5'], $this->sent(0)->getHeader('Authorization'));
    }

    #[Test]
    public function anErrorStatusIsAnAnswerAndRetryAfterIsRead(): void
    {
        $connection = $this->connection(new SearchConnectionParams(), new Response(429, ['Retry-After' => '30'], '{"error":{}}'), new Response(503, ['Retry-After' => 'Wed, 21 Oct 2026 07:28:00 GMT']));

        $first = $connection->send(new SearchRequest('GET', '/'));
        $second = $connection->send(new SearchRequest('GET', '/'));

        self::assertSame([429, '{"error":{}}', 30], [$first->status, $first->body, $first->retryAfterSeconds]);
        self::assertSame([503, null], [$second->status, $second->retryAfterSeconds]);
    }

    #[Test]
    public function aReadGoesToTheNextHostAndStaysThere(): void
    {
        $connection = $this->connection(
            new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']),
            $this->unreachable(),
            new Response(200, [], '{}'),
            new Response(201, [], '{}'),
        );

        self::assertSame(200, $connection->send(new SearchRequest('GET', '/o/_doc/1'))->status);
        self::assertSame(201, $connection->send(new SearchRequest('PUT', '/o/_doc/1'))->status);
        self::assertSame(['127.0.0.1:1', '127.0.0.1:2', '127.0.0.1:2'], [$this->sent(0)->getUri()->getAuthority(), $this->sent(1)->getUri()->getAuthority(), $this->sent(2)->getUri()->getAuthority()]);
    }

    #[Test]
    public function aSearchSentAsAPostIsAReadAndGoesToTheNextHost(): void
    {
        $connection = $this->connection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $this->unreachable(), new Response(200, [], '{}'));

        self::assertSame(200, $connection->send(new SearchRequest(method: 'POST', path: '/o/_search', body: '{}', operation: 'search', safe: true))->status);
        self::assertSame(['127.0.0.1:1', '127.0.0.1:2'], [$this->sent(0)->getUri()->getAuthority(), $this->sent(1)->getUri()->getAuthority()]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aReadNoHostAnswersIsUnreachable(): void
    {
        $connection = $this->connection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $this->unreachable(), $this->unreachable());

        try {
            $connection->send(new SearchRequest(method: 'GET', path: '/', operation: 'search'));
            self::fail('No host answered and nothing failed.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionFailed, $error->errorCode);
            self::assertSame('[NS_6200] search could not reach the search cluster: no host answered.', $error->getMessage());
            self::assertInstanceOf(ConnectException::class, $error->getPrevious());
        }

        self::assertCount(2, $this->history);
        self::assertFalse($connection->isConnected());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aWriteIsNeverSentTwice(): void
    {
        $connection = $this->connection(new SearchConnectionParams(hosts: ['http://127.0.0.1:1', 'http://127.0.0.1:2']), $this->unreachable(), new Response(200, [], '{}'));

        try {
            $connection->send(new SearchRequest(method: 'POST', path: '/o/_doc', operation: 'index'));
            self::fail('A write was sent to a second host.');
        } catch (ConnectionException $error) {
            self::assertSame(NoSqlCode::ConnectionLost, $error->errorCode);
            self::assertSame('[NS_6201] The connection to the search cluster broke while index ran; the server may or may not have run it.', $error->getMessage());
        }

        self::assertCount(1, $this->history);
        self::assertSame(200, $connection->send(new SearchRequest('GET', '/'))->status);
        self::assertSame('127.0.0.1:2', $this->sent(1)->getUri()->getAuthority());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRequestTheHttpClientCannotBuildIsAnArgumentFailure(): void
    {
        $connection = $this->connection(new SearchConnectionParams(), new RequestException('bad request line', new Request('GET', 'http://x')));

        try {
            $connection->send(new SearchRequest(method: 'GET', path: '/', operation: 'get'));
            self::fail('The refusal of the HTTP client was not reported.');
        } catch (ArgumentException $error) {
            self::assertSame('[NS_6306] get: the HTTP client refused to build the request; the previous exception says why.', $error->getMessage());
            self::assertInstanceOf(RequestException::class, $error->getPrevious());
        }
    }

    #[Test]
    public function connectAsksForTheRootDocument(): void
    {
        $connection = $this->connection(new SearchConnectionParams(), new Response(200, [], '{"version":{}}'));

        self::assertFalse($connection->isConnected());
        $connection->connect();

        self::assertTrue($connection->isConnected());
        self::assertSame(['GET', 'http://127.0.0.1:9200/'], [$this->sent(0)->getMethod(), (string) $this->sent(0)->getUri()]);

        $connection->disconnect();
        self::assertFalse($connection->isConnected());
    }

    #[Test]
    #[Group('fail-closed')]
    public function connectFailsWithTheEndpointAndNoSecret(): void
    {
        foreach ([$this->unreachable(), new Response(401, [], '{}')] as $answer) {
            $connection = $this->connection(new SearchConnectionParams(hosts: ['https://s.internal'], username: 'app', password: 's3cr3t'), $answer);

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
        $up = $this->connection(new SearchConnectionParams(), new Response(200));
        $refused = $this->connection(new SearchConnectionParams(), new Response(401));
        $down = $this->connection(new SearchConnectionParams(), $this->unreachable());

        self::assertTrue($up->ping());
        self::assertFalse($refused->ping());
        self::assertFalse($down->ping());
        self::assertSame('HEAD', $this->sent(0)->getMethod());
    }

    private function connection(SearchConnectionParams $params, Response|Throwable ...$answers): HttpSearchConnection
    {
        $stack = HandlerStack::create(new MockHandler(array_values($answers)));
        $stack->push(fn(callable $handler): \Closure => function (RequestInterface $request, array $options) use ($handler): mixed {
            $this->history[] = $request;

            return $handler($request, $options);
        });
        $factory = new HttpFactory();

        return new HttpSearchConnection($params, new Client(['handler' => $stack]), $factory, $factory);
    }

    private function sent(int $position): RequestInterface
    {
        return $this->history[$position] ?? throw new \LogicException("No request was sent at {$position}.");
    }

    private function unreachable(): ConnectException
    {
        return new ConnectException('Connection refused', new Request('GET', 'http://127.0.0.1:1'));
    }
}
