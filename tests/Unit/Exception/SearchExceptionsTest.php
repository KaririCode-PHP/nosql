<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\RejectedException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\ValueObject\SearchBulkResult;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommandFailedException::class)]
#[CoversClass(ConnectionException::class)]
#[CoversClass(IndexNotFoundException::class)]
#[CoversClass(OperationTimedOutException::class)]
#[CoversClass(RejectedException::class)]
#[CoversClass(SearchBulkFailedException::class)]
#[CoversClass(UnexpectedReplyException::class)]
#[CoversClass(VersionConflictException::class)]
#[CoversClass(ArgumentException::class)]
final class SearchExceptionsTest extends TestCase
{
    #[Test]
    public function eachSearchFailureHasItsCodeFamilyAndMessage(): void
    {
        $cause = new LogicException('socket');
        $cases = [
            [CommandFailedException::forSearchError(command: 'search', status: 400, errorType: 'parsing_exception', reply: 'q'), NoSqlCode::SearchRequestFailed, Runtime::class, '[NS_6300] search failed: the server answered 400 (parsing_exception).'],
            [CommandFailedException::forSearchError(command: 'search', status: 502, errorType: 'Bad Gateway', reply: ''), NoSqlCode::SearchRequestFailed, Runtime::class, '[NS_6300] search failed: the server answered 502.'],
            [VersionConflictException::forRequest('create', 'r'), NoSqlCode::VersionConflict, Conflict::class, '[NS_6301] create failed: the document already exists or changed since it was read.'],
            [SearchBulkFailedException::forFailures(new SearchBulkResult(failed: 1), [0 => 'x']), NoSqlCode::SearchBulkFailed, Runtime::class, '[NS_6302] bulk failed for 1 of its actions; the counts of the result say what took effect.'],
            [OperationTimedOutException::forSearch('search'), NoSqlCode::SearchTimedOut, DeadlineExceeded::class, '[NS_6303] search ran past its time limit on the server; its results would be partial.'],
            [RejectedException::forRequest(command: 'bulk', errorType: 'es_rejected_execution_exception', retryAfterSeconds: 0), NoSqlCode::SearchRejected, ResourceExhausted::class, '[NS_6304] bulk was refused: the search cluster has no capacity for it now; nothing ran.'],
            [IndexNotFoundException::forRequest('get', 'no such index [o]'), NoSqlCode::IndexNotFound, NotFound::class, '[NS_6305] get failed: the index or alias does not exist.'],
            [ArgumentException::invalidSearch('scan', 'rule.', $cause), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] scan: rule.'],
            [UnexpectedReplyException::forSearch(command: 'count', expected: 'a count', reply: 7), NoSqlCode::UnexpectedSearchReply, Protocol::class, '[NS_6307] The reply to count is not a count: it is int.'],
            [ConnectionException::searchConnectionFailed('http://s:9200', $cause), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] Could not connect to the search cluster at "http://s:9200".'],
            [ConnectionException::searchUnreachable('get', $cause), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] get could not reach the search cluster: no host answered.'],
            [ConnectionException::searchRefused('get'), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] get failed: the search cluster refused the credentials.'],
            [ConnectionException::searchConnectionLost('index', $cause), NoSqlCode::ConnectionLost, Runtime::class, '[NS_6201] The connection to the search cluster broke while index ran; the server may or may not have run it.'],
        ];

        foreach ($cases as [$error, $code, $family, $message]) {
            self::assertContains(NoSqlException::class, class_implements($error), $message);
            self::assertContains($family, class_implements($error), $message);
            self::assertSame($code, $error->errorCode, $message);
            self::assertSame($message, $error->getMessage());
        }
    }

    #[Test]
    public function theServersTextAndTheDetailsStayInTheProperties(): void
    {
        $failed = CommandFailedException::forSearchError(command: 'search', status: 400, errorType: 'parsing_exception', reply: 'unknown query [secret]');
        $bulk = SearchBulkFailedException::forFailures(new SearchBulkResult(created: 2, failed: 1), [1 => 'version_conflict_engine_exception']);
        $rejected = RejectedException::forRequest(command: 'bulk', errorType: 'es_rejected_execution_exception', retryAfterSeconds: 0);
        $conflict = VersionConflictException::forRequest('create', '[1042]: version conflict');
        $missing = IndexNotFoundException::forRequest('get', 'no such index [tenant-7]');

        self::assertSame(['search', 'unknown query [secret]', 400, 'parsing_exception'], [$failed->command, $failed->reply, $failed->serverCode, $failed->errorType]);
        self::assertStringNotContainsString('secret', $failed->getMessage());
        self::assertSame([2, [1 => 'version_conflict_engine_exception']], [$bulk->result?->created, $bulk->failures]);
        self::assertSame([1, 'es_rejected_execution_exception', 'bulk'], [$rejected->retryAfterSeconds, $rejected->errorType, $rejected->command]);
        self::assertSame(['create', '[1042]: version conflict'], [$conflict->command, $conflict->reply]);
        self::assertStringNotContainsString('1042', $conflict->getMessage());
        self::assertSame(['get', 'no such index [tenant-7]'], [$missing->command, $missing->reply]);
        self::assertStringNotContainsString('tenant', $missing->getMessage());
        self::assertSame('search', OperationTimedOutException::forSearch('search')->command);
        self::assertSame('', RejectedException::forRequest(command: 'bulk', errorType: 'Not_A_Type', retryAfterSeconds: null)->errorType);
        self::assertSame('', CommandFailedException::forSearchError(command: 'search', status: 400, errorType: 'Bad Type', reply: '')->errorType);
    }
}
