<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Exception;

use KaririCode\Exception\ErrorCodeTable;
use KaririCode\NoSql\Enum\ReplyShape;
use Closure;
use KaririCode\NoSql\Exception\BulkWriteFailedException;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\DocumentCommandFailedException;
use KaririCode\NoSql\Exception\DocumentTimedOutException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\Exception\FileNotFoundException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;
use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
use KaririCode\NoSql\Exception\MasterNotResolvedException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\RejectedException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\SearchTimedOutException;
use KaririCode\NoSql\Exception\TransactionCommitUnknownException;
use KaririCode\NoSql\Exception\UnexpectedDocumentReplyException;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\Exception\WriteConcernException;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use KaririCode\NoSql\ValueObject\SearchBulkResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What a failure keeps and what its message leaves out: the server's text,
 * which can repeat keys, ids, documents and arguments, stays in `$reply`;
 * an error reply is named by its kind, a search error by its status and
 * type, an unexpected reply by its size; the driver's exception stays the
 * previous one (E-047, ADR-006, ADR-022).
 */
#[CoversClass(KeyValueCommandFailedException::class)]
#[CoversClass(DocumentCommandFailedException::class)]
#[CoversClass(SearchRequestFailedException::class)]
#[CoversClass(DuplicateKeyException::class)]
#[CoversClass(WriteConcernException::class)]
#[CoversClass(BulkWriteFailedException::class)]
#[CoversClass(SearchBulkFailedException::class)]
#[CoversClass(RejectedException::class)]
#[CoversClass(VersionConflictException::class)]
#[CoversClass(IndexNotFoundException::class)]
#[CoversClass(UnexpectedDocumentReplyException::class)]
#[CoversClass(UnexpectedKeyValueReplyException::class)]
#[CoversClass(UnexpectedSearchReplyException::class)]
#[CoversClass(NoSqlCode::class)]
final class ServerTextTest extends TestCase
{
    #[Test]
    public function theCauseIsKeptAsThePreviousException(): void
    {
        $cause = new RuntimeException('Connection refused');

        self::assertSame($cause, ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: 'h:1', previous: $cause)->getPrevious());
        self::assertSame($cause, MasterNotResolvedException::bySentinels(service: 's', sentinels: 1, previous: $cause)->getPrevious());
        self::assertNull(ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: 'h:1')->getPrevious());
        self::assertSame($cause, DocumentTimedOutException::forCommand('find', $cause)->getPrevious());
        self::assertSame($cause, TransactionCommitUnknownException::afterRetries($cause)->getPrevious());
        self::assertSame($cause, FileNotFoundException::inBucket('delete', 'fs', $cause)->getPrevious());
        self::assertSame($cause, InvalidDocumentArgumentException::refusedByLibrary('find', $cause)->getPrevious());
    }

    #[Test]
    #[DataProvider('errorReplies')]
    #[Group('fail-closed')]
    public function anErrorReplyIsNamedByItsKindAndItsTextStaysOutOfTheMessage(string $reply, string $kind): void
    {
        $error = KeyValueCommandFailedException::errorReply('EVAL', $reply);
        $suffix = $kind === '' ? '' : " of kind {$kind}";

        self::assertSame("[NS_6260] EVAL failed: the server answered with an error reply{$suffix}.", $error->getMessage());
        self::assertSame(['EVAL', $reply, $kind], [$error->command, $error->reply, $error->kind]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function errorReplies(): iterable
    {
        yield 'an unknown command repeats its first arguments' => ["ERR unknown command 'JSON.SET', with args beginning with: 'user:1' '\$' '{\"email\":\"ana@example.com\"}' ", 'ERR'];
        yield 'NOGROUP repeats the key' => ["NOGROUP No such key 'orders' or consumer group 'billing'", 'NOGROUP'];
        yield 'a type error' => ['WRONGTYPE Operation against a key holding the wrong kind of value', 'WRONGTYPE'];
        yield 'a kind and nothing else' => ['ERR', 'ERR'];
        yield 'a kind with an underscore' => ['BUSY_SCRIPT a script is running', 'BUSY_SCRIPT'];
        yield 'a kind with a digit' => ['E2BIG too large', 'E2BIG'];
        yield 'a script error without a kind' => ['the value ana@example.com is refused', ''];
        yield 'a first word in mixed case' => ['Err value refused', ''];
        yield 'a space before the first word' => [' ERR value refused', ''];
        yield 'a first word joined to its text' => ['ERR:value refused', ''];
        yield 'a first word over 32 characters' => [str_repeat('A', 33) . ' value', ''];
        yield 'control characters' => ["ERR boom\r\n[NS_0000] forged line", 'ERR'];
        yield 'an empty reply' => ['', ''];
    }

    #[Test]
    #[Group('fail-closed')]
    public function theServersTextStaysOutOfTheMessageAndInTheProperties(): void
    {
        $cause = new RuntimeException('E11000 dup key: { email: "ana@example.com" }', 11000);

        $duplicate = DuplicateKeyException::forCommand('insertOne', $cause->getMessage(), $cause);
        $concern = WriteConcernException::forCommand('updateOne', 64, 'waiting for replication timed out', $cause);
        $server = DocumentCommandFailedException::serverError('updateOne', 'BadValue', new RuntimeException('unknown operator: $nope ana@example.com', 2));

        self::assertStringNotContainsString('ana@example.com', $duplicate->getMessage() . $concern->getMessage() . $server->getMessage());
        self::assertSame(['insertOne', $cause->getMessage(), $cause], [$duplicate->command, $duplicate->reply, $duplicate->getPrevious()]);
        self::assertSame(['updateOne', 'waiting for replication timed out', 64, $cause], [$concern->command, $concern->reply, $concern->serverCode, $concern->getPrevious()]);
        self::assertSame(['updateOne', 'unknown operator: $nope ana@example.com', 2, 'BadValue'], [$server->command, $server->reply, $server->serverCode, $server->codeName]);
        self::assertSame('[NS_6220] updateOne failed: the server answered with error 2 (BadValue).', $server->getMessage());
    }

    #[Test]
    public function aCodeNameThatIsNotAnIdentifierStaysOut(): void
    {
        $error = DocumentCommandFailedException::serverError('ping', "Bad\nName", new RuntimeException('x', 8));

        self::assertSame('[NS_6220] ping failed: the server answered with error 8.', $error->getMessage());
        self::assertSame('', $error->codeName);
    }

    #[Test]
    public function aCodeThatIsNotAnIntegerIsReportedAsZero(): void
    {
        $pdo = new \PDOException('SQLSTATE[HY000]');
        (new \ReflectionProperty(\Exception::class, 'code'))->setValue($pdo, 'HY000');

        $error = DocumentCommandFailedException::serverError('ping', '', $pdo);

        self::assertSame(0, $error->serverCode);
        self::assertSame('[NS_6220] ping failed: the server answered with error 0.', $error->getMessage());
    }

    #[Test]
    public function aBulkFailureKeepsWhatTookEffect(): void
    {
        $cause = new RuntimeException('boom', 50);
        $result = new BulkWriteResult(1, 2, 3, 4, 5, [0 => 'a'], [7 => 'b']);
        $bulk = BulkWriteFailedException::forFailures('insertMany', $result, [1 => 11000, 3 => 11000], $cause);
        $driver = DocumentCommandFailedException::driverError('rename', $cause);

        self::assertSame('[NS_6223] insertMany failed for 2 of its operations; the counts of the result say what took effect.', $bulk->getMessage());
        self::assertSame(['insertMany', $result, [1 => 11000, 3 => 11000], $cause], [$bulk->command, $bulk->result, $bulk->failures, $bulk->getPrevious()]);
        self::assertSame(['rename', 'boom', 0, $cause], [$driver->command, $driver->reply, $driver->serverCode, $driver->getPrevious()]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aLongReplyIsDescribedBySizeNotRepeated(): void
    {
        $error = UnexpectedKeyValueReplyException::forCommand(command: 'GET', expected: ReplyShape::NullableString, reply: [str_repeat('secret', 100)]);

        self::assertSame('[NS_6261] The reply to GET is not a string or nil: it is an array of 1 elements.', $error->getMessage());
        self::assertSame(['GET', ReplyShape::NullableString], [$error->command, $error->expected]);
        self::assertStringNotContainsString('secret', UnexpectedKeyValueReplyException::forCommand(command: 'X', expected: ReplyShape::Integer, reply: 'secret')->getMessage());
        self::assertSame('[NS_6261] The reply to X is not an integer: it is a string of 6 bytes.', UnexpectedKeyValueReplyException::forCommand(command: 'X', expected: ReplyShape::Integer, reply: 'secret')->getMessage());
    }

    /** @return iterable<string, array{Closure(): NoSqlException, string}> */
    public static function repliesOfTheWrongShape(): iterable
    {
        yield 'a document string' => [static fn(): NoSqlException => UnexpectedDocumentReplyException::forCommand(command: 'find', expected: ReplyShape::Integer, reply: 'abc'), '[NS_6228] The reply to find is not an integer: it is a string of 3 bytes.'];
        yield 'a document array' => [static fn(): NoSqlException => UnexpectedDocumentReplyException::forCommand(command: 'find', expected: ReplyShape::Integer, reply: [1, 2]), '[NS_6228] The reply to find is not an integer: it is an array of 2 elements.'];
        yield 'a document float' => [static fn(): NoSqlException => UnexpectedDocumentReplyException::forCommand(command: 'find', expected: ReplyShape::Integer, reply: 0.5), '[NS_6228] The reply to find is not an integer: it is float.'];
        yield 'a search string' => [static fn(): NoSqlException => UnexpectedSearchReplyException::forRequest(command: 'search', expected: ReplyShape::Integer, reply: 'abcd'), '[NS_6307] The reply to search is not an integer: it is a string of 4 bytes.'];
        yield 'a search array' => [static fn(): NoSqlException => UnexpectedSearchReplyException::forRequest(command: 'search', expected: ReplyShape::Integer, reply: [1, 2, 3]), '[NS_6307] The reply to search is not an integer: it is an array of 3 elements.'];
        yield 'a search null' => [static fn(): NoSqlException => UnexpectedSearchReplyException::forRequest(command: 'search', expected: ReplyShape::Integer, reply: null), '[NS_6307] The reply to search is not an integer: it is null.'];
        yield 'a search field' => [static fn(): NoSqlException => UnexpectedSearchReplyException::atField(command: 'search', field: 'hits', expected: ReplyShape::Integer, reply: [1]), '[NS_6307] The reply to search is not an integer at hits: it is an array of 1 elements.'];
    }

    /** @param Closure(): NoSqlException $build */
    #[Test]
    #[DataProvider('repliesOfTheWrongShape')]
    #[Group('fail-closed')]
    public function aReplyOfTheWrongShapeIsDescribedByItsTypeAndSizeNeverRepeated(Closure $build, string $message): void
    {
        self::assertSame($message, $build()->getMessage());
    }

    #[Test]
    public function aSearchAnswerNamesTheFieldThatLacksItsShape(): void
    {
        $error = UnexpectedSearchReplyException::atField(command: 'count', field: 'count', expected: ReplyShape::Integer, reply: 'many');

        self::assertSame('[NS_6307] The reply to count is not an integer at count: it is a string of 4 bytes.', $error->getMessage());
        self::assertSame(['count', 'count', ReplyShape::Integer], [$error->command, $error->field, $error->expected]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theSearchServersTextAndTheDetailsStayInTheProperties(): void
    {
        $failed = SearchRequestFailedException::serverError(command: 'search', status: 400, errorType: 'parsing_exception', reply: 'unknown query [secret]');
        $gateway = SearchRequestFailedException::serverError(command: 'search', status: 502, errorType: 'Bad Gateway', reply: '');
        $partial = SearchRequestFailedException::partialAnswer(command: 'count', status: 200, errorType: 'Not_A_Type', reply: 'shard of [tenant-7] failed');
        $bulk = SearchBulkFailedException::forFailures(new SearchBulkResult(created: 2, failed: 1), [1 => 'version_conflict_engine_exception']);
        $rejected = RejectedException::forRequest(command: 'bulk', errorType: 'es_rejected_execution_exception', retryAfterSeconds: 0);
        $conflict = VersionConflictException::forRequest('create', '[1042]: version conflict');
        $missing = IndexNotFoundException::forRequest('get', 'no such index [tenant-7]');

        self::assertSame(['search', 'unknown query [secret]', 400, 'parsing_exception'], [$failed->command, $failed->reply, $failed->serverCode, $failed->errorType]);
        self::assertStringNotContainsString('secret', $failed->getMessage());
        self::assertSame('[NS_6300] search failed: the server answered 502.', $gateway->getMessage());
        self::assertSame('', $gateway->errorType);
        self::assertSame(['count', 'shard of [tenant-7] failed', 200, ''], [$partial->command, $partial->reply, $partial->serverCode, $partial->errorType]);
        self::assertSame('[NS_6300] count failed: not every shard answered, so its results would be partial.', $partial->getMessage());
        self::assertSame([2, [1 => 'version_conflict_engine_exception']], [$bulk->result?->created, $bulk->failures]);
        self::assertSame([1, 'es_rejected_execution_exception', 'bulk'], [$rejected->retryAfterSeconds, $rejected->errorType, $rejected->command]);
        self::assertSame(['create', '[1042]: version conflict'], [$conflict->command, $conflict->reply]);
        self::assertStringNotContainsString('1042', $conflict->getMessage());
        self::assertSame(['get', 'no such index [tenant-7]'], [$missing->command, $missing->reply]);
        self::assertStringNotContainsString('tenant', $missing->getMessage());
        self::assertSame('search', SearchTimedOutException::forRequest('search')->command);
        self::assertSame('', RejectedException::forRequest(command: 'bulk', errorType: 'Not_A_Type', retryAfterSeconds: null)->errorType);
        self::assertNull(RejectedException::forRequest(command: 'bulk', errorType: '', retryAfterSeconds: null)->retryAfterSeconds);
    }

    #[Test]
    public function theCodesFillTheBlockOfThePackage(): void
    {
        $table = new ErrorCodeTable(NoSqlCode::class);

        self::assertSame('NS', $table->prefix);
        self::assertSame([6200, 6399], [$table->block->first, $table->block->last]);
    }
}
