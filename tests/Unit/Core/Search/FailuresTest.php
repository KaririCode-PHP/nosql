<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Core\Search;

use KaririCode\NoSql\Core\Search\Failures;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\RejectedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\ValueObject\SearchResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Failures::class)]
#[Group('fail-closed')]
final class FailuresTest extends TestCase
{
    #[Test]
    public function eachStatusBecomesItsCodedException(): void
    {
        $error = static fn(string $type, string $reason = 'why'): array => ['error' => ['type' => $type, 'reason' => $reason]];

        $cases = [
            [401, $error('security_exception'), ConnectionException::class, NoSqlCode::ConnectionFailed],
            [404, $error('index_not_found_exception'), IndexNotFoundException::class, NoSqlCode::IndexNotFound],
            [409, $error('version_conflict_engine_exception'), VersionConflictException::class, NoSqlCode::VersionConflict],
            [429, $error('es_rejected_execution_exception'), RejectedException::class, NoSqlCode::SearchRejected],
            [408, [], OperationTimedOutException::class, NoSqlCode::SearchTimedOut],
            [504, [], OperationTimedOutException::class, NoSqlCode::SearchTimedOut],
            [404, $error('resource_not_found_exception'), CommandFailedException::class, NoSqlCode::SearchRequestFailed],
            [400, $error('parsing_exception'), CommandFailedException::class, NoSqlCode::SearchRequestFailed],
            [500, [], CommandFailedException::class, NoSqlCode::SearchRequestFailed],
        ];

        foreach ($cases as [$status, $body, $class, $code]) {
            $failure = Failures::of('search', new SearchResponse($status), $body);

            self::assertInstanceOf($class, $failure, (string) $status);
            self::assertSame($code, $failure->errorCode, (string) $status);
        }
    }

    #[Test]
    public function theReasonIsKeptAndTheTypeNamed(): void
    {
        $failure = Failures::of('search', new SearchResponse(400), ['error' => ['type' => 'parsing_exception', 'reason' => 'unknown query [nope]']]);

        self::assertInstanceOf(SearchRequestFailedException::class, $failure);
        self::assertSame(['search', 400, 'parsing_exception', 'unknown query [nope]'], [$failure->command, $failure->serverCode, $failure->errorType, $failure->reply]);

        $text = Failures::of('resolveAlias', new SearchResponse(500), ['error' => 'alias [x] missing']);
        self::assertInstanceOf(SearchRequestFailedException::class, $text);
        self::assertSame(['', 'alias [x] missing'], [$text->errorType, $text->reply]);
    }

    #[Test]
    public function aRejectionCarriesTheRetryAfterAndItsType(): void
    {
        $failure = Failures::of('bulk', new SearchResponse(status: 429, retryAfterSeconds: 7), ['error' => ['type' => 'circuit_breaking_exception']]);

        self::assertInstanceOf(RejectedException::class, $failure);
        self::assertSame([7, 'circuit_breaking_exception', 'bulk'], [$failure->retryAfterSeconds, $failure->errorType, $failure->command]);

        $plain = Failures::of('bulk', new SearchResponse(429), ['error' => ['type' => 'Not A Type']]);
        self::assertInstanceOf(RejectedException::class, $plain);
        self::assertSame([null, ''], [$plain->retryAfterSeconds, $plain->errorType]);
    }

    #[Test]
    public function theTypeComesOnlyFromAnErrorObject(): void
    {
        self::assertSame('parsing_exception', Failures::type(['error' => ['type' => 'parsing_exception']]));
        self::assertSame('', Failures::type(['error' => 'alias [x] missing']));
        self::assertSame('', Failures::type(['error' => ['type' => 7]]));
        self::assertSame('', Failures::type(['found' => false]));
    }
}
