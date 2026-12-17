<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Document;

use Closure;
use Generator;
use IteratorIterator;
use KaririCode\NoSql\Contract\Document\DocumentClient;
use KaririCode\NoSql\Contract\Document\DocumentConnection;
use KaririCode\NoSql\Enum\ReturnDocument;
use KaririCode\NoSql\Exception\ArgumentException;
use KaririCode\NoSql\Exception\NoSqlException;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\ValueObject\AggregateOptions;
use KaririCode\NoSql\ValueObject\BulkOperation;
use KaririCode\NoSql\ValueObject\BulkWriteResult;
use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
use KaririCode\NoSql\ValueObject\FindOptions;
use KaririCode\NoSql\ValueObject\IndexOptions;
use KaririCode\NoSql\ValueObject\UpdateResult;
use MongoDB\Builder\Pipeline;
use MongoDB\BulkWriteResult as LibraryBulkWriteResult;
use MongoDB\Collection;
use MongoDB\Driver\CursorInterface;
use MongoDB\Driver\Exception\Exception as DriverException;
use MongoDB\Driver\Exception\RuntimeException;
use MongoDB\Driver\Session;
use MongoDB\Operation\FindOneAndReplace;
use MongoDB\Operation\FindOneAndUpdate;
use MongoDB\UpdateResult as LibraryUpdateResult;
use Psr\EventDispatcher\EventDispatcherInterface;

use function MongoDB\with_transaction;

// ── Document: MongoDocumentClient ────────────────────────────────────
// The CRUD operations of MongoDB on one database, typed and coded.
// ─────────────────────────────────────────────────────────────────────

/**
 * The only DocumentClient: each operation checks its names, calls the
 * official library on the connection's database, turns the reply into a
 * PHP array or a result value, and reports one event (ADR-017). A client
 * built with a session sends every operation in it; `transaction()`
 * builds such a client for its work, lets the library retry MongoDB's
 * transient errors and ends the session when it returns (ADR-019).
 *
 * Preconditions: see DocumentClient.
 *
 * Thread-safety: immutable; one operation at a time per connection.
 *
 * Side effects: network I/O; writes change the database; dispatches one
 * PSR-14 event per operation when a dispatcher is set.
 *
 * Example:
 *
 *     $mongo = new MongoDocumentClient(new MongoDbConnection(new DocumentConnectionParams(database: 'shop')));
 *     $mongo->insertOne('orders', ['number' => 1042, 'status' => 'open']);
 *
 *     foreach ($mongo->find('orders', ['status' => 'open'], new FindOptions(limit: 10)) as $order) {
 *         // $order is an array; $order['_id'] a MongoDB\BSON\ObjectId
 *     }
 *
 * References: ADR-002; ADR-017; ADR-019; MongoDB CRUD specification.
 *
 * @api
 */
