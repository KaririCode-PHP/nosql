<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Contract\Document;

use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\ValueObject\AggregateOptions;
use KaririCode\NoSql\ValueObject\BulkOperation;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
use KaririCode\NoSql\ValueObject\FindOptions;
use KaririCode\NoSql\ValueObject\IndexOptions;
use KaririCode\NoSql\ValueObject\UpdateResult;
use MongoDB\Builder\Pipeline;

// ── Contract: DocumentClient ─────────────────────────────────────────
// The operations of MongoDB's CRUD specification on one database.
// ─────────────────────────────────────────────────────────────────────

/**
 * Inserts, reads, updates, deletes, aggregations, indexes, commands and
 * transactions on the collections of one database, under the names the
 * MongoDB CRUD specification gives them (ADR-002). Documents go in and
 * come back as PHP arrays; BSON values (ObjectId, UTCDateTime,
 * Decimal128) stay the driver's objects. A field named like a number
 * ("42") comes back under an integer key, as PHP stores such keys. Every failure is a coded
 * NoSqlException: a duplicate key (6221), a write concern not satisfied
 * (6222), a partial bulk write (6223), a time limit passed (6224), an
 * argument the server or the library refuses (6226), any other server
 * error (6220).
 *
 * Preconditions: collection names MongoDB accepts (1 to 255 bytes, no
 * NUL, no "$", not "system."); updates with operators or a pipeline;
 * replacements without operators.
 *
 * Thread-safety: one operation at a time per connection.
 *
 * Side effects: network I/O; writes change the database.
 *
 * Example:
 *
 * ```php
 * // illustrative: needs a running MongoDB server and ext-mongodb
 * use KaririCode\NoSql\Core\Document\MongoDocumentClient;
 * use KaririCode\NoSql\Core\Driver\Document\MongoDbConnection;
 * use KaririCode\NoSql\ValueObject\DocumentConnectionParams;
 *
 * $mongo = new MongoDocumentClient(new MongoDbConnection(new DocumentConnectionParams(database: 'shop')));
 *
 * $id = $mongo->insertOne('users', ['email' => 'ana@example.com', 'active' => true]);
 * $mongo->updateOne('users', ['_id' => $id], ['$set' => ['active' => false]]);
 * $user = $mongo->findOne('users', ['_id' => $id]);
 * assert($user !== null && $user['active'] === false);
 * ```
 *
 * References: ADR-002; ADR-017; MongoDB CRUD specification.
 *
 * @api
 */
interface DocumentClient
{
    // ── Writes ───────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $document
     *
     * @return mixed the `_id`, generated when the document has none
     */
    public function insertOne(string $collection, array $document): mixed;

    /**
     * @param list<array<string, mixed>> $documents
     *
     * @return list<mixed> the `_id` of each document, in order
     */
    public function insertMany(string $collection, array $documents, bool $ordered = true): array;

    /**
     * @param array<string, mixed>                            $filter
     * @param array<string, mixed>|list<array<string, mixed>> $update operators, or an update pipeline
     */
    public function updateOne(string $collection, array $filter, array $update, bool $upsert = false): UpdateResult;

    /**
     * @param array<string, mixed>                            $filter
     * @param array<string, mixed>|list<array<string, mixed>> $update operators, or an update pipeline
     */
    public function updateMany(string $collection, array $filter, array $update, bool $upsert = false): UpdateResult;

    /**
     * @param array<string, mixed> $filter
     * @param array<string, mixed> $replacement
     */
    public function replaceOne(string $collection, array $filter, array $replacement, bool $upsert = false): UpdateResult;

    /**
     * @param array<string, mixed> $filter
     *
     * @return int the documents deleted: 0 or 1
     */
    public function deleteOne(string $collection, array $filter): int;

    /**
     * @param array<string, mixed> $filter
     *
     * @return int the documents deleted
     */
    public function deleteMany(string $collection, array $filter): int;

