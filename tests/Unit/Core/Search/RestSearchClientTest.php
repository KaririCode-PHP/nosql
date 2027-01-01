<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Search;

use KaririCode\NoSql\Core\Search\Failures;
use KaririCode\NoSql\Core\Search\Json;
use KaririCode\NoSql\Core\Search\Names;
use KaririCode\NoSql\Core\Search\Operations;
use KaririCode\NoSql\Core\Search\Reply;
use KaririCode\NoSql\Core\Search\RestSearchClient;
use KaririCode\NoSql\Core\Search\Tally;
use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Enum\WriteResult;
use KaririCode\NoSql\Event\CommandExecuted;
use KaririCode\NoSql\Event\CommandFailed;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionLostException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\Tests\Support\RecordingDispatcher;
use KaririCode\NoSql\Tests\Support\ScriptedSearchConnection;
use KaririCode\NoSql\ValueObject\AliasAction;
use KaririCode\NoSql\ValueObject\SearchBulkAction;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResponse;
use KaririCode\NoSql\ValueObject\WriteOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RestSearchClient::class)]
#[CoversClass(Operations::class)]
#[CoversClass(Reply::class)]
#[CoversClass(Tally::class)]
#[CoversClass(Json::class)]
#[CoversClass(Names::class)]
#[CoversClass(Failures::class)]
final class RestSearchClientTest extends TestCase
{
    private const array WRITTEN = ['_index' => 'orders', '_id' => '1042', '_version' => 1, 'result' => 'created', '_seq_no' => 0, '_primary_term' => 1];

    private const array EVERY_SHARD = ['total' => 5, 'successful' => 5, 'skipped' => 2, 'failed' => 0];

    private const array ONE_SHARD_FAILED = ['total' => 5, 'successful' => 4, 'skipped' => 1, 'failed' => 1, 'failures' => [['shard' => 2, 'index' => 'o', 'node' => 'n1', 'reason' => ['type' => 'search_context_missing_exception', 'reason' => 'No search context found for id [42]']]]];

    #[Test]
    public function indexWritesUnderTheIdOrANewOne(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(201, self::WRITTEN),
            ScriptedSearchConnection::json(201, ['_id' => 'generated'] + self::WRITTEN),
        );
        $search = new RestSearchClient($connection);

        self::assertSame('1042', $search->index('orders', ['total' => 99.9], '1042', new WriteOptions(refresh: Refresh::WaitFor, ifSeqNo: 3, ifPrimaryTerm: 1)));
        self::assertSame('generated', $search->index('orders', []));

