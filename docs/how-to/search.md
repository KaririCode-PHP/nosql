# Elasticsearch and OpenSearch

## Search (Elasticsearch, OpenSearch)

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;

$connection = new HttpSearchConnection(new SearchConnectionParams(
    hosts: ['https://search1.internal:9200', 'https://search2.internal:9200'],
    apiKey: $key,
));                                                           // HTTP through kariricode/service-client
$search = new RestSearchClient($connection);

$search->index('orders', ['number' => 1042, 'status' => 'open', 'note' => 'urgent order'], '1042');
$order = $search->get('orders', '1042');                     // StoredDocument: source, version, seqNo, primaryTerm; null when missing
$search->update('orders', '1042', ['status' => 'paid']);     // WriteResult::Updated; Noop when nothing changed

$result = $search->search('orders', [
    'query' => ['match' => ['note' => $text]],
    'aggs' => ['by_status' => ['terms' => ['field' => 'status']]],
    'size' => 20,
]);

foreach ($result->hits as $hit) {        // SearchHit: id, score, source, sort values, highlight
    // $hit->source['number'] …
}
// $result->total ($result->totalIsExact), $result->aggregations['by_status']['buckets']
```

The bodies are the query DSL as the APIs take it, arrays sent as JSON
objects; there is no builder (ADR-004). Searches send
`allow_partial_search_results=false`: a shard that fails fails the
search instead of dropping its hits, and a search past the `timeout` of
its body throws OperationTimedOutException (6303). Put input in `match`
or `simple_query_string`, not `query_string`, and keep `script` built
from constants, with values in its `params` (SPEC-001 §11.1).

A write can be conditional on the version it read:

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\ValueObject\WriteOptions;

$stock = $search->get('stock', 'sku-1') ?? throw new LogicException('sku-1 has no stock record.');

try {
    $search->index('stock', ['left' => $stock->source['left'] - 1], 'sku-1',
        new WriteOptions(refresh: Refresh::WaitFor, ifSeqNo: $stock->seqNo, ifPrimaryTerm: $stock->primaryTerm));
} catch (VersionConflictException) {
    // 6301: another writer changed it since it was read; read again
}
```

## Bulk requests, scans and counts

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\ValueObject\SearchBulkAction;

try {
    $done = $search->bulk([
        SearchBulkAction::index('orders', ['number' => 1043, 'status' => 'open'], '1043'),
        SearchBulkAction::update('orders', '1042', ['status' => 'shipped']),
        SearchBulkAction::delete('orders', '1001'),
    ], Refresh::WaitFor);                       // SearchBulkResult: created, updated, deleted, notFound, ids by position
} catch (SearchBulkFailedException $e) {
    $e->failures;                               // [1 => 'document_missing_exception']: the failed actions by position
    $e->result;                                 // what took effect
}

foreach ($search->scan('orders', ['query' => ['term' => ['status' => 'open']]], pageSize: 500) as $hit) {
    // every hit, 500 at a time; the scroll is cleared when the loop ends, after a break too
}

$search->count('orders', ['term' => ['status' => 'open']]);                // the documents that match
$search->deleteByQuery('orders', ['range' => ['total' => ['lt' => 1]]]);   // the documents deleted
```

A scan or a count that not every shard of the index answered throws
CommandFailedException (6300) instead of giving part of the result. A scan
throws it from the loop, after the hits of the earlier pages: when what you
do with a hit is not safe to repeat, collect the hits first.

## Indexes, aliases and templates

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\ValueObject\AliasAction;

$search->putIndexTemplate('orders', [
    'index_patterns' => ['orders-*'],
    'template' => ['settings' => ['number_of_shards' => 1], 'mappings' => ['properties' => ['status' => ['type' => 'keyword']]]],
]);
$search->createIndex('orders-2026-12');                      // shaped by the template

$search->updateAliases([                                     // both actions apply together
    AliasAction::remove('orders-2026-11', 'orders'),
    AliasAction::add('orders-2026-12', 'orders'),
]);
$search->resolveAlias('orders');                             // ['orders-2026-12']

$search->deleteIndex('orders-2026-*');                       // ArgumentException 6306: one exact name, never a pattern
$search->request('GET', '/_cluster/health', ['wait_for_status' => 'yellow', 'timeout' => '5s']);   // any other API
```

An API that acts on one index, alias or template takes one exact name,
so a pattern never reaches `deleteIndex()`: OpenSearch would delete
every index that matches. Searches, scans, counts and `refresh()` take
names and patterns. Neither may hold `%`: an index of yours that has one in
its name, or a name in date math, is reached through `request()`, with the
name in the path encoded by `rawurlencode()`.

## Search connections

```php
// illustrative — needs Elasticsearch or OpenSearch
use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
use KaririCode\ServiceClient\Core\Transport\HttpTransport;

$connections = new ConnectionRegistry([
    'search' => new HttpSearchConnection(
        new SearchConnectionParams(hosts: ['https://search.internal:9200'], username: 'app', password: $secret),
        new HttpTransport(defaultTimeoutSeconds: 10.0, maxResponseBytes: 64 * 1024 * 1024),
    ),
]);

$search = new RestSearchClient($connections->search('search'));
$connections->healthCheck();                                 // ['search' => true] when a host answers
```

| Setting | Behaviour |
|---|---|
| Hosts | base URLs, `http://127.0.0.1:9200` by default; GET, HEAD, searches, counts and mget pass to the next host when one does not answer; writes go to one host |
| Credentials | `username` and `password` (Basic) or `apiKey` (`ApiKey`), only in the Authorization header, never in a URL; https unless every host is the loopback. Log the message of an exception, not a dump of it: the arguments in the trace of its cause hold the request with that header |
| Time limit, size of an answer | the transport's: 30 seconds and 16 MiB with the default HttpTransport |
| TLS | the peer and its name are always verified, against the certificates PHP's OpenSSL trusts (`openssl.cafile`, `openssl.capath` or the system's store); a cluster with a private authority needs it there |

The HTTP goes through kariricode/service-client's HttpTransport, which
never follows a redirect and opens one connection per request; any
other service-client `Transport` can take its place. `connect()` reads
the cluster's root document, so a wrong host or refused credentials fail
while the application boots (6200). A write that gets no answer throws
6201: it may or may not have run, and it is never sent again.
