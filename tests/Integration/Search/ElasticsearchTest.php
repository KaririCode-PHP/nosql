<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Search;

use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use KaririCode\NoSql\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Search\RestSearchClient;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The Search suite against Elasticsearch, named by
 * NOSQL_ELASTICSEARCH_URL (`http://127.0.0.1:9200`), through Guzzle.
 */
#[CoversClass(RestSearchClient::class)]
#[CoversClass(HttpSearchConnection::class)]
final class ElasticsearchTest extends SearchTestCase
{
    #[\Override]
    protected static function urlVariable(): string
    {
        return 'NOSQL_ELASTICSEARCH_URL';
    }

    #[\Override]
    protected static function http(): array
    {
        $factory = new HttpFactory();

        return [new Client(['timeout' => 30, 'connect_timeout' => 2]), $factory, $factory];
    }
}
