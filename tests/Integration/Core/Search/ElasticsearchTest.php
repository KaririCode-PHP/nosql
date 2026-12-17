<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Search;

use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The Search suite against Elasticsearch, named by
 * NOSQL_ELASTICSEARCH_URL (`http://127.0.0.1:9200`), through
 * service-client's HttpTransport as the connection builds it.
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
    protected static function transport(): Transport
    {
        return new HttpTransport();
    }
}
