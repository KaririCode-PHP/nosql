<?php

declare(strict_types=1);

/*
 * The workload of the lane nosql-search, for kcode perf:cachegrind
 * (Specification 4.8.1 §13.4, E-078): an application searches and reads
 * documents of a search cluster on the requests it serves. Devkit passes
 * the number of passes in $argv[1] and counts the instructions of one
 * steady pass. A pass serves 100 requests: each searches an index with a
 * bool query, a sort and a page of 20 (POST _search), reads the 20 hits with
 * their sources, reads one document by id (GET _doc) and indexes one
 * (PUT _doc). The connection answers from memory with the JSON a cluster
 * sends, so the lane counts the client: checking the names, encoding each
 * body, decoding each answer and reading it into results. A run whose
 * totals differ from the expected ones fails.
 */

namespace KaririCode\NoSql\Tools\Quality;

use KaririCode\NoSql\Contract\Search\SearchConnection;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResponse;

require dirname(__DIR__, 2) . '/vendor/autoload.php';

// The cycle collector runs when its root buffer fills, at sizes unrelated to
// the requests, and would move a count from one run to the next (§13.4).
gc_disable();

const LANE_REQUESTS = 100;
const PAGE = 20;

/** A cluster that answers from memory, with the bodies Elasticsearch sends. */
final class MemoryCluster implements SearchConnection
{
    public int $requests = 0;

    private string $search;

    private string $document;

    private string $indexed;

    public function __construct()
    {
        $hits = [];

        for ($i = 1; $i <= PAGE; ++$i) {
            $hits[] = [
                '_index' => 'orders',
                '_id' => (string) $i,
                '_score' => null,
                '_source' => ['number' => 1000 + $i, 'customer' => 'customer-' . $i, 'status' => 'paid', 'total' => 125.5 + $i, 'items' => 3, 'placedAt' => '2026-12-18T10:00:00Z'],
                'sort' => [1_766_000_000_000 - $i],
            ];
        }

        $this->search = json_encode(['took' => 7, 'timed_out' => false, '_shards' => ['total' => 1, 'successful' => 1, 'skipped' => 0, 'failed' => 0], 'hits' => ['total' => ['value' => 1340, 'relation' => 'eq'], 'max_score' => null, 'hits' => $hits]], JSON_THROW_ON_ERROR);
        $this->document = json_encode(['_index' => 'orders', '_id' => '7', '_version' => 3, '_seq_no' => 41, '_primary_term' => 1, 'found' => true, '_source' => ['number' => 1007, 'customer' => 'customer-7', 'status' => 'paid', 'total' => 132.5]], JSON_THROW_ON_ERROR);
        $this->indexed = json_encode(['_index' => 'orders', '_id' => '9001', '_version' => 1, 'result' => 'created', '_shards' => ['total' => 2, 'successful' => 1, 'failed' => 0], '_seq_no' => 42, '_primary_term' => 1], JSON_THROW_ON_ERROR);
    }

    public function connect(): void {}

    public function disconnect(): void {}

    public function isConnected(): bool
    {
        return true;
    }

    public function ping(): bool
    {
        return true;
    }

    public function send(SearchRequest $request): SearchResponse
    {
        ++$this->requests;

        return match ($request->operation) {
            'search' => new SearchResponse(200, $this->search),
            'get' => new SearchResponse(200, $this->document),
            default => new SearchResponse(201, $this->indexed),
        };
    }
}

$passes = max(1, (int) ($argv[1] ?? 1));
$cluster = new MemoryCluster();
$client = new RestSearchClient($cluster);
$query = [
    'query' => ['bool' => ['filter' => [['term' => ['status' => 'paid']], ['range' => ['placedAt' => ['gte' => 'now-30d/d']]]], 'must' => [['match' => ['customer' => 'customer']]]]],
    'sort' => [['placedAt' => 'desc']],
    'size' => PAGE,
    'from' => 0,
];
$hits = 0;
$found = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    $cluster->requests = 0;
    $hits = 0;
    $found = 0;

    for ($request = 0; $request < LANE_REQUESTS; ++$request) {
        $hits += count($client->search('orders', $query)->hits);
        $found += $client->get('orders', '7') === null ? 0 : 1;
        $client->index('orders', ['number' => 9000 + $request, 'customer' => 'customer-' . $request, 'status' => 'new', 'total' => 10.0], (string) (9000 + $request));
    }
}

if ($cluster->requests !== LANE_REQUESTS * 3 || $hits !== LANE_REQUESTS * PAGE || $found !== LANE_REQUESTS) {
    fwrite(STDERR, "nosql-search: {$cluster->requests} requests, {$hits} hits, {$found} documents\n");

    exit(1);
}
