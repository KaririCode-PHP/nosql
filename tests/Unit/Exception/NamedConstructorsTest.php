<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Tests\Unit\Exception;

use JsonException;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\BulkWriteFailedException;
use KaririCode\NoSql\Exception\ConnectionFailedException;
use KaririCode\NoSql\Exception\ConnectionLostException;
use KaririCode\NoSql\Exception\ConnectionNotFoundException;
use KaririCode\NoSql\Exception\DocumentCommandFailedException;
use KaririCode\NoSql\Exception\DocumentTimedOutException;
use KaririCode\NoSql\Exception\DriverUnavailableException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\Exception\FileNotFoundException;
use KaririCode\NoSql\Exception\IndexNotFoundException;
use KaririCode\NoSql\Exception\InvalidCommandArgumentException;
use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;
use KaririCode\NoSql\Exception\InvalidOptionException;
use KaririCode\NoSql\Exception\InvalidSearchArgumentException;
use KaririCode\NoSql\Exception\KeyValueCommandFailedException;
use KaririCode\NoSql\Exception\MasterNotResolvedException;
use KaririCode\NoSql\Exception\NoSqlCode;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\RefusedUnderPrefixException;
use KaririCode\NoSql\Exception\RejectedException;
use KaririCode\NoSql\Exception\SearchBulkFailedException;
use KaririCode\NoSql\Exception\SearchRequestFailedException;
use KaririCode\NoSql\Exception\SearchTimedOutException;
use KaririCode\NoSql\Exception\TransactionAbortedException;
use KaririCode\NoSql\Exception\TransactionCommitUnknownException;
use KaririCode\NoSql\Exception\TransactionFailedException;
use KaririCode\NoSql\Exception\UnexpectedDocumentReplyException;
use KaririCode\NoSql\Exception\UnexpectedKeyValueReplyException;
use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;
use KaririCode\NoSql\Exception\VersionConflictException;
use KaririCode\NoSql\Exception\WriteConcernException;
use KaririCode\NoSql\Exception\WrongConnectionTypeException;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use KaririCode\NoSql\ValueObject\SearchBulkResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;

/**
 * Each named constructor of each final exception: its code, its family,
 * its message and its typed data (KaririCode Specification 4.8.1 §8.4,
 * ADR-022). A message states the rule and repeats no value it was given
 * (E-047).
 */
