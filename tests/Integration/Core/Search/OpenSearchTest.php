<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Search;

use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\ServiceClient\Contract\Transport;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The Search suite against OpenSearch, named by NOSQL_OPENSEARCH_URL
 * (`http://127.0.0.1:9201`), through an HttpTransport with a size limit
 * of its own, as an application with larger pages would configure it.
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
    protected static function transport(): Transport
    {
        return new HttpTransport(defaultTimeoutSeconds: 10.0, maxResponseBytes: 64 * 1024 * 1024);
    }
}
