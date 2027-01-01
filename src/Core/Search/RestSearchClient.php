<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Search;

use Generator;
use KaririCode\NoSql\Contract\Search\SearchClient;
use KaririCode\NoSql\Contract\Search\SearchConnection;
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Enum\WriteResult;
use KaririCode\NoSql\Exception\InvalidSearchArgumentException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\SearchTimedOutException;
use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;
use KaririCode\NoSql\ValueObject\AliasAction;
use KaririCode\NoSql\ValueObject\SearchBulkAction;
use KaririCode\NoSql\ValueObject\SearchBulkResult;
use KaririCode\NoSql\ValueObject\SearchHit;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResult;
use KaririCode\NoSql\ValueObject\StoredDocument;
use KaririCode\NoSql\ValueObject\WriteOptions;
use Psr\EventDispatcher\EventDispatcherInterface;
use stdClass;

// ── Search: RestSearchClient ─────────────────────────────────────────
// The REST APIs of Elasticsearch and OpenSearch, typed and coded.
// ─────────────────────────────────────────────────────────────────────

/**
 * Indexes, reads and searches the documents of an Elasticsearch or
 * OpenSearch cluster. Each operation checks its names, builds the
 * HTTP request of the API it mirrors, sends it through the connection,
 * reads the answer by type and reports one event (ADR-020). Both servers
 * answer these APIs the same way, so one client serves both; the
 * connection only carries requests (ADR-021). Searches send
 * `allow_partial_search_results=false`, so a failed shard fails the
 * search instead of dropping its hits, and a search that passed the
 * `timeout` of its body throws instead of returning part of them. That
 * parameter reaches neither the later pages of a scan nor a count: their
 * answers are checked for the shards that took part.
 *
 * Preconditions: see SearchClient.
 *
 * Thread-safety: immutable; one operation at a time per connection.
 *
 * Side effects: network I/O; writes change the cluster; dispatches one
 * PSR-14 event per operation when a dispatcher is set.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\Search\SearchConnection;
 * use KaririCode\NoSql\Core\Search\RestSearchClient;
 * use KaririCode\NoSql\ValueObject\SearchRequest;
 * use KaririCode\NoSql\ValueObject\SearchResponse;
 *
 * // stands in for the cluster: it answers as Elasticsearch would
 * $cluster = new class implements SearchConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function send(SearchRequest $request): SearchResponse
 *     {
 *         return new SearchResponse(200, '{"_id":"1042","result":"created","found":true,"_index":"orders","_sour'
 *             . 'ce":{"status":"open"},"_version":1,"_seq_no":0,"_primary_term":1}');
 *     }
 * };
 * $search = new RestSearchClient($cluster);
 *
 * $search->index('orders', ['number' => 1042, 'status' => 'open'], '1042');
 * $order = $search->get('orders', '1042');
 *
 * assert($order?->source === ['status' => 'open']);
 * ```
 *
 * References: ADR-002; ADR-020; ADR-021; Elasticsearch REST APIs.
 *
 * @api
 */
