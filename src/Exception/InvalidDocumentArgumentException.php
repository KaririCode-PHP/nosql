<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\ValidationException;
use Throwable;

// ── Exception: InvalidDocumentArgumentException ──────────────────────
// A MongoDB argument refused before sending (code 6226).
// ─────────────────────────────────────────────────────────────────────

/**
 * A name, document or option MongoDB would refuse, caught before it is
 * sent.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-022): a kariricode/contract Validation failure, code NS_6226
 * (NoSqlCode::InvalidDocumentArgument). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * ArgumentException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Core\Document\GridFsBucket;
 * use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
 * use KaririCode\NoSql\Exception\InvalidDocumentArgumentException;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
 *
 * $connection = new MongoDbConnection(new DocumentConnectionParams(database: 'shop'));
 * try {
 *     new GridFsBucket($connection, 'old invoices');
 * } catch (InvalidDocumentArgumentException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::InvalidDocumentArgument);
 * ```
 *
 * References: ADR-017; ADR-018; KaririCode Specification 4.8.1 §8.4;
 * ADR-006, ADR-022.
 *
 * @api
 */
final class InvalidDocumentArgumentException extends ValidationException implements ArgumentException
{
    /** The command, as the package names it: a Redis command, a MongoDB operation or a search API. */
    public private(set) string $command = '';

    private function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct(errorCode: NoSqlCode::InvalidDocumentArgument, message: $message, previous: $previous);
    }

    public static function timeLimitBelowOneMillisecond(string $command): self
    {
        $failure = new self($command . ': the time limit must be at least 1 millisecond.');
        $failure->command = $command;

        return $failure;
    }

    public static function negativeLimitOrSkip(): self
    {
        $failure = new self('find: the limit and the skip must be 0 or more.');
        $failure->command = 'find';

        return $failure;
    }

    public static function emptyHint(): self
    {
        $failure = new self('find: the hint must name an index.');
        $failure->command = 'find';

        return $failure;
    }

    public static function indexName(): self
    {
        $failure = new self('createIndex: the index name must be 1 to 127 bytes, with no NUL.');
        $failure->command = 'createIndex';

        return $failure;
    }

    public static function negativeExpiry(): self
    {
        $failure = new self('createIndex: the expiry must be 0 or more seconds.');
        $failure->command = 'createIndex';

        return $failure;
    }

    public static function noDocuments(): self
    {
        $failure = new self('insertMany: the documents must be a list of at least one.');
        $failure->command = 'insertMany';

        return $failure;
    }

    public static function pipelineNotStages(): self
    {
        $failure = new self('aggregate: the pipeline must be a list of stages, each an array.');
        $failure->command = 'aggregate';

        return $failure;
    }

    public static function afterOrUpsertOnDelete(): self
    {
        $failure = new self('findOneAndDelete: it returns the deleted document: After and an upsert do not apply.');
        $failure->command = 'findOneAndDelete';

        return $failure;
    }

    public static function indexWithoutKeys(): self
    {
        $failure = new self('createIndex: an index needs at least one key.');
        $failure->command = 'createIndex';

        return $failure;
    }

    public static function indexNotDroppable(): self
    {
        $failure = new self('dropIndex: the name must be one index other than "_id_"; "*" would drop them all.');
        $failure->command = 'dropIndex';

        return $failure;
    }

    public static function commandWithoutName(): self
    {
        $failure = new self('runCommand: the command must start with its name, a key of letters, digits and "_".');
        $failure->command = 'runCommand';

        return $failure;
    }

    public static function nestedTransaction(): self
    {
        $failure = new self('transaction: transactions do not nest: this client already runs in one.');
        $failure->command = 'transaction';

        return $failure;
    }

    public static function noBulkOperations(): self
    {
        $failure = new self('bulkWrite: the operations must be a list of at least one.');
        $failure->command = 'bulkWrite';

        return $failure;
    }

    public static function notABulkOperation(): self
    {
        $failure = new self('bulkWrite: each operation must be a BulkOperation.');
        $failure->command = 'bulkWrite';

        return $failure;
    }

    public static function notAStream(string $command): self
    {
        $failure = new self($command . ': the file must be an open stream.');
        $failure->command = $command;

        return $failure;
    }

    public static function collectionName(string $command): self
    {
        $failure = new self($command . ': a collection name must be 1 to 255 bytes of UTF-8, with no NUL or "$", outside "system.".');
        $failure->command = $command;

        return $failure;
    }

    public static function fieldPath(string $command): self
    {
        $failure = new self($command . ': a field path must be 1 to 1024 bytes of UTF-8, with no NUL, and not start with "$".');
        $failure->command = $command;

        return $failure;
    }

    public static function bucketName(string $command): self
    {
        $failure = new self($command . ': a bucket name must be 1 to 64 letters, digits, ".", "_" or "-".');
        $failure->command = $command;

        return $failure;
    }

    public static function refusedByLibrary(string $command, Throwable $previous): self
    {
        $failure = new self($command . ': the MongoDB library refused an argument before sending it; the previous exception says which.', $previous);
        $failure->command = $command;

        return $failure;
    }
}
