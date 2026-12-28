<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Integration\Core\Search;

use KaririCode\NoSql\Core\Connection\ConnectionRegistry;
use KaririCode\NoSql\Core\Driver\Search\HttpSearchConnection;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Enum\WriteResult;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\Tests\Support\RecordingDispatcher;
use KaririCode\NoSql\ValueObject\AliasAction;
use KaririCode\NoSql\ValueObject\SearchBulkAction;
use KaririCode\NoSql\ValueObject\SearchConnectionParams;
use KaririCode\NoSql\ValueObject\SearchHit;
use KaririCode\NoSql\ValueObject\StoredDocument;
use KaririCode\NoSql\ValueObject\WriteOptions;
use KaririCode\ServiceClient\Contract\Transport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The Search family against a real server, the same tests for each one:
 * the subclass names the server's URL (an environment variable) and the
 * PSR-18 client to reach it with. Without the variable the tests are
 * skipped, so the other suites need no server. Every index, alias and
 * template a test makes has a name of its own and is removed afterwards.
 */
abstract class SearchTestCase extends TestCase
{
    protected RestSearchClient $search;

    protected HttpSearchConnection $connection;

    protected RecordingDispatcher $events;

    /** @var list<string> */
    private array $indexes = [];

    /** @var list<string> */
    private array $templates = [];

    /** The environment variable that holds the server's URL. */
    abstract protected static function urlVariable(): string;

    /** The service-client transport the suite sends through. */
    abstract protected static function transport(): Transport;

    #[\Override]
    protected function setUp(): void
    {
        if (static::url() === '') {
            self::markTestSkipped(static::urlVariable() . ' names no server.');
        }

        $this->connection = self::connectTo(static::url());
        $this->events = new RecordingDispatcher();
        $this->search = new RestSearchClient($this->connection, $this->events);
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (static::url() === '') {
            return;
        }

        $cleaner = new RestSearchClient(self::connectTo(static::url()));

        foreach ($this->templates as $template) {
            $cleaner->deleteIndexTemplate($template);
        }

        foreach ($this->indexes as $index) {
            if ($cleaner->indexExists($index)) {
                $cleaner->deleteIndex($index);
            }
        }
    }

    // ── Documents ────────────────────────────────────────────────────────

    #[Test]
    public function aDocumentGoesInAndComesBackWithItsVersion(): void
    {
        $index = $this->index();

        self::assertSame('1042', $this->search->index($index, ['number' => 1042, 'total' => 99.9, 'tags' => ['a', 'b']], '1042'));
        $generated = $this->search->index($index, ['number' => 1043]);
        $document = $this->search->get($index, '1042');

        self::assertNotNull($document);
        self::assertSame([$index, '1042', ['number' => 1042, 'total' => 99.9, 'tags' => ['a', 'b']], 1, 1], [$document->index, $document->id, $document->source, $document->version, $document->primaryTerm]);
        self::assertSame(['number' => 1043], $this->search->get($index, $generated)?->source);
        self::assertNull($this->search->get($index, 'missing'));
        self::assertTrue($this->search->exists($index, '1042'));
        self::assertFalse($this->search->exists($index, 'missing'));
        self::assertFalse($this->search->exists($this->fresh(), '1042'));
    }

