<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Document;

use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\BulkWriteFailedException;
use KaririCode\NoSql\Exception\CommandFailedException;
use KaririCode\NoSql\Exception\ConnectionException;
use KaririCode\NoSql\Exception\DuplicateKeyException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\OperationTimedOutException;
use KaririCode\NoSql\Exception\TransactionException;
use KaririCode\NoSql\Exception\WriteConcernException;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use MongoDB\Driver\Exception\AuthenticationException;
use MongoDB\Driver\Exception\BulkWriteException;
use MongoDB\Driver\Exception\CommandException;
use MongoDB\Driver\Exception\ConnectionException as DriverConnectionException;
use MongoDB\Driver\Exception\ConnectionTimeoutException;
use MongoDB\Driver\Exception\ExecutionTimeoutException;
use MongoDB\Driver\Exception\InvalidArgumentException;
use MongoDB\Driver\Exception\RuntimeException;
use MongoDB\Driver\Exception\ServerException;
use MongoDB\Driver\Exception\UnexpectedValueException;
use MongoDB\Driver\WriteError;
use MongoDB\Driver\WriteResult;
use MongoDB\Exception\UnsupportedException;
use Throwable;

// ── Document: Failures ───────────────────────────────────────────────
// Turns each exception of the MongoDB driver into a coded NoSqlException.
// ─────────────────────────────────────────────────────────────────────

/**
 * The one place where the driver's and the library's exceptions become
 * the package's: a duplicate key is 6221, a write concern that failed
 * 6222, a bulk write with refusals 6223 (with what took effect), a time
 * limit 6224, an argument refused before sending 6226, a server that
 * cannot be selected in time or refuses the credentials 6200, a socket
 * that breaks while an operation runs 6201, any other server error 6220
 * with its code and name. The
 * original exception is always the previous one, so its error labels
 * stay readable.
 *
 * Preconditions: `$error` came from the driver, the library or the
 * package.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw Failures::of(command: 'insertOne', error: $error, bulk: false); // DuplicateKeyException for code 11000
 *
 * References: ADR-006; ADR-017; MongoDB error codes.
 *
 * @internal
 */
final class Failures
{
    /** DuplicateKey, and the two codes of older servers for the same refusal. */
    private const array DUPLICATE_KEY = [11000, 11001, 12582];

    /** The driver's code when no server could be selected; a broken socket has another. */
    private const int SERVER_SELECTION_FAILURE = 13053;

    public static function of(string $command, Throwable $error, bool $bulk): NoSqlException
    {
        return match (true) {
            $error instanceof NoSqlException => $error,
            $error instanceof BulkWriteException => self::write(command: $command, error: $error, bulk: $bulk),
            $error instanceof ExecutionTimeoutException => OperationTimedOutException::forCommand($command, $error),
            $error instanceof CommandException => self::command($command, $error),
            $error instanceof ServerException => CommandFailedException::forServerError(command: $command, codeName: '', previous: $error),
            default => self::client($command, $error),
        };
    }

    /** The commit of a transaction that stays unconfirmed is 6225; anything else maps as usual. */
    public static function ofTransaction(Throwable $error): NoSqlException
    {
        return $error instanceof RuntimeException && $error->hasErrorLabel('UnknownTransactionCommitResult')
            ? TransactionException::commitUnknown($error)
            : self::of(command: 'transaction', error: $error, bulk: false);
    }

    private static function write(string $command, BulkWriteException $error, bool $bulk): NoSqlException
    {
        $result = $error->getWriteResult();
        $failures = self::failures($result);

        if ($bulk && $failures !== []) {
            return BulkWriteFailedException::forFailures(command: $command, result: self::partial($result), failures: $failures, previous: $error);
        }

        $first = self::firstWriteError($result);

        if ($first !== null) {
            return in_array(needle: $first->getCode(), haystack: self::DUPLICATE_KEY, strict: true)
                ? DuplicateKeyException::forCommand(command: $command, reply: $first->getMessage(), previous: $error)
                : CommandFailedException::forServerError(command: $command, codeName: '', previous: $error);
        }

        $concern = $result->getWriteConcernError();

        return $concern === null
            ? CommandFailedException::forServerError(command: $command, codeName: '', previous: $error)
            : WriteConcernException::forCommand(command: $command, serverCode: $concern->getCode(), reply: $concern->getMessage(), previous: $error);
    }

    /**
     * The server's error code of each refused operation, by its position.
     *
     * @return array<int, int>
     */
    private static function failures(WriteResult $result): array
    {
        $errors = $result->getWriteErrors();
        $failures = [];

        foreach (array_keys($errors) as $key) {
            if ($errors[$key] instanceof WriteError) {
                $failures[$errors[$key]->getIndex()] = $errors[$key]->getCode();
            }
        }

        return $failures;
    }

    private static function firstWriteError(WriteResult $result): ?WriteError
    {
        $errors = $result->getWriteErrors();

        return isset($errors[0]) && $errors[0] instanceof WriteError ? $errors[0] : null;
    }

    private static function command(string $command, CommandException $error): NoSqlException
    {
        return CommandFailedException::forServerError(command: $command, codeName: self::codeName($error), previous: $error);
    }

    /** The name the server gave its error code, when the reply carries one. */
    private static function codeName(CommandException $error): string
    {
        $fields = (array) $error->getResultDocument();

        return isset($fields['codeName']) && is_string($fields['codeName']) ? $fields['codeName'] : '';
    }

    /** Failures that happen before or around the server: the connection, an argument, the library. */
    private static function client(string $command, Throwable $error): NoSqlException
    {
        return match (true) {
            $error instanceof AuthenticationException,
            $error instanceof ConnectionTimeoutException && $error->getCode() === self::SERVER_SELECTION_FAILURE => ConnectionException::documentUnreachable($command, $error),
            $error instanceof DriverConnectionException => ConnectionException::documentConnectionLost($command, $error),
            $error instanceof InvalidArgumentException,
            $error instanceof UnexpectedValueException,
            $error instanceof UnsupportedException => ArgumentException::invalidDocument(
                command: $command,
                rule: 'the MongoDB library refused an argument before sending it; the previous exception says which.',
                previous: $error,
            ),
            default => CommandFailedException::forDriverError($command, $error),
        };
    }

    private static function partial(WriteResult $result): BulkWriteResult
    {
        return new BulkWriteResult(
            insertedCount: $result->getInsertedCount(),
            matchedCount: $result->getMatchedCount(),
            modifiedCount: $result->getModifiedCount(),
            deletedCount: $result->getDeletedCount(),
            upsertedCount: $result->getUpsertedCount(),
            upsertedIds: $result->getUpsertedIds(),
        );
    }

}
