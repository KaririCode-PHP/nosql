<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Search;

use GuzzleHttp\Psr7\HttpFactory;
use KaririCode\NoSql\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Search\RestSearchClient;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;

/**
 * The Search suite against OpenSearch, named by NOSQL_OPENSEARCH_URL
 * (`http://127.0.0.1:9201`), through Symfony HttpClient's PSR-18 client,
 * so the connection is shown to need nothing beyond PSR-18 and PSR-17.
 */
#[CoversClass(RestSearchClient::class)]
#[CoversClass(HttpSearchConnection::class)]
final class OpenSearchTest extends SearchTestCase
{
    #[\Override]
    protected static function urlVariable(): string
    {
        return 'NOSQL_OPENSEARCH_URL';
    }

    #[\Override]
    protected static function http(): array
    {
        $factory = new HttpFactory();

        return [new Psr18Client(HttpClient::create(['timeout' => 30]), $factory, $factory), $factory, $factory];
    }
}