    #[Test]
    public function idsThatNeedEncodingReachTheirDocument(): void
    {
        $index = $this->index();

        foreach (['a/b', 'c d', 'e?f', 'g#h', 'ç%', '.dot'] as $id) {
            $this->search->index($index, ['id' => $id], $id);
            self::assertSame(['id' => $id], $this->search->get($index, $id)?->source, $id);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMissingIndexIsReportedAsSuch(): void
    {
        $missing = $this->fresh();

        foreach ([
            fn(): mixed => $this->search->get($missing, '1'),
            fn(): mixed => $this->search->search($missing),
            fn(): mixed => $this->search->count($missing),
            fn(): mixed => $this->search->mapping($missing),
            function () use ($missing): void {
                $this->search->deleteIndex($missing);
            },
        ] as $operation) {
            try {
                $operation();
                self::fail('A missing index was not reported.');
            } catch (IndexNotFoundException $error) {
                self::assertStringEndsWith('failed: the index or alias does not exist.', $error->getMessage());
            }
        }

        self::assertFalse($this->search->indexExists($missing), 'no read created the index');
    }

    #[Test]
    #[Group('fail-closed')]
    public function createRefusesAnIdThatExists(): void
    {
        $index = $this->index();
        $this->search->create($index, '1', ['n' => 1]);

        $this->expectException(VersionConflictException::class);
        $this->expectExceptionMessage('[NS_6301] create failed: the document already exists or changed since it was read.');

        $this->search->create($index, '1', ['n' => 2]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConditionalWriteFailsWhenTheDocumentChanged(): void
    {
        $index = $this->index();
        $this->search->index($index, ['n' => 1], '1');
        $read = $this->stored($index, '1');
        $this->search->index($index, ['n' => 2], '1');

        try {
            $this->search->index($index, ['n' => 3], '1', new WriteOptions(ifSeqNo: $read->seqNo, ifPrimaryTerm: $read->primaryTerm));
            self::fail('A stale write went through.');
        } catch (VersionConflictException) {
            self::assertSame(['n' => 2], $this->search->get($index, '1')?->source);
        }

        $current = $this->stored($index, '1');
        self::assertTrue($this->search->delete($index, '1', new WriteOptions(ifSeqNo: $current->seqNo, ifPrimaryTerm: $current->primaryTerm)));
    }

    #[Test]
    public function anUpdateMergesItsChangesAndSaysWhatItDid(): void
    {
        $index = $this->index();
        $this->search->index($index, ['status' => 'open', 'total' => 10], '1');

        self::assertSame(WriteResult::Updated, $this->search->update($index, '1', ['status' => 'paid']));
        self::assertSame(WriteResult::Noop, $this->search->update($index, '1', ['status' => 'paid']));
        self::assertSame(WriteResult::NotFound, $this->search->update($index, '2', ['status' => 'paid']));
        self::assertSame(WriteResult::Created, $this->search->update($index, '3', ['status' => 'new'], new WriteOptions(docAsUpsert: true)));
        self::assertSame(['status' => 'paid', 'total' => 10], $this->search->get($index, '1')?->source);
        self::assertSame(['status' => 'new'], $this->search->get($index, '3')?->source);
    }

    #[Test]
    public function aDeleteSaysWhetherTheDocumentWasThere(): void
    {
        $index = $this->index();
        $this->search->index($index, ['n' => 1], '1');

        self::assertTrue($this->search->delete($index, '1'));
        self::assertFalse($this->search->delete($index, '1'));
        self::assertNull($this->search->get($index, '1'));
    }

    #[Test]
    public function mgetAnswersEveryIdInOrder(): void
    {
        $index = $this->index();
        $this->search->index($index, ['n' => 1], 'a');
        $this->search->index($index, ['n' => 2], 'b');

        $documents = $this->search->mget($index, ['b', 'missing', 'a']);

        self::assertSame(['b', 'missing', 'a'], array_keys($documents));
        self::assertSame([['n' => 2], null, ['n' => 1]], [$documents['b']?->source, $documents['missing'], $documents['a']?->source]);
    }

    // ── Bulk ─────────────────────────────────────────────────────────────

    #[Test]
    public function aBulkRequestRunsEveryKindAndCountsThem(): void
    {
        $index = $this->index();
        $this->search->index($index, ['n' => 0], 'old');

        $result = $this->search->bulk([
            SearchBulkAction::index($index, ['n' => 1]),
            SearchBulkAction::create($index, 'c', ['n' => 2]),
            SearchBulkAction::update($index, 'old', ['n' => 3]),
            SearchBulkAction::update($index, 'up', ['n' => 4], upsert: true),
            SearchBulkAction::delete($index, 'c'),
            SearchBulkAction::delete($index, 'never'),
        ], Refresh::WaitFor);

        self::assertSame([3, 1, 1, 1, 0, 0], [$result->created, $result->updated, $result->deleted, $result->notFound, $result->noop, $result->failed]);
        self::assertSame(['c', 'old', 'up', 'c', 'never'], array_slice($result->ids, 1));
        self::assertSame(3, $this->search->count($index));
        self::assertSame(['n' => 1], $this->search->get($index, $result->ids[0])?->source);
    }

    #[Test]
    #[Group('fail-closed')]
    public function failedActionsOfABulkRequestAreReportedByPosition(): void
    {
        $index = $this->index();
        $this->search->index($index, ['n' => 1], 'taken');

        try {
            $this->search->bulk([SearchBulkAction::index($index, ['n' => 2], 'a'), SearchBulkAction::create($index, 'taken', ['n' => 3]), SearchBulkAction::index($index, ['n' => 4], 'b')], Refresh::WaitFor);
            self::fail('The failed action was not reported.');
        } catch (SearchBulkFailedException $error) {
            self::assertSame([1 => 'version_conflict_engine_exception'], $error->failures);
            self::assertSame([2, 1, ['a', 'taken', 'b']], [$error->result?->created, $error->result?->failed, $error->result?->ids]);
        }

        self::assertSame(3, $this->search->count($index));
        self::assertSame(['n' => 1], $this->search->get($index, 'taken')?->source);
    }

    // ── Searches ─────────────────────────────────────────────────────────

    #[Test]
    public function aSearchReturnsHitsTotalsScoresAndAggregations(): void
    {
        $index = $this->index(['properties' => ['status' => ['type' => 'keyword'], 'note' => ['type' => 'text'], 'n' => ['type' => 'integer']]]);
        $this->bulkOrders($index);

        $result = $this->search->search($index, [
            'query' => ['match' => ['note' => 'urgent']],
            'aggs' => ['by_status' => ['terms' => ['field' => 'status']]],
            'highlight' => ['fields' => ['note' => (object) []]],
        ]);

        self::assertSame([2, true], [$result->total, $result->totalIsExact]);
        self::assertNotNull($result->maxScore);
        self::assertSame(['1', '3'], self::sortedIds($result->hits));
        $first = array_values(array_filter($result->hits, static fn(SearchHit $hit): bool => $hit->id === '1'))[0];
        self::assertSame(['<em>urgent</em> order'], self::highlightOf($first));
        self::assertSame([['key' => 'open', 'doc_count' => 2]], self::buckets($result->aggregations));
        self::assertGreaterThanOrEqual(0, $result->tookMs);
    }

    #[Test]
    public function sortedPagesFollowEachOtherWithSearchAfter(): void
    {
        $index = $this->index(['properties' => ['n' => ['type' => 'integer']]]);
        $this->bulkOrders($index);

        $first = $this->search->search($index, ['sort' => [['n' => 'asc']], 'size' => 2]);
        $second = $this->search->search($index, ['sort' => [['n' => 'asc']], 'size' => 2, 'search_after' => $first->hits[1]->sort]);

        self::assertSame(['1', '2'], array_map(static fn(SearchHit $hit): string => $hit->id, $first->hits));
        self::assertSame(['3', '4'], array_map(static fn(SearchHit $hit): string => $hit->id, $second->hits));
        self::assertNull($first->hits[0]->score);
        self::assertSame([1], $first->hits[0]->sort);
    }

    #[Test]
    public function aScanReadsEveryPageAndFreesItsScroll(): void
    {
        $index = $this->index();
        $this->search->bulk(array_map(static fn(int $n): SearchBulkAction => SearchBulkAction::index($index, ['n' => $n], (string) $n), range(1, 25)), Refresh::WaitFor);

        $ids = array_map(static fn(SearchHit $hit): string => $hit->id, iterator_to_array($this->search->scan($index, ['query' => ['range' => ['n' => ['gte' => 3]]]], pageSize: 10), false));
        sort($ids, SORT_NUMERIC);

        self::assertSame(array_map(strval(...), range(3, 25)), $ids);
        self::assertSame(0, $this->openScrolls());

        foreach ($this->search->scan($index, [], pageSize: 5) as $hit) {
            self::assertNotSame('', $hit->id);

            break;
        }

        self::assertSame(0, $this->openScrolls());
        self::assertContains('clearScroll', $this->executed());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aScanWhoseShardGoesAwayBetweenTwoPagesFails(): void
    {
        $kept = $this->index();
        $lost = $this->index();
        $this->bulkOrders($kept);
        $this->bulkOrders($lost);
        $hits = 0;

        try {
            foreach ($this->search->scan([$kept, $lost], [], pageSize: 2) as $hit) {
                self::assertNotSame('', $hit->id);

                if (++$hits === 1) {
                    $this->search->deleteIndex($lost);
                }
            }

            self::fail("The scan gave {$hits} of 8 hits and ended.");
        } catch (SearchRequestFailedException $error) {
            self::assertSame([2, 200, 'search_context_missing_exception'], [$hits, $error->serverCode, $error->errorType]);
        }

        self::assertSame(0, $this->openScrolls());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCountOverAShardThatNoNodeHoldsFails(): void
    {
        $index = $this->index();
        $this->bulkOrders($index);
        $away = $this->fresh();
        $this->indexes[] = $away;
        $this->search->request('PUT', '/' . $away, ['wait_for_active_shards' => '0'], ['settings' => ['number_of_shards' => 1, 'number_of_replicas' => 0, 'index.routing.allocation.require._name' => 'nobody']]);

        try {
            $count = $this->search->count([$index, $away]);
            self::fail("The count was {$count}, without the shard that is away.");
        } catch (SearchRequestFailedException $error) {
            self::assertSame(200, $error->serverCode);
            self::assertStringContainsString('count failed: not every shard answered', $error->getMessage());
        }
    }

    #[Test]
    public function countsAndDeletesByQuery(): void
    {
        $index = $this->index(['properties' => ['status' => ['type' => 'keyword']]]);
        $this->bulkOrders($index);

        self::assertSame(4, $this->search->count($index));
        self::assertSame(2, $this->search->count([$index], ['term' => ['status' => 'open']]));
        self::assertSame(2, $this->search->deleteByQuery($index, ['term' => ['status' => 'open']], refresh: true));
        self::assertSame(2, $this->search->count($index));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aQueryTheServerCannotParseCarriesItsStatusAndType(): void
    {
        $index = $this->index();

        try {
            $this->search->search($index, ['query' => ['no_such_query' => (object) []]]);
            self::fail('The bad query was accepted.');
        } catch (SearchRequestFailedException $error) {
            self::assertSame([400, 'parsing_exception'], [$error->serverCode, $error->errorType]);
            self::assertSame('[NS_6300] search failed: the server answered 400 (parsing_exception).', $error->getMessage());
            self::assertStringContainsString('no_such_query', $error->reply);
        }
    }

    #[Test]
    public function aWriteIsSeenAfterARefresh(): void
    {
        $index = $this->index();

        $this->search->index($index, ['n' => 1], '1');
        $this->search->refresh($index);
        self::assertSame(1, $this->search->count($index));

        $this->search->index($index, ['n' => 2], '2', new WriteOptions(refresh: Refresh::WaitFor));
        self::assertSame(2, $this->search->count($index));
    }

    // ── Indexes ──────────────────────────────────────────────────────────

    #[Test]
    public function indexesAreCreatedMappedAndDeleted(): void
    {
        $index = $this->fresh();
        $this->indexes[] = $index;

        $this->search->createIndex($index, ['number_of_shards' => 1, 'number_of_replicas' => 0], ['properties' => ['n' => ['type' => 'integer']]]);
        $this->search->putMapping($index, ['properties' => ['tag' => ['type' => 'keyword']]]);

        self::assertTrue($this->search->indexExists($index));
        self::assertSame(['properties' => ['n' => ['type' => 'integer'], 'tag' => ['type' => 'keyword']]], $this->search->mapping($index));

        try {
            $this->search->createIndex($index);
            self::fail('The index was created twice.');
        } catch (SearchRequestFailedException $error) {
            self::assertSame([400, 'resource_already_exists_exception'], [$error->serverCode, $error->errorType]);
        }

        $this->search->deleteIndex($index);
        self::assertFalse($this->search->indexExists($index));
    }

    #[Test]
    public function aliasesMoveAtOnceAndResolve(): void
    {
        $old = $this->index();
        $new = $this->index();
        $alias = $this->fresh();
        $this->search->index($old, ['v' => 1], '1', new WriteOptions(refresh: Refresh::WaitFor));
        $this->search->index($new, ['v' => 2], '1', new WriteOptions(refresh: Refresh::WaitFor));

        $this->search->updateAliases([AliasAction::add($old, $alias)]);
        self::assertSame([$old], $this->search->resolveAlias($alias));
        self::assertSame(['v' => 1], $this->search->search($alias)->hits[0]->source);

        $this->search->updateAliases([AliasAction::remove($old, $alias), AliasAction::add($new, $alias)]);
        self::assertSame([$new], $this->search->resolveAlias($alias));
        self::assertSame($new, $this->search->search($alias)->hits[0]->index);
        self::assertSame([], $this->search->resolveAlias($this->fresh()));
    }

    #[Test]
    public function anIndexTemplateShapesTheIndexesItMatches(): void
    {
        $template = $this->fresh();
        $this->templates[] = $template;
        $index = $template . '-1';
        $this->indexes[] = $index;

        $this->search->putIndexTemplate($template, ['index_patterns' => [$template . '-*'], 'template' => ['settings' => ['number_of_shards' => 2, 'number_of_replicas' => 0], 'mappings' => ['properties' => ['day' => ['type' => 'date']]]]]);
        $this->search->createIndex($index);

        self::assertSame(['properties' => ['day' => ['type' => 'date']]], $this->search->mapping($index));
        $settings = $this->search->request('GET', '/' . $index . '/_settings', ['filter_path' => '*.settings.index.number_of_shards']);
        self::assertSame([$index => ['settings' => ['index' => ['number_of_shards' => '2']]]], $settings);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPatternNeverDeletesIndexes(): void
    {
        $index = $this->index();

        foreach (['*', '%2a'] as $wildcard) {
            try {
                $this->search->deleteIndex(substr($index, 0, 12) . $wildcard);
                self::fail('A pattern reached deleteIndex.');
            } catch (ArgumentException) {
                self::assertTrue($this->search->indexExists($index));
            }
        }
    }

    #[Test]
    public function anyApiIsReachedThroughRequest(): void
    {
        $health = $this->search->request('GET', '/_cluster/health', ['timeout' => '5s']);

        self::assertContains($health['status'] ?? null, ['green', 'yellow']);
    }

    // ── Connections ──────────────────────────────────────────────────────

    #[Test]
    public function theConnectionOpensAndAnswersPings(): void
    {
        self::assertFalse($this->connection->isConnected());
        $this->connection->connect();

        self::assertTrue($this->connection->isConnected());
        self::assertTrue($this->connection->ping());
        self::assertSame(['search' => true], (new ConnectionRegistry(['search' => $this->connection]))->healthCheck());
        self::assertSame($this->connection, (new ConnectionRegistry(['search' => $this->connection]))->search('search'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aHostThatDoesNotAnswerFailsOrPassesTheReadOn(): void
    {
        $down = new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:9']), static::transport());
        $failover = self::failover();

        self::assertFalse($down->ping());

        try {
            $down->connect();
            self::fail('A host that does not answer opened.');
        } catch (ConnectionException $error) {
            self::assertSame('[NS_6200] Could not connect to the search cluster at "http://127.0.0.1:9".', $error->getMessage());
        }

        self::assertIsArray($failover->request('GET', '/'));
        $index = $this->index();
        $this->search->index($index, ['n' => 1], '1', new WriteOptions(refresh: Refresh::WaitFor));
        self::assertSame(1, self::failover()->search($index)->total);

        try {
            self::failover()->index($index, ['n' => 2], '2');
            self::fail('A write passed to another host.');
        } catch (ConnectionException $error) {
            self::assertSame('[NS_6201] The connection to the search cluster broke while index ran; the server may or may not have run it.', $error->getMessage());
        }
    }

    #[Test]
    public function eachOperationReportsOneEventWithItsName(): void
    {
        $index = $this->index();
        $this->search->index($index, ['n' => 1], '1');

        try {
            $this->search->get($this->fresh(), '1');
        } catch (NoSqlException) {
            // reported by its event
        }

        $names = array_map(static fn(object $event): string => $event::class . ':' . ($event instanceof CommandExecuted || $event instanceof CommandFailed ? $event->command : ''), $this->events->events);
        self::assertSame([CommandExecuted::class . ':createIndex', CommandExecuted::class . ':index', CommandFailed::class . ':get'], $names);
    }

    // ── Helpers ──────────────────────────────────────────────────────────

    protected static function url(): string
    {
        $url = getenv(static::urlVariable());

        return is_string($url) ? $url : '';
    }

    private static function connectTo(string $url): HttpSearchConnection
    {
        return new HttpSearchConnection(new SearchConnectionParams(hosts: [$url]), static::transport());
    }

    /** A client whose first host does not answer and whose second is the server. */
    private static function failover(): RestSearchClient
    {
        return new RestSearchClient(new HttpSearchConnection(new SearchConnectionParams(hosts: ['http://127.0.0.1:9', static::url()]), static::transport()));
    }

    private function fresh(): string
    {
        return 'kc-nosql-it-' . bin2hex(random_bytes(6));
    }

    /**
     * A new index of one shard and no replica, removed after the test.
     *
     * @param array<string, mixed> $mappings
     */
    private function index(array $mappings = []): string
    {
        $index = $this->fresh();
        $this->indexes[] = $index;
        $this->search->createIndex($index, ['number_of_shards' => 1, 'number_of_replicas' => 0], $mappings);

        return $index;
    }

    private function stored(string $index, string $id): StoredDocument
    {
        $document = $this->search->get($index, $id);
        self::assertNotNull($document, $id . ' is not stored.');

        return $document;
    }

    private function bulkOrders(string $index): void
    {
        $this->search->bulk([
            SearchBulkAction::index($index, ['n' => 1, 'status' => 'open', 'note' => 'urgent order'], '1'),
            SearchBulkAction::index($index, ['n' => 2, 'status' => 'paid', 'note' => 'calm order'], '2'),
            SearchBulkAction::index($index, ['n' => 3, 'status' => 'open', 'note' => 'urgent and late'], '3'),
            SearchBulkAction::index($index, ['n' => 4, 'status' => 'paid', 'note' => 'calm and done'], '4'),
        ], Refresh::WaitFor);
    }

    /** The scroll contexts open on the nodes. */
    private function openScrolls(): int
    {
        $stats = $this->search->request('GET', '/_nodes/stats/indices/search', ['filter_path' => 'nodes.*.indices.search.scroll_current']);
        $nodes = isset($stats['nodes']) && is_array($stats['nodes']) ? $stats['nodes'] : [];

        return array_sum(array_map(static fn(mixed $node): int => is_array($node) && is_array($node['indices'] ?? null) && is_array($node['indices']['search'] ?? null) && is_int($node['indices']['search']['scroll_current'] ?? null) ? $node['indices']['search']['scroll_current'] : 0, $nodes));
    }

    /** @return list<string> */
    private function executed(): array
    {
        return array_values(array_map(static fn(CommandExecuted $event): string => $event->command, array_filter($this->events->events, static fn(object $event): bool => $event instanceof CommandExecuted)));
    }

    /**
     * @param list<SearchHit> $hits
     *
     * @return list<string>
     */
    private static function sortedIds(array $hits): array
    {
        $ids = array_map(static fn(SearchHit $hit): string => $hit->id, $hits);
        sort($ids);

        return $ids;
    }

    /** @return list<mixed> */
    private static function highlightOf(SearchHit $hit): array
    {
        return isset($hit->highlight['note']) && is_array($hit->highlight['note']) ? array_values($hit->highlight['note']) : [];
    }

    /**
     * @param array<array-key, mixed> $aggregations
     *
     * @return list<mixed>
     */
    private static function buckets(array $aggregations): array
    {
        $terms = isset($aggregations['by_status']) && is_array($aggregations['by_status']) ? $aggregations['by_status'] : [];

        return isset($terms['buckets']) && is_array($terms['buckets']) ? array_values(array_filter($terms['buckets'], static fn(mixed $bucket): bool => is_array($bucket) && ($bucket['key'] ?? null) === 'open')) : [];
    }
}