final readonly class RestSearchClient implements SearchClient
{
    private const string KEEP_ALIVE = '1m';

    private Operations $operations;

    public function __construct(
        private SearchConnection $connection,
        ?EventDispatcherInterface $events = null,
    ) {
        $this->operations = new Operations($events);
    }

    // ── Documents ────────────────────────────────────────────────────────

    #[\Override]
    public function index(string $index, array $document, ?string $id = null, ?WriteOptions $options = null): string
    {
        $path = self::document(command: 'index', index: $index, api: '_doc', id: $id);
        $request = new SearchRequest(
            method: $id === null ? 'POST' : 'PUT',
            path: $path,
            query: self::writeQuery(command: 'index', options: $options, conditional: true),
            body: Json::object('index', $document),
            operation: 'index',
        );

        return $this->operations->run('index', fn(): string => $this->exchange($request)->string('_id'));
    }

    #[\Override]
    public function create(string $index, string $id, array $document, ?WriteOptions $options = null): void
    {
        $request = new SearchRequest(
            method: 'PUT',
            path: self::document(command: 'create', index: $index, api: '_create', id: $id),
            query: self::writeQuery(command: 'create', options: $options, conditional: false),
            body: Json::object('create', $document),
            operation: 'create',
        );

        $this->operations->run('create', fn(): Reply => $this->exchange($request));
    }

    #[\Override]
    public function get(string $index, string $id): ?StoredDocument
    {
        $request = new SearchRequest(method: 'GET', path: self::document(command: 'get', index: $index, api: '_doc', id: $id), operation: 'get');

        return $this->operations->run('get', function () use ($request): ?StoredDocument {
            $reply = $this->exchange($request, [404 => ['']]);

            return $reply->bool('found') ? self::stored($reply) : null;
        });
    }

    #[\Override]
    public function exists(string $index, string $id): bool
    {
        $request = new SearchRequest(method: 'HEAD', path: self::document(command: 'exists', index: $index, api: '_doc', id: $id), operation: 'exists');

        return $this->operations->run('exists', fn(): bool => $this->exchange($request, [404 => ['']])->status === 200);
    }

    #[\Override]
    public function mget(string $index, array $ids): array
    {
        $path = '/' . Names::index('mget', $index) . '/_mget';

        if ($ids === [] || !array_is_list($ids) || array_filter($ids, is_string(...)) !== $ids) {
            throw InvalidSearchArgumentException::noIds();
        }

        array_map(static fn(string $id): string => Names::id('mget', $id), $ids);
        $request = new SearchRequest(method: 'POST', path: $path, body: Json::object('mget', ['ids' => $ids]), operation: 'mget', safe: true);

        return $this->operations->run('mget', function () use ($request): array {
            $documents = [];

            foreach ($this->exchange($request)->replies('docs') as $doc) {
                $documents[$doc->string('_id')] = $doc->bool('found') ? self::stored($doc) : null;
            }

            return $documents;
        });
    }

    #[\Override]
    public function update(string $index, string $id, array $changes, ?WriteOptions $options = null): WriteResult
    {
        $body = ['doc' => self::changes('update', $changes)];

        if ($options !== null && $options->docAsUpsert) {
            $body['doc_as_upsert'] = true;
        }

        $request = new SearchRequest(
            method: 'POST',
            path: self::document(command: 'update', index: $index, api: '_update', id: $id),
            query: self::writeQuery(command: 'update', options: $options, conditional: true),
            body: Json::object('update', $body),
            operation: 'update',
        );

        return $this->operations->run('update', function () use ($request): WriteResult {
            $reply = $this->exchange($request, [404 => ['document_missing_exception']]);

            return $reply->status === 404 ? WriteResult::NotFound : self::written('update', $reply);
        });
    }

    #[\Override]
    public function delete(string $index, string $id, ?WriteOptions $options = null): bool
    {
        $request = new SearchRequest(
            method: 'DELETE',
            path: self::document(command: 'delete', index: $index, api: '_doc', id: $id),
            query: self::writeQuery(command: 'delete', options: $options, conditional: true),
            operation: 'delete',
        );

        return $this->operations->run('delete', fn(): bool => self::written('delete', $this->exchange($request, [404 => ['']])) === WriteResult::Deleted);
    }

    #[\Override]
    public function bulk(array $actions, Refresh $refresh = Refresh::No): SearchBulkResult
    {
        if ($actions === [] || !array_is_list($actions)) {
            throw InvalidSearchArgumentException::noBulkActions();
        }

        $request = new SearchRequest(
            method: 'POST',
            path: '/_bulk',
            query: $refresh === Refresh::No ? [] : ['refresh' => $refresh->value],
            body: implode('', array_map(self::bulkLines(...), $actions)),
            contentType: SearchRequest::NDJSON,
            operation: 'bulk',
        );

        return $this->operations->run('bulk', function () use ($request): SearchBulkResult {
            [$result, $failures] = Tally::of($this->exchange($request));

            return $failures === [] ? $result : throw SearchBulkFailedException::forFailures($result, $failures);
        });
    }

    // ── Searches ─────────────────────────────────────────────────────────

    #[\Override]
    public function search(string|array $target, array $body = []): SearchResult
    {
        $request = new SearchRequest(
            method: 'POST',
            path: '/' . Names::target('search', $target) . '/_search',
            query: ['allow_partial_search_results' => 'false'],
            body: Json::object('search', $body),
            operation: 'search',
            safe: true,
        );

        return $this->operations->run('search', fn(): SearchResult => self::result('search', $this->exchange($request)));
    }

    #[\Override]
    public function scan(string|array $target, array $body = [], int $pageSize = 1000): iterable
    {
        $path = '/' . Names::target('scan', $target) . '/_search';

        if ($body !== [] && array_is_list($body)) {
            throw InvalidSearchArgumentException::bodyNotAnObject('scan');
        }

        if ($pageSize < 1 || $pageSize > 10_000 || array_key_exists('size', $body) || array_key_exists('from', $body)) {
            throw InvalidSearchArgumentException::pageSize();
        }

        $first = new SearchRequest(
            method: 'POST',
            path: $path,
            query: ['scroll' => self::KEEP_ALIVE, 'allow_partial_search_results' => 'false'],
            body: Json::object('scan', ['size' => $pageSize] + $body + ['sort' => ['_doc']]),
            operation: 'scan',
            safe: true,
        );

        return $this->pages($first);
    }

    #[\Override]
    public function count(string|array $target, array $query = []): int
    {
        $request = new SearchRequest(
            method: 'POST',
            path: '/' . Names::target('count', $target) . '/_count',
            body: Json::object('count', $query === [] ? [] : ['query' => $query]),
            operation: 'count',
            safe: true,
        );

        return $this->operations->run('count', fn(): int => self::complete('count', $this->exchange($request))->int('count'));
    }

    #[\Override]
    public function deleteByQuery(string $index, array $query, bool $refresh = false): int
    {
        $path = '/' . Names::index('deleteByQuery', $index) . '/_delete_by_query';

        if ($query === []) {
            throw InvalidSearchArgumentException::emptyQuery();
        }

        $request = new SearchRequest(
            method: 'POST',
            path: $path,
            query: ['conflicts' => 'abort', 'refresh' => $refresh ? 'true' : 'false'],
            body: Json::object('deleteByQuery', ['query' => $query]),
            operation: 'deleteByQuery',
        );

        return $this->operations->run('deleteByQuery', fn(): int => self::deleted($this->exchange($request)));
    }

    // ── Indexes ──────────────────────────────────────────────────────────

    #[\Override]
    public function createIndex(string $index, array $settings = [], array $mappings = []): void
    {
        $body = array_filter(['settings' => $settings, 'mappings' => $mappings], static fn(array $part): bool => $part !== []);
        $request = new SearchRequest(method: 'PUT', path: '/' . Names::index('createIndex', $index), body: Json::object('createIndex', $body), operation: 'createIndex');

        $this->operations->run('createIndex', fn(): Reply => $this->exchange($request));
    }

    #[\Override]
    public function deleteIndex(string $index): void
    {
        $request = new SearchRequest(method: 'DELETE', path: '/' . Names::index('deleteIndex', $index), operation: 'deleteIndex');

        $this->operations->run('deleteIndex', fn(): Reply => $this->exchange($request));
    }

    #[\Override]
    public function indexExists(string $index): bool
    {
        $request = new SearchRequest(method: 'HEAD', path: '/' . Names::index('indexExists', $index), operation: 'indexExists');

        return $this->operations->run('indexExists', fn(): bool => $this->exchange($request, [404 => ['']])->status === 200);
    }

    #[\Override]
    public function refresh(string|array $target): void
    {
        $request = new SearchRequest(method: 'POST', path: '/' . Names::target('refresh', $target) . '/_refresh', operation: 'refresh');

        $this->operations->run('refresh', fn(): Reply => self::unfailed('refresh', $this->exchange($request)));
    }

    #[\Override]
    public function putMapping(string $index, array $mappings): void
    {
        $path = '/' . Names::index('putMapping', $index) . '/_mapping';
        $request = new SearchRequest(method: 'PUT', path: $path, body: Json::object('putMapping', $mappings), operation: 'putMapping');

        $this->operations->run('putMapping', fn(): Reply => $this->exchange($request));
    }

    #[\Override]
    public function mapping(string $index): array
    {
        $request = new SearchRequest(method: 'GET', path: '/' . Names::index('mapping', $index) . '/_mapping', operation: 'mapping');

        return $this->operations->run('mapping', function () use ($request): array {
            $reply = $this->exchange($request);
            $indexes = array_values($reply->body);

            return count($indexes) === 1 && isset($indexes[0]) && is_array($indexes[0])
                ? $reply->reply((string) array_key_first($reply->body))->map('mappings')
                : throw UnexpectedSearchReplyException::forRequest(command: 'mapping', expected: ReplyShape::IndexMappings, reply: $indexes);
        });
    }

    #[\Override]
    public function updateAliases(array $actions): void
    {
        if ($actions === [] || !array_is_list($actions)) {
            throw InvalidSearchArgumentException::noAliasActions();
        }

        $request = new SearchRequest(
            method: 'POST',
            path: '/_aliases',
            body: Json::object('updateAliases', ['actions' => array_map(self::aliasAction(...), $actions)]),
            operation: 'updateAliases',
        );

        $this->operations->run('updateAliases', fn(): Reply => $this->exchange($request));
    }

    #[\Override]
    public function resolveAlias(string $alias): array
    {
        $request = new SearchRequest(method: 'GET', path: '/_alias/' . Names::index('resolveAlias', $alias), operation: 'resolveAlias');

        return $this->operations->run('resolveAlias', function () use ($request): array {
            $reply = $this->exchange($request, [404 => ['']]);
            $indexes = $reply->status === 404 ? [] : array_map(strval(...), array_keys($reply->body));
            sort($indexes);

            return $indexes;
        });
    }

    #[\Override]
    public function putIndexTemplate(string $name, array $template): void
    {
        $path = '/_index_template/' . Names::index('putIndexTemplate', $name);
        $request = new SearchRequest(method: 'PUT', path: $path, body: Json::object('putIndexTemplate', $template), operation: 'putIndexTemplate');

        $this->operations->run('putIndexTemplate', fn(): Reply => $this->exchange($request));
    }

    #[\Override]
    public function deleteIndexTemplate(string $name): void
    {
        $request = new SearchRequest(method: 'DELETE', path: '/_index_template/' . Names::index('deleteIndexTemplate', $name), operation: 'deleteIndexTemplate');

        $this->operations->run('deleteIndexTemplate', fn(): Reply => $this->exchange($request));
    }

    // ── Any other API ────────────────────────────────────────────────────

    #[\Override]
    public function request(string $method, string $path, array $query = [], ?array $body = null): array
    {
        if (array_filter($query, is_string(...)) !== $query) {
            throw InvalidSearchArgumentException::queryParameterNotString();
        }

        $request = new SearchRequest(method: $method, path: $path, query: $query, body: $body === null ? null : Json::object('request', $body));

        return $this->operations->run('request', fn(): array => $this->exchange($request)->body);
    }

    // ── Internals ────────────────────────────────────────────────────────

    /**
     * Sends the request and reads the answer: a 2xx answer, or one of
     * the statuses and error types the operation expects; anything else
     * is the coded failure of Failures.
     *
     * @param array<int, list<string>> $accepted status => the error types that come with it ('' for none)
     */
    private function exchange(SearchRequest $request, array $accepted = []): Reply
    {
        $response = $this->connection->send($request);
        $command = $request->operation;

        if ($response->status >= 200 && $response->status < 300) {
            return new Reply(command: $command, body: Json::answer($command, $response->body), status: $response->status);
        }

        $body = Json::error($response->body);

        return in_array(needle: Failures::type($body), haystack: $accepted[$response->status] ?? [], strict: true)
            ? new Reply(command: $command, body: $body, status: $response->status)
            : throw Failures::of(command: $command, response: $response, body: $body);
    }

    /**
     * The pages of a scan, read as the loop asks for them; the scroll is
     * cleared when the loop ends, early or not.
     *
     * @return Generator<int, SearchHit>
     */
    private function pages(SearchRequest $first): Generator
    {
        $reply = $this->operations->run('scan', fn(): Reply => self::complete('scan', $this->exchange($first)));
        $hits = self::result('scan', $reply)->hits;

        if ($hits === [] && !isset($reply->body['_scroll_id'])) {
            return; // OpenSearch opens no scroll where a pattern matches no index
        }

        $scroll = $reply->string('_scroll_id');

        try {
            while ($hits !== []) {
                foreach ($hits as $hit) {
                    yield $hit;
                }

                $next = new SearchRequest(method: 'POST', path: '/_search/scroll', body: Json::object('scroll', ['scroll' => self::KEEP_ALIVE, 'scroll_id' => $scroll]), operation: 'scroll');
                $reply = $this->operations->run('scroll', fn(): Reply => self::complete('scroll', $this->exchange($next)));
                $scroll = $reply->string('_scroll_id');
                $hits = self::result('scan', $reply)->hits;
            }
        } finally {
            $this->clear($scroll);
        }
    }

    /**
     * Frees the scroll on the server. A failure here is not the caller's:
     * the hits are already read, and the server drops the scroll when its
     * keep-alive of one minute ends.
     */
    private function clear(string $scroll): void
    {
        $request = new SearchRequest(method: 'DELETE', path: '/_search/scroll', body: Json::object('clearScroll', ['scroll_id' => $scroll]), operation: 'clearScroll');

        try {
            $this->operations->run('clearScroll', fn(): Reply => $this->exchange($request, [404 => ['']]));
        } catch (NoSqlException) {
            // Reported by its CommandFailed event; the server frees the scroll at the end of its keep-alive.
        }
    }

    private static function document(string $command, string $index, string $api, ?string $id): string
    {
        return '/' . Names::index($command, $index) . '/' . $api . ($id === null ? '' : '/' . Names::id($command, $id));
    }

    /**
     * @return array<string, string>
     */
    private static function writeQuery(string $command, ?WriteOptions $options, bool $conditional): array
    {
        if ($options === null) {
            return [];
        }

        if ($options->docAsUpsert && $command !== 'update') {
            throw InvalidSearchArgumentException::docAsUpsertOutsideUpdate($command);
        }

        if ($options->ifSeqNo !== null && !$conditional) {
            throw InvalidSearchArgumentException::sequenceNumberOnCreate($command);
        }

        $query = $options->refresh === Refresh::No ? [] : ['refresh' => $options->refresh->value];

        return $options->ifSeqNo === null ? $query : [...$query, 'if_seq_no' => (string) $options->ifSeqNo, 'if_primary_term' => (string) $options->ifPrimaryTerm];
    }

    /**
     * A part of a body that must be a JSON object: a list is refused, an empty array becomes `{}`.
     *
     * @param array<array-key, mixed> $part
     *
     * @return array<array-key, mixed>|stdClass
     */
    private static function changes(string $command, array $part): array|stdClass
    {
        if ($part !== [] && array_is_list($part)) {
            throw InvalidSearchArgumentException::documentNotAnObject($command);
        }

        return $part === [] ? new stdClass() : $part;
    }

    private static function stored(Reply $reply): StoredDocument
    {
        return new StoredDocument(
            index: $reply->string('_index'),
            id: $reply->string('_id'),
            source: $reply->map('_source'),
            version: $reply->int('_version'),
            seqNo: $reply->int('_seq_no'),
            primaryTerm: $reply->int('_primary_term'),
        );
    }

    /**
     * The answer, when every shard took part in it. A later page of a
     * scroll and a count come with a status of success although a shard
     * failed, or had no copy to ask, which OpenSearch counts as neither
     * successful nor failed. A number the answer does not give is 0.
     */
    private static function complete(string $command, Reply $reply): Reply
    {
        $shards = self::unfailed($command, $reply)->reply('_shards');

        return self::shards($shards, 'successful') + self::shards($shards, 'skipped') >= self::shards($shards, 'total')
            ? $reply
            : self::partial($command, $reply);
    }

    /** The reply, unless a shard failed. A copy that no node holds is no failure: a refresh counts it in the total alone. */
    private static function unfailed(string $command, Reply $reply): Reply
    {
        return self::shards($reply->reply('_shards'), 'failed') === 0 ? $reply : self::partial($command, $reply);
    }

    private static function shards(Reply $shards, string $field): int
    {
        return isset($shards->body[$field]) ? $shards->int($field) : 0;
    }

    private static function partial(string $command, Reply $reply): never
    {
        $failures = $reply->reply('_shards')->replies('failures');
        $cause = ['error' => $failures === [] ? [] : $failures[0]->map('reason')];

        throw SearchRequestFailedException::partialAnswer(command: $command, status: $reply->status, errorType: Failures::type($cause), reply: Failures::reason($cause));
    }

    private static function written(string $command, Reply $reply): WriteResult
    {
        return WriteResult::tryFrom($reply->string('result')) ?? throw UnexpectedSearchReplyException::forRequest(command: $command, expected: ReplyShape::KnownResult, reply: $reply->string('result'));
    }

    private static function result(string $command, Reply $reply): SearchResult
    {
        if ($reply->bool('timed_out')) {
            throw SearchTimedOutException::forRequest($command);
        }

        $hits = $reply->reply('hits');
        $total = $hits->reply('total');

        return new SearchResult(
            total: $total->body === [] ? 0 : $total->int('value'),
            totalIsExact: $total->body !== [] && $total->string('relation') === 'eq',
            maxScore: $hits->score('max_score'),
            hits: array_map(self::hit(...), $hits->replies('hits')),
            aggregations: $reply->map('aggregations'),
            tookMs: $reply->int('took'),
        );
    }

    private static function hit(Reply $hit): SearchHit
    {
        return new SearchHit(
            index: $hit->string('_index'),
            id: $hit->string('_id'),
            score: $hit->score('_score'),
            source: $hit->map('_source'),
            sort: $hit->list('sort'),
            highlight: $hit->map('highlight'),
        );
    }

    private static function deleted(Reply $reply): int
    {
        if ($reply->bool('timed_out')) {
            throw SearchTimedOutException::forRequest('deleteByQuery');
        }

        $failures = $reply->replies('failures');

        return $failures === []
            ? $reply->int('deleted')
            : throw SearchRequestFailedException::serverError(command: 'deleteByQuery', status: $failures[0]->int('status'), errorType: Failures::type(['error' => $failures[0]->map('cause')]), reply: '');
    }

    /** The two lines of an action (one for a delete), each a JSON object, ending in a newline. */
    private static function bulkLines(mixed $action): string
    {
        if (!$action instanceof SearchBulkAction) {
            throw InvalidSearchArgumentException::notABulkAction();
        }

        $meta = ['_index' => Names::index('bulk', $action->index)];

        if ($action->id !== null) {
            Names::id('bulk', $action->id);
            $meta['_id'] = $action->id;
        }

        $line = Json::object('bulk', [$action->action => $meta]) . "\n";

        return match ($action->action) {
            'delete' => $line,
            'update' => $line . Json::object('bulk', ['doc' => self::changes('bulk', $action->document)] + ($action->upsert ? ['doc_as_upsert' => true] : [])) . "\n",
            default => $line . Json::object('bulk', $action->document) . "\n",
        };
    }

    /** @return array<string, array{index: string, alias: string}> */
    private static function aliasAction(mixed $action): array
    {
        if (!$action instanceof AliasAction) {
            throw InvalidSearchArgumentException::notAnAliasAction();
        }

        return [$action->action => ['index' => Names::index('updateAliases', $action->index), 'alias' => Names::index('updateAliases', $action->alias)]];
    }
}