final readonly class MongoDocumentClient implements DocumentClient
{
    private Operations $operations;

    public function __construct(
        private DocumentConnection $connection,
        private ?EventDispatcherInterface $events = null,
        private ?Session $session = null,
    ) {
        $this->operations = new Operations($events);
    }

    // ── Writes ───────────────────────────────────────────────────────────

    #[\Override]
    public function insertOne(string $collection, array $document): mixed
    {
        $handle = $this->collection('insertOne', $collection);

        return $this->operations->run('insertOne', fn(): mixed => $handle->insertOne($document, $this->options())->getInsertedId());
    }

    #[\Override]
    public function insertMany(string $collection, array $documents, bool $ordered = true): array
    {
        $handle = $this->collection('insertMany', $collection);

        if ($documents === [] || !array_is_list($documents)) {
            throw ArgumentException::invalidDocument('insertMany', 'the documents must be a list of at least one.');
        }

        $ids = $this->operations->run(
            command: 'insertMany',
            operation: fn(): array => $handle->insertMany($documents, [...$this->options(), 'ordered' => $ordered])->getInsertedIds(),
            bulk: true,
        );

        return Replies::values($ids);
    }

    #[\Override]
    public function updateOne(string $collection, array $filter, array $update, bool $upsert = false): UpdateResult
    {
        $handle = $this->collection('updateOne', $collection);

        return $this->updated('updateOne', fn(): LibraryUpdateResult => $handle->updateOne(filter: $filter, update: $update, options: [...$this->options(), 'upsert' => $upsert]));
    }

    #[\Override]
    public function updateMany(string $collection, array $filter, array $update, bool $upsert = false): UpdateResult
    {
        $handle = $this->collection('updateMany', $collection);

        return $this->updated('updateMany', fn(): LibraryUpdateResult => $handle->updateMany(filter: $filter, update: $update, options: [...$this->options(), 'upsert' => $upsert]));
    }

    #[\Override]
    public function replaceOne(string $collection, array $filter, array $replacement, bool $upsert = false): UpdateResult
    {
        $handle = $this->collection('replaceOne', $collection);

        return $this->updated('replaceOne', fn(): LibraryUpdateResult => $handle->replaceOne(filter: $filter, replacement: $replacement, options: [...$this->options(), 'upsert' => $upsert]));
    }

    #[\Override]
    public function deleteOne(string $collection, array $filter): int
    {
        $handle = $this->collection('deleteOne', $collection);

        return $this->operations->run('deleteOne', fn(): int => $handle->deleteOne($filter, $this->options())->getDeletedCount());
    }

    #[\Override]
    public function deleteMany(string $collection, array $filter): int
    {
        $handle = $this->collection('deleteMany', $collection);

        return $this->operations->run('deleteMany', fn(): int => $handle->deleteMany($filter, $this->options())->getDeletedCount());
    }

    #[\Override]
    public function bulkWrite(string $collection, array $operations, bool $ordered = true): BulkWriteResult
    {
        $handle = $this->collection('bulkWrite', $collection);
        $models = self::models($operations);

        $result = $this->operations->run(
            command: 'bulkWrite',
            operation: fn(): LibraryBulkWriteResult => $handle->bulkWrite($models, [...$this->options(), 'ordered' => $ordered]),
            bulk: true,
        );

        return new BulkWriteResult(
            insertedCount: $result->getInsertedCount(),
            matchedCount: $result->getMatchedCount(),
            modifiedCount: $result->getModifiedCount(),
            deletedCount: $result->getDeletedCount(),
            upsertedCount: $result->getUpsertedCount(),
            insertedIds: $result->getInsertedIds(),
            upsertedIds: $result->getUpsertedIds(),
        );
    }

    // ── Reads ────────────────────────────────────────────────────────────

    #[\Override]
    public function findOne(string $collection, array $filter = [], ?FindOptions $options = null): ?array
    {
        $handle = $this->collection('findOne', $collection);
        $settings = [...$this->options(), ...Settings::find($options)];

        $document = $this->operations->run('findOne', fn(): array|object|null => $handle->findOne($filter, $settings));

        return $document === null ? null : Replies::document('findOne', $document);
    }

    #[\Override]
    public function find(string $collection, array $filter = [], ?FindOptions $options = null): iterable
    {
        $handle = $this->collection('find', $collection);
        $settings = [...$this->options(), ...Settings::find($options)];

        return $this->documents('find', fn(): CursorInterface => $handle->find($filter, $settings));
    }

    #[\Override]
    public function countDocuments(string $collection, array $filter = []): int
    {
        $handle = $this->collection('countDocuments', $collection);

        return $this->operations->run('countDocuments', fn(): int => $handle->countDocuments($filter, $this->options()));
    }

    #[\Override]
    public function estimatedDocumentCount(string $collection): int
    {
        $handle = $this->collection('estimatedDocumentCount', $collection);

        return $this->operations->run('estimatedDocumentCount', fn(): int => $handle->estimatedDocumentCount($this->options()));
    }

    #[\Override]
    public function distinct(string $collection, string $field, array $filter = []): array
    {
        $handle = $this->collection('distinct', $collection);
        Names::field('distinct', $field);

        return Replies::values($this->operations->run('distinct', fn(): array => $handle->distinct(fieldName: $field, filter: $filter, options: $this->options())));
    }

    #[\Override]
    public function aggregate(string $collection, array|Pipeline $pipeline, ?AggregateOptions $options = null): iterable
    {
        $handle = $this->collection('aggregate', $collection);

        if (is_array($pipeline) && (!array_is_list($pipeline) || array_filter($pipeline, is_array(...)) !== $pipeline)) {
            throw ArgumentException::invalidDocument('aggregate', 'the pipeline must be a list of stages, each an array.');
        }

        $settings = [...$this->options(), ...Settings::aggregate($options)];

        return $this->documents('aggregate', fn(): CursorInterface => $handle->aggregate($pipeline, $settings));
    }

    // ── Find and modify ──────────────────────────────────────────────────

    #[\Override]
    public function findOneAndUpdate(string $collection, array $filter, array $update, ?FindAndModifyOptions $options = null): ?array
    {
        $handle = $this->collection('findOneAndUpdate', $collection);
        $settings = [...$this->options(), ...Settings::modify(options: $options, after: FindOneAndUpdate::RETURN_DOCUMENT_AFTER, before: FindOneAndUpdate::RETURN_DOCUMENT_BEFORE)];

        return $this->modified('findOneAndUpdate', fn(): array|object|null => $handle->findOneAndUpdate(filter: $filter, update: $update, options: $settings));
    }

    #[\Override]
    public function findOneAndReplace(string $collection, array $filter, array $replacement, ?FindAndModifyOptions $options = null): ?array
    {
        $handle = $this->collection('findOneAndReplace', $collection);
        $settings = [...$this->options(), ...Settings::modify(options: $options, after: FindOneAndReplace::RETURN_DOCUMENT_AFTER, before: FindOneAndReplace::RETURN_DOCUMENT_BEFORE)];

        return $this->modified('findOneAndReplace', fn(): array|object|null => $handle->findOneAndReplace(filter: $filter, replacement: $replacement, options: $settings));
    }

    #[\Override]
    public function findOneAndDelete(string $collection, array $filter, ?FindAndModifyOptions $options = null): ?array
    {
        $handle = $this->collection('findOneAndDelete', $collection);

        if ($options !== null && ($options->upsert || $options->returnDocument === ReturnDocument::After)) {
            throw ArgumentException::invalidDocument('findOneAndDelete', 'it returns the deleted document: After and an upsert do not apply.');
        }

        $settings = [...$this->options(), ...Settings::selection($options)];

        return $this->modified('findOneAndDelete', fn(): array|object|null => $handle->findOneAndDelete($filter, $settings));
    }

    // ── Indexes and collections ──────────────────────────────────────────

    #[\Override]
    public function createIndex(string $collection, array $keys, ?IndexOptions $options = null): string
    {
        $handle = $this->collection('createIndex', $collection);

        if ($keys === []) {
            throw ArgumentException::invalidDocument('createIndex', 'an index needs at least one key.');
        }

        $settings = [...$this->options(), ...Settings::index($options)];

        return $this->operations->run('createIndex', fn(): string => $handle->createIndex($keys, $settings));
    }

    #[\Override]
    public function dropIndex(string $collection, string $name): void
    {
        $handle = $this->collection('dropIndex', $collection);

        if (preg_match('/\A[^\x00]{1,127}\z/', $name) !== 1 || $name === '*' || $name === '_id_') {
            throw ArgumentException::invalidDocument('dropIndex', 'the name must be one index other than "_id_"; "*" would drop them all.');
        }

        $this->operations->run('dropIndex', function () use ($handle, $name): void {
            $handle->dropIndex($name, $this->options());
        });
    }

    #[\Override]
    public function listIndexes(string $collection): array
    {
        $name = Names::collection('listIndexes', $collection);
        $database = $this->connection->database();

        return $this->operations->run('listIndexes', function () use ($database, $name): array {
            try {
                return Replies::documents('listIndexes', $database->command(['listIndexes' => $name], $this->options()));
            } catch (RuntimeException $error) {
                // NamespaceNotFound: a collection that does not exist has no index.
                return $error->getCode() === 26 ? [] : throw $error;
            }
        });
    }

    #[\Override]
    public function listCollectionNames(): array
    {
        $database = $this->connection->database();

        return $this->operations->run('listCollectionNames', fn(): array => Replies::values($database->listCollectionNames($this->options())));
    }

    #[\Override]
    public function createCollection(string $collection): void
    {
        $name = Names::collection('createCollection', $collection);
        $database = $this->connection->database();

        $this->operations->run('createCollection', function () use ($database, $name): void {
            $database->createCollection($name, $this->options());
        });
    }

    #[\Override]
    public function dropCollection(string $collection): void
    {
        $name = Names::collection('dropCollection', $collection);
        $database = $this->connection->database();

        $this->operations->run('dropCollection', function () use ($database, $name): void {
            $database->dropCollection($name, $this->options());
        });
    }

    // ── Commands and transactions ────────────────────────────────────────

    #[\Override]
    public function runCommand(array $command): array
    {
        $name = array_key_first($command);

        if (!is_string($name) || preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,63}\z/', $name) !== 1) {
            throw ArgumentException::invalidDocument('runCommand', 'the command must start with its name, a key of letters, digits and "_".');
        }

        $database = $this->connection->database();

        return $this->operations->run($name, fn(): array => Replies::documents($name, $database->command($command, $this->options())));
    }

    #[\Override]
    public function transaction(callable $work): mixed
    {
        if ($this->session !== null) {
            throw ArgumentException::invalidDocument('transaction', 'transactions do not nest: this client already runs in one.');
        }

        $session = $this->connection->startSession();
        $client = new self(connection: $this->connection, events: $this->events, session: $session);
        $results = [];

        try {
            with_transaction($session, static function () use ($work, $client, &$results): void {
                $results = [self::attempt($work, $client)];
            });
        } catch (DriverException $error) {
            throw Failures::ofTransaction($error);
        } finally {
            $session->endSession();
        }

        return $results === [] ? throw UnexpectedReplyException::forDocument(command: 'transaction', expected: 'the result of the work', reply: null) : $results[0];
    }

    // ── Internals ────────────────────────────────────────────────────────

    /**
     * Runs the work once. A failure of the package whose cause carries
     * MongoDB's TransientTransactionError label goes back to the library
     * as that cause, so the library retries the whole transaction.
     *
     * @template T
     *
     * @param callable(DocumentClient): T $work
     *
     * @return T
     */
    private static function attempt(callable $work, self $client): mixed
    {
        try {
            return $work($client);
        } catch (NoSqlException $error) {
            $cause = $error->getPrevious();

            throw $cause instanceof RuntimeException && $cause->hasErrorLabel('TransientTransactionError') ? $cause : $error;
        }
    }

    private function collection(string $command, string $name): Collection
    {
        return $this->connection->database()->getCollection(Names::collection($command, $name));
    }

    /** @return array{session?: Session} */
    private function options(): array
    {
        return $this->session === null ? [] : ['session' => $this->session];
    }

    /**
     * @param Closure(): LibraryUpdateResult $operation
     */
    private function updated(string $command, Closure $operation): UpdateResult
    {
        $result = $this->operations->run($command, $operation);

        return new UpdateResult(
            matchedCount: $result->getMatchedCount(),
            modifiedCount: $result->getModifiedCount(),
            upsertedId: $result->getUpsertedId(),
        );
    }

    /**
     * @param Closure(): (array<array-key, mixed>|object|null) $operation
     *
     * @return array<array-key, mixed>|null
     */
    private function modified(string $command, Closure $operation): ?array
    {
        $document = $this->operations->run($command, $operation);

        return $document === null ? null : Replies::document($command, $document);
    }

    /**
     * @param Closure(): CursorInterface $open
     *
     * @return Generator<int, array<array-key, mixed>>
     */
    private function documents(string $command, Closure $open): Generator
    {
        $cursor = new IteratorIterator($this->operations->run($command, $open));

        try {
            for ($cursor->rewind(); $cursor->valid(); $cursor->next()) {
                yield Replies::document($command, $cursor->current());
            }
        } catch (DriverException $error) {
            throw Failures::of(command: $command, error: $error, bulk: false);
        }
    }

    /**
     * The operations in the shape the library takes.
     *
     * @param array<array-key, mixed> $operations
     *
     * @return list<array{insertOne: array{array<array-key, mixed>}}|array{updateOne: array{array<array-key, mixed>, array<array-key, mixed>, array{upsert: bool}}}|array{updateMany: array{array<array-key, mixed>, array<array-key, mixed>, array{upsert: bool}}}|array{replaceOne: array{array<array-key, mixed>, array<array-key, mixed>, array{upsert: bool}}}|array{deleteOne: array{array<array-key, mixed>}}|array{deleteMany: array{array<array-key, mixed>}}>
     */
    private static function models(array $operations): array
    {
        if ($operations === [] || !array_is_list($operations)) {
            throw ArgumentException::invalidDocument('bulkWrite', 'the operations must be a list of at least one.');
        }

        return array_map(static function (mixed $operation): array {
            if (!$operation instanceof BulkOperation) {
                throw ArgumentException::invalidDocument('bulkWrite', 'each operation must be a BulkOperation.');
            }

            $options = ['upsert' => $operation->upsert];

            return match ($operation->operation) {
                'insertOne' => ['insertOne' => [$operation->document]],
                'updateOne' => ['updateOne' => [$operation->filter, $operation->document, $options]],
                'updateMany' => ['updateMany' => [$operation->filter, $operation->document, $options]],
                'replaceOne' => ['replaceOne' => [$operation->filter, $operation->document, $options]],
                'deleteOne' => ['deleteOne' => [$operation->filter]],
                default => ['deleteMany' => [$operation->filter]],
            };
        }, $operations);
    }
}