    /**
     * @param list<BulkOperation> $operations
     */
    public function bulkWrite(string $collection, array $operations, bool $ordered = true): BulkWriteResult;

    // ── Reads ────────────────────────────────────────────────────────────

    /**
     * @param array<string, mixed> $filter
     *
     * @return array<array-key, mixed>|null
     */
    public function findOne(string $collection, array $filter = [], ?FindOptions $options = null): ?array;

    /**
     * The query runs when iteration starts, and later batches arrive as
     * it goes on: read them before the transaction or the connection
     * that ran it ends.
     *
     * @param array<string, mixed> $filter
     *
     * @return iterable<int, array<array-key, mixed>>
     */
    public function find(string $collection, array $filter = [], ?FindOptions $options = null): iterable;

    /**
     * @param array<string, mixed> $filter
     */
    public function countDocuments(string $collection, array $filter = []): int;

    /** The count the collection's metadata holds, without a scan; it may be off after an unclean shutdown. */
    public function estimatedDocumentCount(string $collection): int;

    /**
     * @param array<string, mixed> $filter
     *
     * @return list<mixed>
     */
    public function distinct(string $collection, string $field, array $filter = []): array;

    /**
     * Runs like find: when iteration starts.
     *
     * @param list<array<string, mixed>>|Pipeline $pipeline stages as arrays, or the library's builder
     *
     * @return iterable<int, array<array-key, mixed>>
     */
    public function aggregate(string $collection, array|Pipeline $pipeline, ?AggregateOptions $options = null): iterable;

    // ── Find and modify ──────────────────────────────────────────────────

    /**
     * @param array<string, mixed>                            $filter
     * @param array<string, mixed>|list<array<string, mixed>> $update operators, or an update pipeline
     *
     * @return array<array-key, mixed>|null
     */
    public function findOneAndUpdate(string $collection, array $filter, array $update, ?FindAndModifyOptions $options = null): ?array;

    /**
     * @param array<string, mixed> $filter
     * @param array<string, mixed> $replacement
     *
     * @return array<array-key, mixed>|null
     */
    public function findOneAndReplace(string $collection, array $filter, array $replacement, ?FindAndModifyOptions $options = null): ?array;

    /**
     * @param array<string, mixed> $filter
     *
     * @return array<array-key, mixed>|null
     */
    public function findOneAndDelete(string $collection, array $filter, ?FindAndModifyOptions $options = null): ?array;

    // ── Indexes and collections ──────────────────────────────────────────

    /**
     * @param array<string, int|string> $keys field => 1, -1 or an index type such as "text"
     *
     * @return string the name of the index
     */
    public function createIndex(string $collection, array $keys, ?IndexOptions $options = null): string;

    public function dropIndex(string $collection, string $name): void;

    /** @return list<array<array-key, mixed>> the index documents, `_id_` among them */
    public function listIndexes(string $collection): array;

    /** @return list<string> */
    public function listCollectionNames(): array;

    public function createCollection(string $collection): void;

    public function dropCollection(string $collection): void;

    // ── Commands and transactions ────────────────────────────────────────

    /**
     * Any command of the database, for what the typed operations lack.
     * The driver reads a command that opens a cursor (find, aggregate,
     * listIndexes, listCollections) to the end and returns its
     * documents; any other command returns its reply, alone in the list.
     *
     * @param array<string, mixed> $command
     *
     * @return list<array<array-key, mixed>> the reply, or the documents of the cursor it opened
     */
    public function runCommand(array $command): array;

    /**
     * Runs `$work` in a transaction on a client bound to its session,
     * committing when it returns and aborting when it throws. MongoDB's
     * transient errors are retried for up to two minutes, `$work`
     * included, so it must not have effects outside the database.
     *
     * @template T
     *
     * @param callable(DocumentClient): T $work
     *
     * @return T
     */
    public function transaction(callable $work): mixed;
}
