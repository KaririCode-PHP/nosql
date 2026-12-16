<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\ValueObject;

use KaririCode\NoSql\Enum\Refresh;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\ValueObject\AliasAction;
use KaririCode\NoSql\ValueObject\SearchBulkAction;
use KaririCode\NoSql\ValueObject\SearchBulkResult;
use KaririCode\NoSql\ValueObject\SearchRequest;
use KaririCode\NoSql\ValueObject\SearchResponse;
use KaririCode\NoSql\ValueObject\WriteOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(WriteOptions::class)]
#[CoversClass(SearchRequest::class)]
#[CoversClass(SearchResponse::class)]
#[CoversClass(SearchBulkAction::class)]
#[CoversClass(SearchBulkResult::class)]
#[CoversClass(AliasAction::class)]
final class SearchValuesTest extends TestCase
{
    #[Test]
    public function writeOptionsDefaultToNoRefreshAndNoCondition(): void
    {
        $options = new WriteOptions();

        self::assertSame([Refresh::No, null, null, false], [$options->refresh, $options->ifSeqNo, $options->ifPrimaryTerm, $options->docAsUpsert]);
        self::assertSame([0, 1], [(new WriteOptions(ifSeqNo: 0, ifPrimaryTerm: 1))->ifSeqNo, (new WriteOptions(ifSeqNo: 0, ifPrimaryTerm: 1))->ifPrimaryTerm]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aConditionNeedsBothNumbersInRange(): void
    {
        foreach ([[1, null], [null, 1], [-1, 1], [0, 0]] as [$seqNo, $term]) {
            try {
                new WriteOptions(ifSeqNo: $seqNo, ifPrimaryTerm: $term);
                self::fail('The condition was accepted.');
            } catch (ArgumentException $error) {
                self::assertStringStartsWith('[NS_6306] write: ', $error->getMessage());
            }
        }
    }

    #[Test]
    public function aRequestKeepsWhatItWasGiven(): void
    {
        $request = new SearchRequest(method: 'PUT', path: '/o/_doc/1', query: ['refresh' => 'true'], body: '{}', contentType: SearchRequest::NDJSON, operation: 'index');

        self::assertSame(['PUT', '/o/_doc/1', ['refresh' => 'true'], '{}', 'application/x-ndjson', 'index'], [$request->method, $request->path, $request->query, $request->body, $request->contentType, $request->operation]);
        self::assertSame([[], null, 'application/json', 'request'], [(new SearchRequest('GET', '/'))->query, (new SearchRequest('GET', '/'))->body, (new SearchRequest('GET', '/'))->contentType, (new SearchRequest('GET', '/'))->operation]);
    }

    #[Test]
    public function getHeadAndAPostMarkedSafeRead(): void
    {
        self::assertSame(
            [true, true, false, false, false],
            array_map(static fn(string $method): bool => (new SearchRequest($method, '/'))->reads(), ['GET', 'HEAD', 'POST', 'PUT', 'DELETE']),
        );
        self::assertTrue((new SearchRequest(method: 'POST', path: '/o/_search', operation: 'search', safe: true))->reads());
        self::assertFalse((new SearchRequest('POST', '/o/_search'))->safe);
    }

    #[Test]
    #[Group('fail-closed')]
    public function onlyAPostIsMarkedSafe(): void
    {
        foreach (['GET', 'HEAD', 'PUT', 'DELETE'] as $method) {
            try {
                new SearchRequest(method: $method, path: '/', safe: true);
                self::fail("{$method} was marked safe.");
            } catch (ArgumentException $error) {
                self::assertSame('[NS_6306] request: only a POST is marked safe: GET and HEAD are safe already, PUT and DELETE change the cluster.', $error->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRequestRefusesWhatHttpCannotCarrySafely(): void
    {
        foreach ([
            ['PATCH', '/', 'application/json', 'request', 'the method must be'],
            ['get', '/', 'application/json', 'request', 'the method must be'],
            ['GET', 'o/_search', 'application/json', 'request', 'the path must start with'],
            ['GET', '/o/../_all', 'application/json', 'request', 'the path must start with'],
            ['GET', '/o/./x', 'application/json', 'request', 'the path must start with'],
            ['GET', '/..', 'application/json', 'request', 'the path must start with'],
            ['GET', '/o?pretty', 'application/json', 'request', 'the path must start with'],
            ['GET', '/o#x', 'application/json', 'request', 'the path must start with'],
            ['GET', "/o\n", 'application/json', 'request', 'the path must start with'],
            ['GET', '/o x', 'application/json', 'request', 'the path must start with'],
            ['POST', '/', 'text/plain', 'request', 'the content type must be'],
            ['GET', '/', 'application/json', 'a-b', 'the operation must be'],
            ['GET', '/', 'application/json', '', 'the operation must be'],
        ] as [$method, $path, $type, $operation, $message]) {
            try {
                new SearchRequest(method: $method, path: $path, contentType: $type, operation: $operation);
                self::fail("{$method} {$path} was accepted.");
            } catch (ArgumentException $error) {
                self::assertStringStartsWith('[NS_6306] request: ' . $message, $error->getMessage());
            }
        }

        self::assertSame('/o/.hidden/%2E%2E', (new SearchRequest('GET', '/o/.hidden/%2E%2E'))->path);
    }

    #[Test]
    public function aResponseKeepsItsStatusBodyAndRetryAfter(): void
    {
        self::assertSame([429, '{}', 3], [(new SearchResponse(429, '{}', 3))->status, (new SearchResponse(429, '{}', 3))->body, (new SearchResponse(429, '{}', 3))->retryAfterSeconds]);
        self::assertSame(['', null], [(new SearchResponse(200))->body, (new SearchResponse(200))->retryAfterSeconds]);
    }

    #[Test]
    public function eachBulkActionKeepsItsParts(): void
    {
        $actions = [
            SearchBulkAction::index('o', ['n' => 1]),
            SearchBulkAction::index('o', ['n' => 1], '1'),
            SearchBulkAction::create('o', '2', ['n' => 2]),
            SearchBulkAction::update('o', '3', ['n' => 3]),
            SearchBulkAction::update('o', '4', ['n' => 4], upsert: true),
            SearchBulkAction::delete('o', '5'),
        ];

        self::assertSame(
            [['index', 'o', null, ['n' => 1], false], ['index', 'o', '1', ['n' => 1], false], ['create', 'o', '2', ['n' => 2], false], ['update', 'o', '3', ['n' => 3], false], ['update', 'o', '4', ['n' => 4], true], ['delete', 'o', '5', [], false]],
            array_map(static fn(SearchBulkAction $action): array => [$action->action, $action->index, $action->id, $action->document, $action->upsert], $actions),
        );
    }

    #[Test]
    public function aBulkResultCountsNothingByDefault(): void
    {
        $result = new SearchBulkResult();

        self::assertSame([0, 0, 0, 0, 0, 0, [], 0], [$result->created, $result->updated, $result->deleted, $result->notFound, $result->noop, $result->failed, $result->ids, $result->tookMs]);
    }

    #[Test]
    public function anAliasActionAddsOrRemoves(): void
    {
        self::assertSame(['add', 'o-v2', 'o'], [AliasAction::add('o-v2', 'o')->action, AliasAction::add('o-v2', 'o')->index, AliasAction::add('o-v2', 'o')->alias]);
        self::assertSame('remove', AliasAction::remove('o-v1', 'o')->action);
    }
}