#[CoversClass(ConnectionFailedException::class)]
#[CoversClass(ConnectionLostException::class)]
#[CoversClass(MasterNotResolvedException::class)]
#[CoversClass(DocumentCommandFailedException::class)]
#[CoversClass(DuplicateKeyException::class)]
#[CoversClass(WriteConcernException::class)]
#[CoversClass(BulkWriteFailedException::class)]
#[CoversClass(DocumentTimedOutException::class)]
#[CoversClass(TransactionCommitUnknownException::class)]
#[CoversClass(InvalidDocumentArgumentException::class)]
#[CoversClass(FileNotFoundException::class)]
#[CoversClass(UnexpectedDocumentReplyException::class)]
#[CoversClass(KeyValueCommandFailedException::class)]
#[CoversClass(UnexpectedKeyValueReplyException::class)]
#[CoversClass(TransactionFailedException::class)]
#[CoversClass(TransactionAbortedException::class)]
#[CoversClass(InvalidCommandArgumentException::class)]
#[CoversClass(RefusedUnderPrefixException::class)]
#[CoversClass(SearchRequestFailedException::class)]
#[CoversClass(VersionConflictException::class)]
#[CoversClass(SearchBulkFailedException::class)]
#[CoversClass(SearchTimedOutException::class)]
#[CoversClass(RejectedException::class)]
#[CoversClass(IndexNotFoundException::class)]
#[CoversClass(InvalidSearchArgumentException::class)]
#[CoversClass(UnexpectedSearchReplyException::class)]
#[CoversClass(InvalidOptionException::class)]
#[CoversClass(DriverUnavailableException::class)]
#[CoversClass(ConnectionNotFoundException::class)]
#[CoversClass(WrongConnectionTypeException::class)]
#[CoversClass(NoSqlCode::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): NoSqlException, NoSqlCode, class-string, string, array<string, mixed>}> */
    public static function constructors(): iterable
    {
        yield 'ConnectionFailedException::toKeyValueStore' => [static fn(): NoSqlException => ConnectionFailedException::toKeyValueStore(driver: 'phpredis', endpoint: 'cache.internal:6379', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] Could not connect to the key-value store at "cache.internal:6379" through phpredis.', ['driver' => 'phpredis', 'endpoint' => 'cache.internal:6379']];
        yield 'ConnectionFailedException::toSearchCluster' => [static fn(): NoSqlException => ConnectionFailedException::toSearchCluster(endpoint: 'cache.internal:6379', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] Could not connect to the search cluster at "cache.internal:6379".', ['endpoint' => 'cache.internal:6379']];
        yield 'ConnectionFailedException::searchUnreachable' => [static fn(): NoSqlException => ConnectionFailedException::searchUnreachable(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] GET could not reach the search cluster: no host answered.', ['command' => 'GET']];
        yield 'ConnectionFailedException::searchNotSent' => [static fn(): NoSqlException => ConnectionFailedException::searchNotSent(command: 'index', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] index was not sent to the search cluster: a circuit breaker of the transport is open.', ['command' => 'index']];
        yield 'ConnectionFailedException::credentialsRefused' => [static fn(): NoSqlException => ConnectionFailedException::credentialsRefused(command: 'GET'), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] GET failed: the search cluster refused the credentials.', ['command' => 'GET']];
        yield 'ConnectionFailedException::toDocumentStore' => [static fn(): NoSqlException => ConnectionFailedException::toDocumentStore(endpoint: 'cache.internal:6379', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] Could not connect to MongoDB at "cache.internal:6379" through mongodb/mongodb.', ['endpoint' => 'cache.internal:6379']];
        yield 'ConnectionFailedException::documentUnreachable' => [static fn(): NoSqlException => ConnectionFailedException::documentUnreachable(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionFailed, Runtime::class, '[NS_6200] GET could not reach MongoDB: no server was selected in time, or the credentials or TLS were refused.', ['command' => 'GET']];
        yield 'ConnectionLostException::whileRunning' => [static fn(): NoSqlException => ConnectionLostException::whileRunning(driver: 'phpredis', command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionLost, Runtime::class, '[NS_6201] The connection through phpredis broke while GET ran; the store may or may not have run it.', ['driver' => 'phpredis', 'command' => 'GET']];
        yield 'ConnectionLostException::searchWrite' => [static fn(): NoSqlException => ConnectionLostException::searchWrite(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionLost, Runtime::class, '[NS_6201] The connection to the search cluster broke while GET ran; the server may or may not have run it.', ['command' => 'GET']];
        yield 'ConnectionLostException::documentCommand' => [static fn(): NoSqlException => ConnectionLostException::documentCommand(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::ConnectionLost, Runtime::class, '[NS_6201] The connection to MongoDB broke while GET ran; the server may or may not have run it.', ['command' => 'GET']];
        yield 'MasterNotResolvedException::bySentinels' => [static fn(): NoSqlException => MasterNotResolvedException::bySentinels(service: 'mymaster', sentinels: 3, previous: new RuntimeException('no such command', 59)), NoSqlCode::MasterNotResolved, Runtime::class, '[NS_6202] None of the 3 Sentinels named a master for "mymaster".', ['service' => 'mymaster', 'sentinels' => 3]];
        yield 'DocumentCommandFailedException::serverError' => [static fn(): NoSqlException => DocumentCommandFailedException::serverError(command: 'GET', codeName: 'CommandNotFound', previous: new RuntimeException('no such command', 59)), NoSqlCode::DocumentCommandFailed, Runtime::class, '[NS_6220] GET failed: the server answered with error 59 (CommandNotFound).', ['command' => 'GET']];
        yield 'DocumentCommandFailedException::driverError' => [static fn(): NoSqlException => DocumentCommandFailedException::driverError(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::DocumentCommandFailed, Runtime::class, '[NS_6220] GET failed in the MongoDB driver.', ['command' => 'GET', 'reply' => 'no such command']];
        yield 'DuplicateKeyException::forCommand' => [static fn(): NoSqlException => DuplicateKeyException::forCommand(command: 'GET', reply: 'WRONGTYPE Operation against a key holding the wrong kind of value', previous: new RuntimeException('no such command', 59)), NoSqlCode::DuplicateKey, Conflict::class, '[NS_6221] GET failed: the write would repeat a value of a unique index.', ['command' => 'GET', 'reply' => 'WRONGTYPE Operation against a key holding the wrong kind of value']];
        yield 'WriteConcernException::forCommand' => [static fn(): NoSqlException => WriteConcernException::forCommand(command: 'GET', serverCode: 64, reply: 'WRONGTYPE Operation against a key holding the wrong kind of value', previous: new RuntimeException('no such command', 59)), NoSqlCode::WriteConcernFailed, Runtime::class, '[NS_6222] GET ran on the primary, but its write concern failed with error 64; the write may still replicate.', ['command' => 'GET', 'serverCode' => 64, 'reply' => 'WRONGTYPE Operation against a key holding the wrong kind of value']];
        yield 'BulkWriteFailedException::forFailures' => [static fn(): NoSqlException => BulkWriteFailedException::forFailures(command: 'GET', result: new BulkWriteResult(1, 0, 0, 0, 0), failures: [2 => 11000], previous: new RuntimeException('no such command', 59)), NoSqlCode::BulkWriteFailed, Runtime::class, '[NS_6223] GET failed for 1 of its operations; the counts of the result say what took effect.', []];
        yield 'DocumentTimedOutException::forCommand' => [static fn(): NoSqlException => DocumentTimedOutException::forCommand(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::OperationTimedOut, DeadlineExceeded::class, '[NS_6224] GET ran past its time limit on the server.', ['command' => 'GET']];
        yield 'TransactionCommitUnknownException::afterRetries' => [static fn(): NoSqlException => TransactionCommitUnknownException::afterRetries(previous: new RuntimeException('no such command', 59)), NoSqlCode::TransactionCommitUnknown, Runtime::class, '[NS_6225] The transaction ran, but MongoDB did not confirm its commit after the retries; it may or may not have been applied.', []];
        yield 'InvalidDocumentArgumentException::timeLimitBelowOneMillisecond' => [static fn(): NoSqlException => InvalidDocumentArgumentException::timeLimitBelowOneMillisecond(command: 'GET'), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] GET: the time limit must be at least 1 millisecond.', ['command' => 'GET']];
        yield 'InvalidDocumentArgumentException::negativeLimitOrSkip' => [static fn(): NoSqlException => InvalidDocumentArgumentException::negativeLimitOrSkip(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] find: the limit and the skip must be 0 or more.', ['command' => 'find']];
        yield 'InvalidDocumentArgumentException::emptyHint' => [static fn(): NoSqlException => InvalidDocumentArgumentException::emptyHint(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] find: the hint must name an index.', ['command' => 'find']];
        yield 'InvalidDocumentArgumentException::indexName' => [static fn(): NoSqlException => InvalidDocumentArgumentException::indexName(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] createIndex: the index name must be 1 to 127 bytes, with no NUL.', ['command' => 'createIndex']];
        yield 'InvalidDocumentArgumentException::negativeExpiry' => [static fn(): NoSqlException => InvalidDocumentArgumentException::negativeExpiry(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] createIndex: the expiry must be 0 or more seconds.', ['command' => 'createIndex']];
        yield 'InvalidDocumentArgumentException::noDocuments' => [static fn(): NoSqlException => InvalidDocumentArgumentException::noDocuments(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] insertMany: the documents must be a list of at least one.', ['command' => 'insertMany']];
        yield 'InvalidDocumentArgumentException::pipelineNotStages' => [static fn(): NoSqlException => InvalidDocumentArgumentException::pipelineNotStages(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] aggregate: the pipeline must be a list of stages, each an array.', ['command' => 'aggregate']];
        yield 'InvalidDocumentArgumentException::afterOrUpsertOnDelete' => [static fn(): NoSqlException => InvalidDocumentArgumentException::afterOrUpsertOnDelete(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] findOneAndDelete: it returns the deleted document: After and an upsert do not apply.', ['command' => 'findOneAndDelete']];
        yield 'InvalidDocumentArgumentException::indexWithoutKeys' => [static fn(): NoSqlException => InvalidDocumentArgumentException::indexWithoutKeys(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] createIndex: an index needs at least one key.', ['command' => 'createIndex']];
        yield 'InvalidDocumentArgumentException::indexNotDroppable' => [static fn(): NoSqlException => InvalidDocumentArgumentException::indexNotDroppable(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] dropIndex: the name must be one index other than "_id_"; "*" would drop them all.', ['command' => 'dropIndex']];
        yield 'InvalidDocumentArgumentException::commandWithoutName' => [static fn(): NoSqlException => InvalidDocumentArgumentException::commandWithoutName(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] runCommand: the command must start with its name, a key of letters, digits and "_".', ['command' => 'runCommand']];
        yield 'InvalidDocumentArgumentException::nestedTransaction' => [static fn(): NoSqlException => InvalidDocumentArgumentException::nestedTransaction(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] transaction: transactions do not nest: this client already runs in one.', ['command' => 'transaction']];
        yield 'InvalidDocumentArgumentException::noBulkOperations' => [static fn(): NoSqlException => InvalidDocumentArgumentException::noBulkOperations(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] bulkWrite: the operations must be a list of at least one.', ['command' => 'bulkWrite']];
        yield 'InvalidDocumentArgumentException::notABulkOperation' => [static fn(): NoSqlException => InvalidDocumentArgumentException::notABulkOperation(), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] bulkWrite: each operation must be a BulkOperation.', ['command' => 'bulkWrite']];
        yield 'InvalidDocumentArgumentException::notAStream' => [static fn(): NoSqlException => InvalidDocumentArgumentException::notAStream(command: 'GET'), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] GET: the file must be an open stream.', ['command' => 'GET']];
        yield 'InvalidDocumentArgumentException::collectionName' => [static fn(): NoSqlException => InvalidDocumentArgumentException::collectionName(command: 'GET'), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] GET: a collection name must be 1 to 255 bytes of UTF-8, with no NUL or "$", outside "system.".', ['command' => 'GET']];
        yield 'InvalidDocumentArgumentException::fieldPath' => [static fn(): NoSqlException => InvalidDocumentArgumentException::fieldPath(command: 'GET'), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] GET: a field path must be 1 to 1024 bytes of UTF-8, with no NUL, and not start with "$".', ['command' => 'GET']];
        yield 'InvalidDocumentArgumentException::bucketName' => [static fn(): NoSqlException => InvalidDocumentArgumentException::bucketName(command: 'GET'), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] GET: a bucket name must be 1 to 64 letters, digits, ".", "_" or "-".', ['command' => 'GET']];
        yield 'InvalidDocumentArgumentException::refusedByLibrary' => [static fn(): NoSqlException => InvalidDocumentArgumentException::refusedByLibrary(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::InvalidDocumentArgument, Validation::class, '[NS_6226] GET: the MongoDB library refused an argument before sending it; the previous exception says which.', ['command' => 'GET']];
        yield 'FileNotFoundException::inBucket' => [static fn(): NoSqlException => FileNotFoundException::inBucket(command: 'GET', bucket: 'fs', previous: new RuntimeException('no such command', 59)), NoSqlCode::FileNotFound, NotFound::class, '[NS_6227] GET: the bucket "fs" holds no file with that id.', ['command' => 'GET', 'bucket' => 'fs']];
        yield 'UnexpectedDocumentReplyException::forCommand' => [static fn(): NoSqlException => UnexpectedDocumentReplyException::forCommand(command: 'GET', expected: ReplyShape::Integer, reply: null), NoSqlCode::UnexpectedDocumentReply, Runtime::class, '[NS_6228] The reply to GET is not an integer: it is null.', []];
        yield 'KeyValueCommandFailedException::errorReply' => [static fn(): NoSqlException => KeyValueCommandFailedException::errorReply(command: 'GET', reply: 'WRONGTYPE Operation against a key holding the wrong kind of value'), NoSqlCode::CommandFailed, Runtime::class, '[NS_6260] GET failed: the server answered with an error reply of kind WRONGTYPE.', []];
        yield 'UnexpectedKeyValueReplyException::forCommand' => [static fn(): NoSqlException => UnexpectedKeyValueReplyException::forCommand(command: 'GET', expected: ReplyShape::Integer, reply: null), NoSqlCode::UnexpectedReply, Runtime::class, '[NS_6261] The reply to GET is not an integer: it is null.', []];
        yield 'TransactionFailedException::queuedCommandFailed' => [static fn(): NoSqlException => TransactionFailedException::queuedCommandFailed(queued: 3, previous: KeyValueCommandFailedException::errorReply('EXEC', 'ERR boom')), NoSqlCode::TransactionFailed, Runtime::class, '[NS_6262] A command queued in the transaction failed; EXEC ran the other commands of the 3, and Redis does not roll them back.', ['queued' => 3]];
        yield 'TransactionAbortedException::watchedKeyChanged' => [static fn(): NoSqlException => TransactionAbortedException::watchedKeyChanged(), NoSqlCode::TransactionAborted, Runtime::class, '[NS_6263] The transaction did not run: a watched key changed before EXEC.', []];
        yield 'InvalidCommandArgumentException::negativeMaxLength' => [static fn(): NoSqlException => InvalidCommandArgumentException::negativeMaxLength(), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] MAXLEN: the maximum length must not be negative.', ['command' => 'MAXLEN']];
        yield 'InvalidCommandArgumentException::countBelowOne' => [static fn(): NoSqlException => InvalidCommandArgumentException::countBelowOne(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: the count must be at least 1.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::negativeBlock' => [static fn(): NoSqlException => InvalidCommandArgumentException::negativeBlock(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: the time to block must not be negative.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::negativeOffset' => [static fn(): NoSqlException => InvalidCommandArgumentException::negativeOffset(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: the offset must not be negative.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::commandName' => [static fn(): NoSqlException => InvalidCommandArgumentException::commandName(), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] Command: the name must start with a letter and hold only letters, digits, "_" or "-".', ['command' => 'Command']];
        yield 'InvalidCommandArgumentException::argumentsNotAList' => [static fn(): NoSqlException => InvalidCommandArgumentException::argumentsNotAList(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: the arguments must be a list, in protocol order.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::notANumber' => [static fn(): NoSqlException => InvalidCommandArgumentException::notANumber(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: NaN is not a number Redis accepts.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::unsupportedArgument' => [static fn(): NoSqlException => InvalidCommandArgumentException::unsupportedArgument(command: 'GET', type: 'stdClass'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: an argument must be a string, an integer, a float or a Key; got stdClass.', ['command' => 'GET', 'type' => 'stdClass']];
        yield 'InvalidCommandArgumentException::negativeMinIdleTime' => [static fn(): NoSqlException => InvalidCommandArgumentException::negativeMinIdleTime(), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] XCLAIM: the minimum idle time must not be negative.', ['command' => 'XCLAIM']];
        yield 'InvalidCommandArgumentException::scriptSha1' => [static fn(): NoSqlException => InvalidCommandArgumentException::scriptSha1(), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] EVALSHA: the script id must be a SHA1 of 40 hexadecimal digits.', ['command' => 'EVALSHA']];
        yield 'InvalidCommandArgumentException::infoSection' => [static fn(): NoSqlException => InvalidCommandArgumentException::infoSection(), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] INFO: the section name must hold only letters, digits and "_".', ['command' => 'INFO']];
        yield 'InvalidCommandArgumentException::emptyTransaction' => [static fn(): NoSqlException => InvalidCommandArgumentException::emptyTransaction(), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] MULTI: a transaction needs at least one command.', ['command' => 'MULTI']];
        yield 'InvalidCommandArgumentException::negativeTimeout' => [static fn(): NoSqlException => InvalidCommandArgumentException::negativeTimeout(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: the timeout must be 0 or more seconds.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noKeys' => [static fn(): NoSqlException => InvalidCommandArgumentException::noKeys(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one key is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noFields' => [static fn(): NoSqlException => InvalidCommandArgumentException::noFields(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one field is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noValues' => [static fn(): NoSqlException => InvalidCommandArgumentException::noValues(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one value is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noMembers' => [static fn(): NoSqlException => InvalidCommandArgumentException::noMembers(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one member is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noIds' => [static fn(): NoSqlException => InvalidCommandArgumentException::noIds(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one id is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noSha1s' => [static fn(): NoSqlException => InvalidCommandArgumentException::noSha1s(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one SHA1 is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noPairs' => [static fn(): NoSqlException => InvalidCommandArgumentException::noPairs(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one pair is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::noStreams' => [static fn(): NoSqlException => InvalidCommandArgumentException::noStreams(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: at least one stream is required.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::weightPerKey' => [static fn(): NoSqlException => InvalidCommandArgumentException::weightPerKey(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: give one weight per source key.', ['command' => 'GET']];
        yield 'InvalidCommandArgumentException::ttlBelowOneSecond' => [static fn(): NoSqlException => InvalidCommandArgumentException::ttlBelowOneSecond(), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] SET: the TTL must be at least 1 second.', ['command' => 'SET']];
        yield 'InvalidCommandArgumentException::scoreBound' => [static fn(): NoSqlException => InvalidCommandArgumentException::scoreBound(command: 'GET'), NoSqlCode::InvalidArgument, Validation::class, '[NS_6264] GET: a score bound is -inf, +inf or a number, with "(" before it to exclude it.', ['command' => 'GET']];
        yield 'RefusedUnderPrefixException::forCommand' => [static fn(): NoSqlException => RefusedUnderPrefixException::forCommand(command: 'GET', prefix: 'app:'), NoSqlCode::RefusedUnderPrefix, Validation::class, '[NS_6265] GET is refused while the client works under the key prefix "app:": it reaches every key of the database, not only the prefixed ones.', ['command' => 'GET', 'prefix' => 'app:']];
        yield 'SearchRequestFailedException::serverError' => [static fn(): NoSqlException => SearchRequestFailedException::serverError(command: 'GET', status: 400, errorType: 'parsing_exception', reply: 'WRONGTYPE Operation against a key holding the wrong kind of value'), NoSqlCode::SearchRequestFailed, Runtime::class, '[NS_6300] GET failed: the server answered 400 (parsing_exception).', []];
        yield 'SearchRequestFailedException::partialAnswer' => [static fn(): NoSqlException => SearchRequestFailedException::partialAnswer(command: 'GET', status: 200, errorType: 'search_context_missing_exception', reply: 'WRONGTYPE Operation against a key holding the wrong kind of value'), NoSqlCode::SearchRequestFailed, Runtime::class, '[NS_6300] GET failed: not every shard answered (search_context_missing_exception), so its results would be partial.', []];
        yield 'VersionConflictException::forRequest' => [static fn(): NoSqlException => VersionConflictException::forRequest(command: 'GET', reply: 'WRONGTYPE Operation against a key holding the wrong kind of value'), NoSqlCode::VersionConflict, Conflict::class, '[NS_6301] GET failed: the document already exists or changed since it was read.', ['command' => 'GET', 'reply' => 'WRONGTYPE Operation against a key holding the wrong kind of value']];
        yield 'SearchBulkFailedException::forFailures' => [static fn(): NoSqlException => SearchBulkFailedException::forFailures(result: new SearchBulkResult(failed: 1), failures: [2 => 'mapper_parsing_exception']), NoSqlCode::SearchBulkFailed, Runtime::class, '[NS_6302] bulk failed for 1 of its actions; the counts of the result say what took effect.', []];
        yield 'SearchTimedOutException::forRequest' => [static fn(): NoSqlException => SearchTimedOutException::forRequest(command: 'GET'), NoSqlCode::SearchTimedOut, DeadlineExceeded::class, '[NS_6303] GET ran past its time limit on the server; its results would be partial.', ['command' => 'GET']];
        yield 'RejectedException::forRequest' => [static fn(): NoSqlException => RejectedException::forRequest(command: 'GET', errorType: 'parsing_exception', retryAfterSeconds: 30), NoSqlCode::SearchRejected, ResourceExhausted::class, '[NS_6304] GET was refused: the search cluster has no capacity for it now; nothing ran.', []];
        yield 'IndexNotFoundException::forRequest' => [static fn(): NoSqlException => IndexNotFoundException::forRequest(command: 'GET', reply: 'WRONGTYPE Operation against a key holding the wrong kind of value'), NoSqlCode::IndexNotFound, NotFound::class, '[NS_6305] GET failed: the index or alias does not exist.', ['command' => 'GET', 'reply' => 'WRONGTYPE Operation against a key holding the wrong kind of value']];
        yield 'InvalidSearchArgumentException::refusedByTransport' => [static fn(): NoSqlException => InvalidSearchArgumentException::refusedByTransport(command: 'GET', previous: new RuntimeException('no such command', 59)), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: the HTTP transport refused to send the request; the previous exception says why.', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::seqNoWithoutPrimaryTerm' => [static fn(): NoSqlException => InvalidSearchArgumentException::seqNoWithoutPrimaryTerm(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] write: ifSeqNo and ifPrimaryTerm go together.', ['command' => 'write']];
        yield 'InvalidSearchArgumentException::invalidSeqNoOrPrimaryTerm' => [static fn(): NoSqlException => InvalidSearchArgumentException::invalidSeqNoOrPrimaryTerm(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] write: ifSeqNo must be 0 or more and ifPrimaryTerm 1 or more.', ['command' => 'write']];
        yield 'InvalidSearchArgumentException::requestMethod' => [static fn(): NoSqlException => InvalidSearchArgumentException::requestMethod(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] request: the method must be GET, HEAD, POST, PUT or DELETE.', ['command' => 'request']];
        yield 'InvalidSearchArgumentException::requestPath' => [static fn(): NoSqlException => InvalidSearchArgumentException::requestPath(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] request: the path must start with "/" and hold no "..", "?", "#", space or control character.', ['command' => 'request']];
        yield 'InvalidSearchArgumentException::requestContentType' => [static fn(): NoSqlException => InvalidSearchArgumentException::requestContentType(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] request: the content type must be application/json or application/x-ndjson.', ['command' => 'request']];
        yield 'InvalidSearchArgumentException::requestOperation' => [static fn(): NoSqlException => InvalidSearchArgumentException::requestOperation(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] request: the operation must be a name of letters, digits and "_".', ['command' => 'request']];
        yield 'InvalidSearchArgumentException::safeOnlyForPost' => [static fn(): NoSqlException => InvalidSearchArgumentException::safeOnlyForPost(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] request: only a POST is marked safe: GET and HEAD are safe already, PUT and DELETE change the cluster.', ['command' => 'request']];
        yield 'InvalidSearchArgumentException::queryParameterNotString' => [static fn(): NoSqlException => InvalidSearchArgumentException::queryParameterNotString(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] request: the query parameters must be strings.', ['command' => 'request']];
        yield 'InvalidSearchArgumentException::indexName' => [static fn(): NoSqlException => InvalidSearchArgumentException::indexName(command: 'GET'), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: a name of an index, alias or template is lowercase, 1 to 255 bytes, not "." or "..", does not start with "-", "_" or "+", and holds no wildcard, comma, space or any of \\ / ? " < > | # : %.', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::documentId' => [static fn(): NoSqlException => InvalidSearchArgumentException::documentId(command: 'GET'), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: an id is 1 to 512 bytes of UTF-8, and not "." or "..".', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::target' => [static fn(): NoSqlException => InvalidSearchArgumentException::target(command: 'GET'), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: the target must be one or more index, alias or pattern names; a pattern may hold "*".', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::noIds' => [static fn(): NoSqlException => InvalidSearchArgumentException::noIds(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] mget: the ids must be a list of at least one string.', ['command' => 'mget']];
        yield 'InvalidSearchArgumentException::noBulkActions' => [static fn(): NoSqlException => InvalidSearchArgumentException::noBulkActions(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] bulk: the actions must be a list of at least one.', ['command' => 'bulk']];
        yield 'InvalidSearchArgumentException::notABulkAction' => [static fn(): NoSqlException => InvalidSearchArgumentException::notABulkAction(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] bulk: each action must be a SearchBulkAction.', ['command' => 'bulk']];
        yield 'InvalidSearchArgumentException::bodyNotAnObject' => [static fn(): NoSqlException => InvalidSearchArgumentException::bodyNotAnObject(command: 'GET'), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: a body must be a JSON object: an array with string keys.', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::bodyNotEncodable' => [static fn(): NoSqlException => InvalidSearchArgumentException::bodyNotEncodable(command: 'GET', previous: new JsonException('Malformed UTF-8 characters', JSON_ERROR_UTF8)), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: the body must encode as JSON: valid UTF-8, no resource, no NaN or infinity.', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::pageSize' => [static fn(): NoSqlException => InvalidSearchArgumentException::pageSize(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] scan: the page size is 1 to 10000 and takes the place of size and from in the body.', ['command' => 'scan']];
        yield 'InvalidSearchArgumentException::emptyQuery' => [static fn(): NoSqlException => InvalidSearchArgumentException::emptyQuery(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] deleteByQuery: the query must not be empty; to delete every document, ask for match_all.', ['command' => 'deleteByQuery']];
        yield 'InvalidSearchArgumentException::noAliasActions' => [static fn(): NoSqlException => InvalidSearchArgumentException::noAliasActions(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] updateAliases: the actions must be a list of at least one.', ['command' => 'updateAliases']];
        yield 'InvalidSearchArgumentException::notAnAliasAction' => [static fn(): NoSqlException => InvalidSearchArgumentException::notAnAliasAction(), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] updateAliases: each action must be an AliasAction.', ['command' => 'updateAliases']];
        yield 'InvalidSearchArgumentException::docAsUpsertOutsideUpdate' => [static fn(): NoSqlException => InvalidSearchArgumentException::docAsUpsertOutsideUpdate(command: 'GET'), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: docAsUpsert applies to update only.', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::sequenceNumberOnCreate' => [static fn(): NoSqlException => InvalidSearchArgumentException::sequenceNumberOnCreate(command: 'GET'), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: a sequence number names a version of an existing document: create takes none.', ['command' => 'GET']];
        yield 'InvalidSearchArgumentException::documentNotAnObject' => [static fn(): NoSqlException => InvalidSearchArgumentException::documentNotAnObject(command: 'GET'), NoSqlCode::InvalidSearchArgument, Validation::class, '[NS_6306] GET: the document, changes, mappings or template must be a JSON object: an array with string keys.', ['command' => 'GET']];
        yield 'UnexpectedSearchReplyException::forRequest' => [static fn(): NoSqlException => UnexpectedSearchReplyException::forRequest(command: 'GET', expected: ReplyShape::Integer, reply: null, previous: new RuntimeException('no such command', 59)), NoSqlCode::UnexpectedSearchReply, Runtime::class, '[NS_6307] The reply to GET is not an integer: it is null.', []];
        yield 'UnexpectedSearchReplyException::atField' => [static fn(): NoSqlException => UnexpectedSearchReplyException::atField(command: 'GET', field: '_source', expected: ReplyShape::Integer, reply: null), NoSqlCode::UnexpectedSearchReply, Runtime::class, '[NS_6307] The reply to GET is not an integer at _source: it is null.', []];
        yield 'InvalidOptionException::noSentinels' => [static fn(): NoSqlException => InvalidOptionException::noSentinels(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "sentinel.sentinels" must list at least one Sentinel address.', ['option' => 'sentinel.sentinels']];
        yield 'InvalidOptionException::sentinelAddress' => [static fn(): NoSqlException => InvalidOptionException::sentinelAddress(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "sentinel.sentinels" must hold "host:port" addresses, with ports from 1 to 65535.', ['option' => 'sentinel.sentinels']];
        yield 'InvalidOptionException::sentinelService' => [static fn(): NoSqlException => InvalidOptionException::sentinelService(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "sentinel.service" must hold only letters, digits, ".", "_" or "-".', ['option' => 'sentinel.service']];
        yield 'InvalidOptionException::sentinelUsername' => [static fn(): NoSqlException => InvalidOptionException::sentinelUsername(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "sentinel.username" must not be empty or hold spaces or control characters.', ['option' => 'sentinel.username']];
        yield 'InvalidOptionException::usernameWithoutPassword' => [static fn(): NoSqlException => InvalidOptionException::usernameWithoutPassword('sentinel.username'), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "sentinel.username" needs a password: without one the connection would work as the default user. A user that Redis holds as nopass takes any.', ['option' => 'sentinel.username']];
        yield 'InvalidOptionException::connectionName' => [static fn(): NoSqlException => InvalidOptionException::connectionName(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "name" must be at most 64 letters, digits, ".", "_" or "-".', ['option' => 'name']];
        yield 'InvalidOptionException::unacknowledgedWrite' => [static fn(): NoSqlException => InvalidOptionException::unacknowledgedWrite(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "w" must be at least 1: an unacknowledged write hides its failures.', ['option' => 'w']];
        yield 'InvalidOptionException::writeConcernTag' => [static fn(): NoSqlException => InvalidOptionException::writeConcernTag(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "w" must be "majority" or a tag name of letters, digits, ".", "_" or "-".', ['option' => 'w']];
        yield 'InvalidOptionException::negativeWriteTimeout' => [static fn(): NoSqlException => InvalidOptionException::negativeWriteTimeout(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "timeoutMs" must be 0 or more milliseconds.', ['option' => 'timeoutMs']];
        yield 'InvalidOptionException::connectionStringRefused' => [static fn(): NoSqlException => InvalidOptionException::connectionStringRefused(previous: new RuntimeException('no such command', 59)), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must form a connection string the driver accepts; the previous exception says why.', ['option' => 'hosts']];
        yield 'InvalidOptionException::tlsCaFile' => [static fn(): NoSqlException => InvalidOptionException::tlsCaFile(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "tlsCaFile" must be a file path, and needs tls.', ['option' => 'tlsCaFile']];
        yield 'InvalidOptionException::noDocumentHosts' => [static fn(): NoSqlException => InvalidOptionException::noDocumentHosts(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must be a list of at least one host.', ['option' => 'hosts']];
        yield 'InvalidOptionException::documentHost' => [static fn(): NoSqlException => InvalidOptionException::documentHost(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must hold "host" or "host:port" entries, with a port from 1 to 65535 and none with srv.', ['option' => 'hosts']];
        yield 'InvalidOptionException::oneHostForSrvOrDirect' => [static fn(): NoSqlException => InvalidOptionException::oneHostForSrvOrDirect(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must hold exactly one host with srv or directConnection.', ['option' => 'hosts']];
        yield 'InvalidOptionException::directConnectionWithSrv' => [static fn(): NoSqlException => InvalidOptionException::directConnectionWithSrv(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "directConnection" cannot be used with srv.', ['option' => 'directConnection']];
        yield 'InvalidOptionException::databaseName' => [static fn(): NoSqlException => InvalidOptionException::databaseName(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "database" must be 1 to 63 characters, none of them a space, a control character or one of /\\."$*<>:|?.', ['option' => 'database']];
        yield 'InvalidOptionException::authSource' => [static fn(): NoSqlException => InvalidOptionException::authSource(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "authSource" must be a database name or "$external".', ['option' => 'authSource']];
        yield 'InvalidOptionException::replicaSet' => [static fn(): NoSqlException => InvalidOptionException::replicaSet(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "replicaSet" must be 1 to 64 letters, digits, ".", "_" or "-".', ['option' => 'replicaSet']];
        yield 'InvalidOptionException::documentUsername' => [static fn(): NoSqlException => InvalidOptionException::documentUsername(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "username" must not be empty or hold control characters.', ['option' => 'username']];
        yield 'InvalidOptionException::appName' => [static fn(): NoSqlException => InvalidOptionException::appName(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "appName" must be 1 to 128 printable ASCII characters.', ['option' => 'appName']];
        yield 'InvalidOptionException::secondsNotPositive' => [static fn(): NoSqlException => InvalidOptionException::secondsNotPositive(option: 'connectTimeout'), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "connectTimeout" must be a number of seconds above zero.', ['option' => 'connectTimeout']];
        yield 'InvalidOptionException::noSearchHosts' => [static fn(): NoSqlException => InvalidOptionException::noSearchHosts(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must be a list of at least one base URL.', ['option' => 'hosts']];
        yield 'InvalidOptionException::credentialsOverHttp' => [static fn(): NoSqlException => InvalidOptionException::credentialsOverHttp(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must use https to send credentials, unless the host is the loopback.', ['option' => 'hosts']];
        yield 'InvalidOptionException::searchHostUrl' => [static fn(): NoSqlException => InvalidOptionException::searchHostUrl(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must hold http or https URLs with a host, an optional port and path, and no credentials, query or fragment.', ['option' => 'hosts']];
        yield 'InvalidOptionException::searchHostName' => [static fn(): NoSqlException => InvalidOptionException::searchHostName(previous: new RuntimeException('no such command', 59)), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "hosts" must name each host by a host name or an IP address.', ['option' => 'hosts']];
        yield 'InvalidOptionException::apiKeyWithUsername' => [static fn(): NoSqlException => InvalidOptionException::apiKeyWithUsername(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "apiKey" cannot be used with a username.', ['option' => 'apiKey']];
        yield 'InvalidOptionException::searchUsername' => [static fn(): NoSqlException => InvalidOptionException::searchUsername(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "username" must not be empty or hold a colon or a control character.', ['option' => 'username']];
        yield 'InvalidOptionException::passwordWithoutUsername' => [static fn(): NoSqlException => InvalidOptionException::passwordWithoutUsername(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "password" needs a username.', ['option' => 'password']];
        yield 'InvalidOptionException::apiKeyEncoding' => [static fn(): NoSqlException => InvalidOptionException::apiKeyEncoding(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "apiKey" must be the encoded key the cluster returned.', ['option' => 'apiKey']];
        yield 'InvalidOptionException::keyValueHost' => [static fn(): NoSqlException => InvalidOptionException::keyValueHost(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "host" must be 1 to 255 characters, with no spaces or control characters.', ['option' => 'host']];
        yield 'InvalidOptionException::port' => [static fn(): NoSqlException => InvalidOptionException::port(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "port" must be between 1 and 65535.', ['option' => 'port']];
        yield 'InvalidOptionException::negativeDatabase' => [static fn(): NoSqlException => InvalidOptionException::negativeDatabase(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "database" must not be negative.', ['option' => 'database']];
        yield 'InvalidOptionException::keyValueUsername' => [static fn(): NoSqlException => InvalidOptionException::keyValueUsername(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "username" must not be empty or hold spaces or control characters.', ['option' => 'username']];
        yield 'InvalidOptionException::connectionNames' => [static fn(): NoSqlException => InvalidOptionException::connectionNames(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "connections" must be keyed by names of letters, digits, ".", "_" or "-", not only digits.', ['option' => 'connections']];
        yield 'InvalidOptionException::keyPrefix' => [static fn(): NoSqlException => InvalidOptionException::keyPrefix(), NoSqlCode::InvalidOption, Configuration::class, '[NS_6370] The option "prefix" must be at most 256 bytes, with no spaces or control characters.', ['option' => 'prefix']];
        yield 'DriverUnavailableException::phpRedis' => [static fn(): NoSqlException => DriverUnavailableException::phpRedis(), NoSqlCode::DriverUnavailable, Configuration::class, '[NS_6371] The phpredis driver needs the redis extension (phpredis 6.1 or later), which is not installed.', ['driver' => 'phpredis']];
        yield 'DriverUnavailableException::predis' => [static fn(): NoSqlException => DriverUnavailableException::predis(), NoSqlCode::DriverUnavailable, Configuration::class, '[NS_6371] The Predis driver needs predis/predis 3.0 or later, which is not installed.', ['driver' => 'Predis']];
        yield 'DriverUnavailableException::mongoDb' => [static fn(): NoSqlException => DriverUnavailableException::mongoDb(), NoSqlCode::DriverUnavailable, Configuration::class, '[NS_6371] The MongoDB driver needs ext-mongodb 2.5 or later and mongodb/mongodb 2.5 or later, which is not installed.', ['driver' => 'MongoDB']];
        yield 'ConnectionNotFoundException::forName' => [static fn(): NoSqlException => ConnectionNotFoundException::forName(name: 'cache'), NoSqlCode::ConnectionNotRegistered, NotFound::class, '[NS_6372] No connection is registered as "cache".', ['name' => 'cache']];
        yield 'WrongConnectionTypeException::notAConnection' => [static fn(): NoSqlException => WrongConnectionTypeException::notAConnection(name: 'cache', actual: 'stdClass'), NoSqlCode::WrongConnectionType, Configuration::class, '[NS_6373] The connection "cache" is stdClass, not a KaririCode\\NoSql\\Contract\\NoSqlConnection.', ['name' => 'cache', 'actual' => 'stdClass']];
        yield 'WrongConnectionTypeException::notKeyValue' => [static fn(): NoSqlException => WrongConnectionTypeException::notKeyValue(name: 'cache', actual: 'stdClass'), NoSqlCode::WrongConnectionType, Configuration::class, '[NS_6373] The connection "cache" is stdClass, not a key-value connection.', ['name' => 'cache', 'actual' => 'stdClass']];
        yield 'WrongConnectionTypeException::notDocument' => [static fn(): NoSqlException => WrongConnectionTypeException::notDocument(name: 'cache', actual: 'stdClass'), NoSqlCode::WrongConnectionType, Configuration::class, '[NS_6373] The connection "cache" is stdClass, not a document connection.', ['name' => 'cache', 'actual' => 'stdClass']];
        yield 'WrongConnectionTypeException::notSearch' => [static fn(): NoSqlException => WrongConnectionTypeException::notSearch(name: 'cache', actual: 'stdClass'), NoSqlCode::WrongConnectionType, Configuration::class, '[NS_6373] The connection "cache" is stdClass, not a search connection.', ['name' => 'cache', 'actual' => 'stdClass']];
    }

    /**
     * @param \Closure(): NoSqlException $build
     * @param class-string $family
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyMessageAndData(\Closure $build, NoSqlCode $code, string $family, string $message, array $data): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, (new ReflectionProperty($exception, $property))->getValue($exception), $property);
        }
    }
}