        [$named, $new] = $connection->requests;
        self::assertSame(['PUT', '/orders/_doc/1042', ['refresh' => 'wait_for', 'if_seq_no' => '3', 'if_primary_term' => '1'], '{"total":99.9}', 'index'], [$named->method, $named->path, $named->query, $named->body, $named->operation]);
        self::assertSame(['POST', '/orders/_doc', [], '{}'], [$new->method, $new->path, $new->query, $new->body]);
    }

    #[Test]
    public function idsAreEncodedForThePath(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['found' => false, '_index' => 'orders', '_id' => 'a/b c?']));

        self::assertNull((new RestSearchClient($connection))->get('orders', 'a/b c?'));
        self::assertSame('/orders/_doc/a%2Fb%20c%3F', $connection->requests[0]->path);
    }

    #[Test]
    #[Group('fail-closed')]
    public function createTakesNoSequenceNumberAndNoUpsert(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection());

        foreach ([new WriteOptions(ifSeqNo: 1, ifPrimaryTerm: 1), new WriteOptions(docAsUpsert: true)] as $options) {
            try {
                $search->create('orders', '1', ['a' => 1], $options);
                self::fail('create took an option it cannot.');
            } catch (ArgumentException $error) {
                self::assertStringStartsWith('[NS_6306] create: ', $error->getMessage());
            }
        }

        $this->expectExceptionMessage('[NS_6306] index: docAsUpsert applies to update only.');
        $search->index('orders', [], '1', new WriteOptions(docAsUpsert: true));
    }

    #[Test]
    public function createPutsANewDocument(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(201, self::WRITTEN));

        (new RestSearchClient($connection))->create('orders', '1042', ['total' => 1], new WriteOptions(refresh: Refresh::Now));

        self::assertSame(['PUT', '/orders/_create/1042', ['refresh' => 'true']], [$connection->requests[0]->method, $connection->requests[0]->path, $connection->requests[0]->query]);
    }

    #[Test]
    public function getReadsTheDocumentWithWhatAConditionalWriteNeeds(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['found' => true, '_source' => ['total' => 99.9]] + self::WRITTEN),
            ScriptedSearchConnection::json(404, ['_index' => 'orders', '_id' => '9', 'found' => false]),
        );
        $search = new RestSearchClient($connection);

        $document = $search->get('orders', '1042');

        self::assertNotNull($document);
        self::assertSame(['orders', '1042', ['total' => 99.9], 1, 0, 1], [$document->index, $document->id, $document->source, $document->version, $document->seqNo, $document->primaryTerm]);
        self::assertNull($search->get('orders', '9'));
        self::assertSame('GET', $connection->requests[0]->method);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aMissingIndexIsNotAMissingDocument(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(404, ['error' => ['type' => 'index_not_found_exception', 'reason' => 'no such index [orders]'], 'status' => 404]));

        try {
            (new RestSearchClient($connection))->get('orders', '1');
            self::fail('A missing index read as a missing document.');
        } catch (IndexNotFoundException $error) {
            self::assertSame('[NS_6305] get failed: the index or alias does not exist.', $error->getMessage());
            self::assertSame('no such index [orders]', $error->reply);
        }
    }

    #[Test]
    public function existsReadsTheStatusOfAHeadRequest(): void
    {
        $connection = new ScriptedSearchConnection(new SearchResponse(200), new SearchResponse(404));
        $search = new RestSearchClient($connection);

        self::assertTrue($search->exists('orders', '1'));
        self::assertFalse($search->exists('orders', '2'));
        self::assertSame(['HEAD', '/orders/_doc/2'], [$connection->requests[1]->method, $connection->requests[1]->path]);
    }

    #[Test]
    public function mgetAnswersByIdInTheOrderAsked(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['docs' => [
            ['_index' => 'orders', '_id' => 'b', 'found' => false],
            ['found' => true, '_source' => ['n' => 1]] + ['_id' => 'a'] + self::WRITTEN,
        ]]));

        $documents = (new RestSearchClient($connection))->mget('orders', ['b', 'a']);

        self::assertSame(['b', 'a'], array_keys($documents));
        self::assertNull($documents['b']);
        self::assertSame(['n' => 1], $documents['a']?->source);
        self::assertSame(['POST', '/orders/_mget', ['ids' => ['b', 'a']]], [$connection->requests[0]->method, $connection->requests[0]->path, $connection->body(0)]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function mgetNeedsAListOfIds(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection());

        foreach ([[], ['a' => 'x'], [1]] as $ids) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $search->mget('orders', $ids);
                self::fail('mget accepted ids that are not a list of strings.');
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6306] mget: the ids must be a list of at least one string.', $error->getMessage());
            }
        }

        $this->expectExceptionMessage('[NS_6306] mget: an id is 1 to 512 bytes of UTF-8, and not "." or "..".');
        $search->mget('orders', ['ok', '']);
    }

    #[Test]
    public function updateReportsWhatHappened(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['result' => 'updated'] + self::WRITTEN),
            ScriptedSearchConnection::json(200, ['result' => 'noop'] + self::WRITTEN),
            ScriptedSearchConnection::json(404, ['error' => ['type' => 'document_missing_exception', 'reason' => '[9]: document missing'], 'status' => 404]),
            ScriptedSearchConnection::json(201, self::WRITTEN),
        );
        $search = new RestSearchClient($connection);

        self::assertSame(WriteResult::Updated, $search->update('orders', '1042', ['status' => 'paid']));
        self::assertSame(WriteResult::Noop, $search->update('orders', '1042', ['status' => 'paid']));
        self::assertSame(WriteResult::NotFound, $search->update('orders', '9', ['status' => 'paid']));
        self::assertSame(WriteResult::Created, $search->update('orders', '7', [], new WriteOptions(docAsUpsert: true)));

        self::assertSame(['POST', '/orders/_update/1042', ['doc' => ['status' => 'paid']]], [$connection->requests[0]->method, $connection->requests[0]->path, $connection->body(0)]);
        self::assertSame('{"doc":{},"doc_as_upsert":true}', $connection->requests[3]->body);
    }

    #[Test]
    public function anUpdateCanBeConditionalOnTheVersionItRead(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['result' => 'updated'] + self::WRITTEN));

        self::assertSame(WriteResult::Updated, (new RestSearchClient($connection))->update('orders', '1042', ['status' => 'paid'], new WriteOptions(ifSeqNo: 5, ifPrimaryTerm: 2)));
        self::assertSame(['if_seq_no' => '5', 'if_primary_term' => '2'], $connection->requests[0]->query);
    }

    #[Test]
    #[Group('fail-closed')]
    public function updateOfAMissingIndexFailsAndChangesMustBeAnObject(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(404, ['error' => ['type' => 'index_not_found_exception'], 'status' => 404])));

        try {
            $search->update('orders', '1', ['a' => 1]);
            self::fail('A missing index read as a missing document.');
        } catch (IndexNotFoundException) {
            // the index is missing, not the document
        }

        $this->expectExceptionMessage('[NS_6306] update: the document, changes, mappings or template must be a JSON object');
        /** @phpstan-ignore argument.type (the run-time check is the point) */
        $search->update('orders', '1', ['a', 'b']);
    }

    #[Test]
    public function deleteSaysWhetherADocumentWasThere(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['result' => 'deleted'] + self::WRITTEN),
            ScriptedSearchConnection::json(404, ['result' => 'not_found'] + self::WRITTEN),
        );
        $search = new RestSearchClient($connection);

        self::assertTrue($search->delete('orders', '1042', new WriteOptions(refresh: Refresh::WaitFor)));
        self::assertFalse($search->delete('orders', '1042'));
        self::assertSame(['DELETE', '/orders/_doc/1042', ['refresh' => 'wait_for'], null], [$connection->requests[0]->method, $connection->requests[0]->path, $connection->requests[0]->query, $connection->requests[0]->body]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aResultTheApiDoesNotNameIsUnexpected(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['result' => 'teleported'] + ['_id' => '1'])));

        $this->expectException(UnexpectedReplyException::class);
        $this->expectExceptionMessage('[NS_6307] The reply to delete is not a known result: it is a string of 10 bytes.');

        $search->delete('orders', '1');
    }

    #[Test]
    public function bulkSendsOneLineOrTwoPerActionAndCountsTheResults(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 3, 'errors' => false, 'items' => [
            ['index' => ['_id' => 'auto', 'status' => 201, 'result' => 'created']],
            ['create' => ['_id' => '2', 'status' => 201, 'result' => 'created']],
            ['update' => ['_id' => '3', 'status' => 200, 'result' => 'updated']],
            ['update' => ['_id' => '4', 'status' => 200, 'result' => 'noop']],
            ['delete' => ['_id' => '5', 'status' => 200, 'result' => 'deleted']],
            ['delete' => ['_id' => '6', 'status' => 404, 'result' => 'not_found']],
        ]]));

        $result = (new RestSearchClient($connection))->bulk([
            SearchBulkAction::index('orders', ['n' => 1]),
            SearchBulkAction::create('orders', '2', ['n' => 2]),
            SearchBulkAction::update('orders', '3', ['n' => 3], upsert: true),
            SearchBulkAction::update('orders', '4', []),
            SearchBulkAction::delete('orders', '5'),
            SearchBulkAction::delete('orders', '6'),
        ], Refresh::WaitFor);

        self::assertSame([2, 1, 1, 1, 1, 0, ['auto', '2', '3', '4', '5', '6'], 3], [$result->created, $result->updated, $result->deleted, $result->notFound, $result->noop, $result->failed, $result->ids, $result->tookMs]);
        $request = $connection->requests[0];
        self::assertSame(['POST', '/_bulk', ['refresh' => 'wait_for'], SearchRequest::NDJSON], [$request->method, $request->path, $request->query, $request->contentType]);
        self::assertSame(
            '{"index":{"_index":"orders"}}' . "\n" . '{"n":1}' . "\n"
            . '{"create":{"_index":"orders","_id":"2"}}' . "\n" . '{"n":2}' . "\n"
            . '{"update":{"_index":"orders","_id":"3"}}' . "\n" . '{"doc":{"n":3},"doc_as_upsert":true}' . "\n"
            . '{"update":{"_index":"orders","_id":"4"}}' . "\n" . '{"doc":{}}' . "\n"
            . '{"delete":{"_index":"orders","_id":"5"}}' . "\n"
            . '{"delete":{"_index":"orders","_id":"6"}}' . "\n",
            $request->body,
        );
    }

    #[Test]
    #[Group('fail-closed')]
    public function failedActionsOfABulkRequestAreReportedByPosition(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 1, 'errors' => true, 'items' => [
            ['index' => ['_id' => '1', 'status' => 201, 'result' => 'created']],
            ['create' => ['_id' => '2', 'status' => 409, 'error' => ['type' => 'version_conflict_engine_exception', 'reason' => '[2]: version conflict']]],
            ['update' => ['_id' => '3', 'status' => 500, 'error' => 'text only']],
        ]]));
        $events = new RecordingDispatcher();

        try {
            (new RestSearchClient($connection, $events))->bulk([SearchBulkAction::index('o', [], '1'), SearchBulkAction::create('o', '2', []), SearchBulkAction::update('o', '3', [])]);
            self::fail('The failed actions were not reported.');
        } catch (SearchBulkFailedException $error) {
            self::assertSame([1 => 'version_conflict_engine_exception', 2 => 'error'], $error->failures);
            self::assertSame([1, 2, ['1', '2', '3']], [$error->result?->created, $error->result?->failed, $error->result?->ids]);
            self::assertSame('[NS_6302] bulk failed for 2 of its actions; the counts of the result say what took effect.', $error->getMessage());
        }

        self::assertInstanceOf(CommandFailed::class, $events->events[0]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBulkRequestNeedsActions(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection());

        foreach ([[], ['a' => SearchBulkAction::delete('o', '1')], ['not an action']] as $actions) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $search->bulk($actions);
                self::fail('bulk accepted what is not a list of actions.');
            } catch (ArgumentException $error) {
                self::assertStringStartsWith('[NS_6306] bulk: ', $error->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBulkActionWithAnIdOutOfTheRulesSendsNothing(): void
    {
        $connection = new ScriptedSearchConnection();

        try {
            (new RestSearchClient($connection))->bulk([SearchBulkAction::index('o', ['a' => 1]), SearchBulkAction::delete('o', '..')]);
            self::fail('A bulk action with the id ".." was sent.');
        } catch (ArgumentException $error) {
            self::assertStringStartsWith('[NS_6306] bulk: an id is 1 to 512 bytes of UTF-8', $error->getMessage());
        }

        self::assertSame([], $connection->requests);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aBulkResultTheApiDoesNotNameIsUnexpected(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 1, 'errors' => false, 'items' => [['index' => ['_id' => '1', 'result' => 'teleported', 'status' => 200]]]])));

        $this->expectException(UnexpectedReplyException::class);
        $this->expectExceptionMessage('[NS_6307] The reply to bulk is not a known result: it is a string of 10 bytes.');

        $search->bulk([SearchBulkAction::index('o', ['a' => 1], '1')]);
    }

    #[Test]
    public function searchSendsTheBodyAndReadsHitsTotalsAndAggregations(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, [
            'took' => 5,
            'timed_out' => false,
            'hits' => [
                'total' => ['value' => 10_000, 'relation' => 'gte'],
                'max_score' => 1.5,
                'hits' => [
                    ['_index' => 'orders-v2', '_id' => '1', '_score' => 1.5, '_source' => ['n' => 1], 'highlight' => ['note' => ['<em>x</em>']]],
                    ['_index' => 'orders-v2', '_id' => '2', '_score' => null, 'sort' => [7, 'b']],
                ],
            ],
            'aggregations' => ['by_status' => ['buckets' => []]],
        ]));

        $result = (new RestSearchClient($connection))->search(['orders', 'archive-*'], ['query' => ['match_all' => (object) []], 'size' => 2]);

        self::assertSame([10_000, false, 1.5, 5, ['by_status' => ['buckets' => []]]], [$result->total, $result->totalIsExact, $result->maxScore, $result->tookMs, $result->aggregations]);
        self::assertSame(['orders-v2', '1', 1.5, ['n' => 1], [], ['note' => ['<em>x</em>']]], [$result->hits[0]->index, $result->hits[0]->id, $result->hits[0]->score, $result->hits[0]->source, $result->hits[0]->sort, $result->hits[0]->highlight]);
        self::assertSame([null, [], [7, 'b']], [$result->hits[1]->score, $result->hits[1]->source, $result->hits[1]->sort]);
        $request = $connection->requests[0];
        self::assertSame(['POST', '/orders,archive-*/_search', ['allow_partial_search_results' => 'false'], '{"query":{"match_all":{}},"size":2}'], [$request->method, $request->path, $request->query, $request->body]);
    }

    #[Test]
    public function aSearchWithoutTotalsCountsNothing(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 1, 'timed_out' => false, 'hits' => ['hits' => []]]));

        $result = (new RestSearchClient($connection))->search('orders', ['track_total_hits' => false]);

        self::assertSame([0, false, null, []], [$result->total, $result->totalIsExact, $result->maxScore, $result->hits]);
    }

    #[Test]
    public function anExactTotalSaysSo(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 1, 'timed_out' => false, 'hits' => ['total' => ['value' => 3, 'relation' => 'eq'], 'hits' => []]]));

        $result = (new RestSearchClient($connection))->search('orders');

        self::assertSame([3, true], [$result->total, $result->totalIsExact]);
        self::assertSame('{}', $connection->requests[0]->body);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSearchThatTimedOutFailsInsteadOfReturningPartOfTheHits(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 9, 'timed_out' => true, 'hits' => ['hits' => []]])));

        $this->expectException(OperationTimedOutException::class);
        $this->expectExceptionMessage('[NS_6303] search ran past its time limit on the server; its results would be partial.');

        $search->search('orders', ['timeout' => '1ms']);
    }

    #[Test]
    public function scanReadsEveryPageAndClearsTheScroll(): void
    {
        $page = static fn(string $scroll, string ...$ids): SearchResponse => ScriptedSearchConnection::json(200, ['_scroll_id' => $scroll, 'took' => 1, 'timed_out' => false, 'hits' => ['hits' => array_map(static fn(string $id): array => ['_index' => 'o', '_id' => $id], $ids)]]);
        $connection = new ScriptedSearchConnection($page('s1', '1', '2'), $page('s2', '3'), $page('s3'), ScriptedSearchConnection::json(200, ['succeeded' => true]));
        $events = new RecordingDispatcher();

        $hits = iterator_to_array((new RestSearchClient($connection, $events))->scan('o', ['query' => ['term' => ['a' => 1]]], 2), false);

        self::assertSame(['1', '2', '3'], array_map(static fn(object $hit): string => $hit->id, $hits));
        [$first, $second, $third, $clear] = $connection->requests;
        self::assertSame(['POST', '/o/_search', ['scroll' => '1m', 'allow_partial_search_results' => 'false'], ['size' => 2, 'query' => ['term' => ['a' => 1]], 'sort' => ['_doc']]], [$first->method, $first->path, $first->query, $connection->body(0)]);
        self::assertSame(['POST', '/_search/scroll', ['scroll' => '1m', 'scroll_id' => 's1']], [$second->method, $second->path, $connection->body(1)]);
        self::assertSame(['scroll' => '1m', 'scroll_id' => 's2'], $connection->body(2));
        self::assertSame(['DELETE', '/_search/scroll', ['scroll_id' => 's3']], [$clear->method, $clear->path, $connection->body(3)]);
        self::assertSame(['scan', 'scroll', 'scroll', 'clearScroll'], array_map(static fn(object $event): string => $event instanceof CommandExecuted ? $event->command : '', $events->events));
        self::assertNotSame($first, $third);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aScanThatLosesAShardFailsInsteadOfEndingWithoutItsHits(): void
    {
        $connection = new ScriptedSearchConnection(self::page(self::EVERY_SHARD, '1', '2'), self::page(self::ONE_SHARD_FAILED, '3'), self::page(self::EVERY_SHARD), self::page(self::EVERY_SHARD));
        $events = new RecordingDispatcher();
        $read = [];

        try {
            foreach ((new RestSearchClient($connection, $events))->scan('o', [], 2) as $hit) {
                $read[] = $hit->id;
            }

            self::fail('The scan gave ' . count($read) . ' hits and ended, without those of a shard.');
        } catch (SearchRequestFailedException $error) {
            self::assertSame('[NS_6300] scroll failed: not every shard answered (search_context_missing_exception), so its results would be partial.', $error->getMessage());
            self::assertSame(['scroll', 200, 'search_context_missing_exception', 'No search context found for id [42]'], [$error->command, $error->serverCode, $error->errorType, $error->reply]);
        }

        self::assertSame(['1', '2'], $read);
        self::assertSame(['DELETE', '/_search/scroll', ['scroll_id' => 's1']], [$connection->requests[2]->method, $connection->requests[2]->path, $connection->body(2)]);
        self::assertSame([CommandExecuted::class, CommandFailed::class, CommandExecuted::class], array_map(static fn(object $event): string => $event::class, $events->events));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFirstPageWithoutEveryShardIsRefusedToo(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(self::page(self::ONE_SHARD_FAILED, '1'), self::page(self::EVERY_SHARD), self::page(self::EVERY_SHARD)));

        $this->expectException(SearchRequestFailedException::class);
        $this->expectExceptionMessage('[NS_6300] scan failed: not every shard answered (search_context_missing_exception), so its results would be partial.');

        iterator_to_array($search->scan('o'), false);
    }

    #[Test]
    public function aScanLeftEarlyStillClearsItsScroll(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['_scroll_id' => 's1', 'took' => 1, 'timed_out' => false, 'hits' => ['hits' => [['_index' => 'o', '_id' => '1'], ['_index' => 'o', '_id' => '2']]]]),
            ScriptedSearchConnection::json(200, ['succeeded' => true]),
        );

        foreach ((new RestSearchClient($connection))->scan('o', ['sort' => ['n']]) as $hit) {
            self::assertSame('1', $hit->id);

            break;
        }

        self::assertSame(['/o/_search', '/_search/scroll'], array_map(static fn(SearchRequest $request): string => $request->path, $connection->requests));
        self::assertSame(['size' => 1000, 'sort' => ['n']], $connection->body(0));
        self::assertSame('DELETE', $connection->requests[1]->method);
    }

    #[Test]
    public function aScrollTheServerAlreadyDroppedIsCleared(): void
    {
        $events = new RecordingDispatcher();
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['_scroll_id' => 's1', 'took' => 1, 'timed_out' => false, 'hits' => ['hits' => []]]),
            ScriptedSearchConnection::json(404, ['succeeded' => true, 'num_freed' => 0]),
        );

        self::assertSame([], iterator_to_array((new RestSearchClient($connection, $events))->scan('o'), false));
        self::assertInstanceOf(CommandExecuted::class, $events->events[1]);
        self::assertSame('clearScroll', $events->events[1]->command);
    }

    #[Test]
    public function aScrollThatCannotBeClearedIsLeftToExpire(): void
    {
        $events = new RecordingDispatcher();
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['_scroll_id' => 's1', 'took' => 1, 'timed_out' => false, 'hits' => ['hits' => []]]),
            ConnectionLostException::searchWrite('clearScroll'),
        );

        self::assertSame([], iterator_to_array((new RestSearchClient($connection, $events))->scan('o'), false));
        self::assertInstanceOf(CommandFailed::class, $events->events[1]);
    }

    #[Test]
    public function aPageHoldsOneHitToTenThousand(): void
    {
        $empty = static fn(): SearchResponse => ScriptedSearchConnection::json(200, ['_scroll_id' => 's', 'took' => 1, 'timed_out' => false, 'hits' => ['hits' => []]]);
        $cleared = ScriptedSearchConnection::json(200, ['succeeded' => true]);
        $connection = new ScriptedSearchConnection($empty(), $cleared, $empty(), $cleared);
        $search = new RestSearchClient($connection);

        self::assertSame([], iterator_to_array($search->scan('o', [], 1), false));
        self::assertSame([], iterator_to_array($search->scan('o', [], 10_000), false));
        self::assertSame([1, 10_000], [self::pageSize($connection->body(0)), self::pageSize($connection->body(2))]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aScanTakesItsPageSizeAndNoSizeOrFrom(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection());

        foreach ([[[], 0], [[], 10_001], [['size' => 5], 10], [['from' => 5], 10], [['a', 'b'], 10]] as [$body, $size]) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $search->scan('o', $body, $size);
                self::fail('scan accepted a page size or a body it cannot.');
            } catch (ArgumentException $error) {
                self::assertStringStartsWith('[NS_6306] scan: ', $error->getMessage());
            }
        }
    }

    #[Test]
    public function countSendsTheQueryClause(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['count' => 2]), ScriptedSearchConnection::json(200, ['count' => 5]));
        $search = new RestSearchClient($connection);

        self::assertSame(2, $search->count('o', ['term' => ['t' => 'x']]));
        self::assertSame(5, $search->count(['o', 'p']));
        self::assertSame(['/o/_count', ['query' => ['term' => ['t' => 'x']]]], [$connection->requests[0]->path, $connection->body(0)]);
        self::assertSame(['/o,p/_count', '{}'], [$connection->requests[1]->path, $connection->requests[1]->body]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCountWithoutEveryShardFailsInsteadOfCountingTheOthers(): void
    {
        $partial = [
            ' (search_context_missing_exception)' => self::ONE_SHARD_FAILED,
            // The cluster counts a shard that has no copy to ask as neither successful nor failed.
            '' => ['total' => 5, 'successful' => 4, 'skipped' => 0, 'failed' => 0],
        ];

        foreach ($partial as $type => $shards) {
            $search = new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['count' => 80, '_shards' => $shards])));

            try {
                self::fail('The count was ' . $search->count('o') . ', without the documents of a shard.');
            } catch (SearchRequestFailedException $error) {
                self::assertSame("[NS_6300] count failed: not every shard answered{$type}, so its results would be partial.", $error->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aNumberOfShardsThatIsNoNumberIsUnexpected(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['count' => 80, '_shards' => ['failed' => '1'] + self::EVERY_SHARD])));

        $this->expectException(UnexpectedReplyException::class);
        $this->expectExceptionMessage('[NS_6307] The reply to count is not an integer at failed: it is a string of 1 bytes.');

        $search->count('o');
    }

    #[Test]
    public function aCountIsCompleteWhenEveryShardAnsweredOrHadNothingToSearch(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['count' => 7, '_shards' => self::EVERY_SHARD]),
            ScriptedSearchConnection::json(200, ['count' => 8, '_shards' => ['total' => 5, 'successful' => 3, 'skipped' => 2, 'failed' => 0]]),
        ));

        self::assertSame([7, 8], [$search->count('o'), $search->count('o')]);
    }

    #[Test]
    public function deleteByQueryAbortsOnConflictsAndReportsTheDeletions(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 4, 'timed_out' => false, 'deleted' => 3, 'failures' => []]));

        self::assertSame(3, (new RestSearchClient($connection))->deleteByQuery('o', ['term' => ['t' => 'y']], refresh: true));
        self::assertSame(['conflicts' => 'abort', 'refresh' => 'false'], self::deletedByQueryWithoutRefresh()->query);
        self::assertSame(['POST', '/o/_delete_by_query', ['conflicts' => 'abort', 'refresh' => 'true'], ['query' => ['term' => ['t' => 'y']]]], [$connection->requests[0]->method, $connection->requests[0]->path, $connection->requests[0]->query, $connection->body(0)]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function deleteByQueryRefusesAnEmptyQueryAndReportsFailures(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['took' => 4, 'timed_out' => false, 'deleted' => 1, 'failures' => [['status' => 429, 'cause' => ['type' => 'es_rejected_execution_exception']]]]),
            ScriptedSearchConnection::json(200, ['took' => 4, 'timed_out' => true, 'deleted' => 1, 'failures' => []]),
        ));

        try {
            $search->deleteByQuery('o', ['term' => ['t' => 'y']]);
            self::fail('The failures were not reported.');
        } catch (CommandFailedException $error) {
            self::assertSame('[NS_6300] deleteByQuery failed: the server answered 429 (es_rejected_execution_exception).', $error->getMessage());
        }

        try {
            $search->deleteByQuery('o', ['term' => ['t' => 'y']]);
            self::fail('The time limit was not reported.');
        } catch (OperationTimedOutException $error) {
            self::assertSame('deleteByQuery', $error->command);
        }

        $this->expectExceptionMessage('[NS_6306] deleteByQuery: the query must not be empty; to delete every document, ask for match_all.');
        $search->deleteByQuery('o', []);
    }

    #[Test]
    public function indexesAreCreatedCheckedRefreshedAndDeleted(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['acknowledged' => true]),
            ScriptedSearchConnection::json(200, ['acknowledged' => true]),
            new SearchResponse(200),
            new SearchResponse(404),
            ScriptedSearchConnection::json(200, ['_shards' => ['total' => 1]]),
            ScriptedSearchConnection::json(200, ['acknowledged' => true]),
        );
        $search = new RestSearchClient($connection);

        $search->createIndex('o', ['number_of_shards' => 1], ['properties' => ['n' => ['type' => 'integer']]]);
        $search->createIndex('p');
        self::assertTrue($search->indexExists('o'));
        self::assertFalse($search->indexExists('q'));
        $search->refresh(['o', 'p']);
        $search->deleteIndex('o');

        $paths = array_map(static fn(SearchRequest $request): string => $request->method . ' ' . $request->path, $connection->requests);
        self::assertSame(['PUT /o', 'PUT /p', 'HEAD /o', 'HEAD /q', 'POST /o,p/_refresh', 'DELETE /o'], $paths);
        self::assertSame(['settings' => ['number_of_shards' => 1], 'mappings' => ['properties' => ['n' => ['type' => 'integer']]]], $connection->body(0));
        self::assertSame('{}', $connection->requests[1]->body);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPatternNeverReachesAnApiThatTakesOneIndex(): void
    {
        $connection = new ScriptedSearchConnection();
        $search = new RestSearchClient($connection);

        foreach (['orders-*', 'logs-%2a', 'a,b', 'a%2cb', '_all', '%5fall', 'Orders', '-x', '.', '..', 'a b', 'a/b', 'a:b', str_repeat('a', 256)] as $name) {
            foreach ([
                'deleteIndex' => static function () use ($search, $name): void {
                    $search->deleteIndex($name);
                },
                'deleteByQuery' => static fn(): int => $search->deleteByQuery($name, ['term' => ['status' => 'old']]),
            ] as $operation => $delete) {
                try {
                    $delete();
                    self::fail("{$operation} accepted {$name}.");
                } catch (ArgumentException $error) {
                    self::assertStringStartsWith("[NS_6306] {$operation}: a name of an index", $error->getMessage());
                }
            }
        }

        self::assertSame([], $connection->requests);
    }

    #[Test]
    public function mappingsArePutAndRead(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['acknowledged' => true]),
            ScriptedSearchConnection::json(200, ['o-v2' => ['mappings' => ['properties' => ['n' => ['type' => 'long']]]]]),
            ScriptedSearchConnection::json(200, ['a' => ['mappings' => []], 'b' => ['mappings' => []]]),
        );
        $search = new RestSearchClient($connection);

        $search->putMapping('o', ['properties' => ['n' => ['type' => 'long']]]);
        self::assertSame(['properties' => ['n' => ['type' => 'long']]], $search->mapping('o'));
        self::assertSame(['PUT /o/_mapping', 'GET /o/_mapping'], [$connection->requests[0]->method . ' ' . $connection->requests[0]->path, $connection->requests[1]->method . ' ' . $connection->requests[1]->path]);

        $this->expectException(UnexpectedReplyException::class);
        $this->expectExceptionMessage('[NS_6307] The reply to mapping is not the mappings of one index: it is an array of 2 elements.');
        $search->mapping('ab');
    }

    #[Test]
    public function aliasesMoveTogetherAndResolve(): void
    {
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, ['acknowledged' => true]),
            ScriptedSearchConnection::json(200, ['o-v2' => ['aliases' => ['o' => []]], 'o-v1' => ['aliases' => ['o' => []]]]),
            ScriptedSearchConnection::json(404, ['error' => 'alias [x] missing', 'status' => 404]),
        );
        $search = new RestSearchClient($connection);

        $search->updateAliases([AliasAction::remove('o-v1', 'o'), AliasAction::add('o-v2', 'o')]);
        self::assertSame(['o-v1', 'o-v2'], $search->resolveAlias('o'));
        self::assertSame([], $search->resolveAlias('x'));
        self::assertSame(['2025', '2026'], (new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['2026' => ['aliases' => ['y' => []]], '2025' => ['aliases' => ['y' => []]]]))))->resolveAlias('y'));
        self::assertSame(['actions' => [['remove' => ['index' => 'o-v1', 'alias' => 'o']], ['add' => ['index' => 'o-v2', 'alias' => 'o']]]], $connection->body(0));
        self::assertSame(['POST /_aliases', 'GET /_alias/o'], [$connection->requests[0]->method . ' ' . $connection->requests[0]->path, $connection->requests[1]->method . ' ' . $connection->requests[1]->path]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aliasActionsMustBeAListOfActions(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection());

        foreach ([[], ['x' => AliasAction::add('a', 'b')], ['add']] as $actions) {
            try {
                /** @phpstan-ignore argument.type (the run-time check is the point) */
                $search->updateAliases($actions);
                self::fail('updateAliases accepted what is not a list of actions.');
            } catch (ArgumentException $error) {
                self::assertStringStartsWith('[NS_6306] updateAliases: ', $error->getMessage());
            }
        }
    }

    #[Test]
    public function indexTemplatesArePutAndDeleted(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['acknowledged' => true]), ScriptedSearchConnection::json(200, ['acknowledged' => true]));
        $search = new RestSearchClient($connection);

        $search->putIndexTemplate('logs', ['index_patterns' => ['logs-*'], 'template' => ['settings' => ['number_of_shards' => 1]]]);
        $search->deleteIndexTemplate('logs');

        self::assertSame(['PUT /_index_template/logs', 'DELETE /_index_template/logs'], array_map(static fn(SearchRequest $request): string => $request->method . ' ' . $request->path, $connection->requests));
        self::assertSame(['index_patterns' => ['logs-*'], 'template' => ['settings' => ['number_of_shards' => 1]]], $connection->body(0));
    }

    #[Test]
    public function anyApiIsReachedThroughRequest(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['status' => 'green']), new SearchResponse(200));
        $search = new RestSearchClient($connection);

        self::assertSame(['status' => 'green'], $search->request('GET', '/_cluster/health', ['wait_for_status' => 'yellow']));
        self::assertSame([], $search->request('POST', '/_refresh', [], ['a' => 1]));
        self::assertSame(['GET', '/_cluster/health', ['wait_for_status' => 'yellow'], null, 'request'], [$connection->requests[0]->method, $connection->requests[0]->path, $connection->requests[0]->query, $connection->requests[0]->body, $connection->requests[0]->operation]);

        $this->expectExceptionMessage('[NS_6306] request: the query parameters must be strings.');
        /** @phpstan-ignore argument.type (the run-time check is the point) */
        $search->request('GET', '/', ['size' => 10]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function errorAnswersBecomeCodedFailures(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(
            ScriptedSearchConnection::json(400, ['error' => ['type' => 'parsing_exception', 'reason' => 'unknown query [nope]'], 'status' => 400]),
            ScriptedSearchConnection::json(409, ['error' => ['type' => 'version_conflict_engine_exception', 'reason' => '[1]: version conflict'], 'status' => 409]),
            new SearchResponse(status: 502, body: '<html>Bad Gateway</html>'),
        ));

        try {
            $search->search('o', ['query' => ['nope' => (object) []]]);
            self::fail('The error answer was not reported.');
        } catch (SearchRequestFailedException $error) {
            self::assertSame([400, 'parsing_exception', 'unknown query [nope]'], [$error->serverCode, $error->errorType, $error->reply]);
            self::assertSame('[NS_6300] search failed: the server answered 400 (parsing_exception).', $error->getMessage());
        }

        try {
            $search->create('o', '1', []);
            self::fail('The conflict was not reported.');
        } catch (VersionConflictException $error) {
            self::assertSame('[1]: version conflict', $error->reply);
        }

        $this->expectExceptionMessage('[NS_6300] count failed: the server answered 502.');
        $search->count('o');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSuccessThatIsNotAJsonObjectIsUnexpected(): void
    {
        $search = new RestSearchClient(new ScriptedSearchConnection(new SearchResponse(200, '[1,2]'), new SearchResponse(200, 'not json'), ScriptedSearchConnection::json(200, ['count' => '2'])));

        foreach (['a JSON object: it is a string of 5 bytes', 'a JSON object: it is a string of 8 bytes', 'an integer at count: it is a string of 1 bytes'] as $expected) {
            try {
                $search->count('o');
                self::fail('The answer was read as a count.');
            } catch (UnexpectedReplyException $error) {
                self::assertSame("[NS_6307] The reply to count is not {$expected}.", $error->getMessage());
            }
        }
    }

    #[Test]
    public function searchesCountsAndMgetAreReadsThatAnotherHostMayAnswer(): void
    {
        $hits = ['took' => 1, 'timed_out' => false, 'hits' => ['hits' => []]];
        $connection = new ScriptedSearchConnection(
            ScriptedSearchConnection::json(200, $hits),
            ScriptedSearchConnection::json(200, ['count' => 0]),
            ScriptedSearchConnection::json(200, ['docs' => [['_index' => 'o', '_id' => 'a', 'found' => false]]]),
            ScriptedSearchConnection::json(200, ['_scroll_id' => 's1'] + $hits),
            ScriptedSearchConnection::json(200, ['succeeded' => true]),
            ScriptedSearchConnection::json(201, self::WRITTEN),
            ScriptedSearchConnection::json(200, ['took' => 1, 'timed_out' => false, 'deleted' => 0, 'failures' => []]),
        );
        $search = new RestSearchClient($connection);

        $search->search('o');
        $search->count('o');
        $search->mget('o', ['a']);
        iterator_to_array($search->scan('o'), false);
        $search->index('o', ['a' => 1]);
        $search->deleteByQuery('o', ['match_all' => (object) []]);

        self::assertSame(
            ['search' => true, 'count' => true, 'mget' => true, 'scan' => true, 'clearScroll' => false, 'index' => false, 'deleteByQuery' => false],
            array_combine(array_map(static fn(SearchRequest $request): string => $request->operation, $connection->requests), array_map(static fn(SearchRequest $request): bool => $request->reads(), $connection->requests)),
        );
    }

    #[Test]
    public function eachOperationReportsOneEventWithItsName(): void
    {
        $events = new RecordingDispatcher();
        $failure = IndexNotFoundException::forRequest('count', '');
        $search = new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['count' => 1]), ScriptedSearchConnection::json(404, ['error' => ['type' => 'index_not_found_exception']])), $events);

        $search->count('o');

        try {
            $search->count('o');
        } catch (IndexNotFoundException $error) {
            self::assertSame($failure->getMessage(), $error->getMessage());
        }

        self::assertInstanceOf(CommandExecuted::class, $events->events[0]);
        self::assertSame('count', $events->events[0]->command);
        self::assertGreaterThanOrEqual(0.0, $events->events[0]->durationMs);
        self::assertLessThan(60_000.0, $events->events[0]->durationMs);
        self::assertInstanceOf(CommandFailed::class, $events->events[1]);
        self::assertLessThan(60_000.0, $events->events[1]->durationMs);
        self::assertSame('count', $events->events[1]->command);
        self::assertInstanceOf(IndexNotFoundException::class, $events->events[1]->exception);
    }

    /**
     * One page of a scan, with the shards the answer names.
     *
     * @param array<string, mixed> $shards
     */
    private static function page(array $shards, string ...$ids): SearchResponse
    {
        $hits = array_map(static fn(string $id): array => ['_index' => 'o', '_id' => $id], $ids);

        return ScriptedSearchConnection::json(200, ['_scroll_id' => 's1', 'took' => 1, 'timed_out' => false, '_shards' => $shards, 'hits' => ['hits' => $hits]]);
    }

    private static function pageSize(mixed $body): mixed
    {
        return is_array($body) ? $body['size'] ?? null : null;
    }

    private static function deletedByQueryWithoutRefresh(): SearchRequest
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 1, 'timed_out' => false, 'deleted' => 0, 'failures' => []]));
        (new RestSearchClient($connection))->deleteByQuery('o', ['match_all' => (object) []]);

        return $connection->requests[0];
    }

    /** OpenSearch opens no scroll there; the scan threw UnexpectedReplyException, on Elasticsearch it gave no hits. */
    #[Test]
    public function aScanOfAPatternThatMatchesNoIndexGivesNoHits(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 0, 'timed_out' => false, '_shards' => ['total' => 0, 'successful' => 0, 'skipped' => 0, 'failed' => 0], 'hits' => ['total' => ['value' => 0, 'relation' => 'eq'], 'max_score' => 0.0, 'hits' => []]]));

        self::assertSame([], iterator_to_array((new RestSearchClient($connection))->scan('orders-2099-*'), false));
        self::assertCount(1, $connection->requests, 'and there is no scroll to clear');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aPageWithHitsAndNoScrollIsUnexpected(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['took' => 1, 'timed_out' => false, 'hits' => ['hits' => [['_index' => 'o', '_id' => '1']]]]));

        $this->expectException(UnexpectedReplyException::class);

        iterator_to_array((new RestSearchClient($connection))->scan('o'), false);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRefreshThatAShardFailedIsReported(): void
    {
        $failed = ['total' => 2, 'successful' => 1, 'failed' => 1, 'failures' => [['shard' => 0, 'index' => 'o', 'status' => 'SERVICE_UNAVAILABLE', 'reason' => ['type' => 'unavailable_shards_exception', 'reason' => '[o][0] primary shard is not active']]]];

        try {
            (new RestSearchClient(new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['_shards' => $failed]))))->refresh('o');
            self::fail('The refresh ended as if every shard had taken part.');
        } catch (SearchRequestFailedException $error) {
            self::assertSame(['refresh', 200, 'unavailable_shards_exception', '[o][0] primary shard is not active'], [$error->command, $error->serverCode, $error->errorType, $error->reply]);
        }
    }

    /** One node holds no replica: the copy counts in the total and nowhere else. */
    #[Test]
    public function aReplicaThatNoNodeHoldsIsNoFailureOfARefresh(): void
    {
        $connection = new ScriptedSearchConnection(ScriptedSearchConnection::json(200, ['_shards' => ['total' => 2, 'successful' => 1, 'failed' => 0]]));

        (new RestSearchClient($connection))->refresh('o');

        self::assertSame('/o/_refresh', $connection->requests[0]->path);
    }
}
