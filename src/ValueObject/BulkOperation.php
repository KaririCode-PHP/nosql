<?php

declare(strict_types=1);

namespace KaririCode\NoSql\ValueObject;

// ── ValueObject: BulkOperation ───────────────────────────────────────
// One insert, update, replacement or deletion of a bulk write.
// ─────────────────────────────────────────────────────────────────────

/**
 * An operation bulkWrite sends with the others in one round trip, built
 * by the named constructor of its kind. `$operation` is the native name
 * (insertOne, updateOne, updateMany, replaceOne, deleteOne, deleteMany);
 * `$filter` selects the documents, `$document` is the document to
 * insert, the update or the replacement, and `$upsert` inserts when the
 * filter matches nothing. The rules of each kind (an update needs
 * operators, a replacement none) are checked when the write runs.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\ValueObject\BulkOperation;
 *
 * $operation = BulkOperation::insertOne(['number' => 1043, 'status' => 'open']);
 * assert($operation->operation === 'insertOne');
 * assert($operation->document === ['number' => 1043, 'status' => 'open']);
 * ```
 *
 * References: ADR-017; MongoDB CRUD specification, "Bulk Write".
 *
 * @api
 */
final readonly class BulkOperation
{
    /**
     * @param array<string, mixed>                            $filter
     * @param array<string, mixed>|list<array<string, mixed>> $document
     */
    private function __construct(
        public string $operation,
        public array $filter,
        public array $document,
        public bool $upsert,
    ) {}

    /** @param array<string, mixed> $document */
    public static function insertOne(array $document): self
    {
        return new self(operation: 'insertOne', filter: [], document: $document, upsert: false);
    }

    /**
     * @param array<string, mixed>                            $filter
     * @param array<string, mixed>|list<array<string, mixed>> $update operators, or an update pipeline
     */
    public static function updateOne(array $filter, array $update, bool $upsert = false): self
    {
        return new self(operation: 'updateOne', filter: $filter, document: $update, upsert: $upsert);
    }

    /**
     * @param array<string, mixed>                            $filter
     * @param array<string, mixed>|list<array<string, mixed>> $update operators, or an update pipeline
     */
    public static function updateMany(array $filter, array $update, bool $upsert = false): self
    {
        return new self(operation: 'updateMany', filter: $filter, document: $update, upsert: $upsert);
    }

    /**
     * @param array<string, mixed> $filter
     * @param array<string, mixed> $replacement
     */
    public static function replaceOne(array $filter, array $replacement, bool $upsert = false): self
    {
        return new self(operation: 'replaceOne', filter: $filter, document: $replacement, upsert: $upsert);
    }

    /** @param array<string, mixed> $filter */
    public static function deleteOne(array $filter): self
    {
        return new self(operation: 'deleteOne', filter: $filter, document: [], upsert: false);
    }

    /** @param array<string, mixed> $filter */
    public static function deleteMany(array $filter): self
    {
        return new self(operation: 'deleteMany', filter: $filter, document: [], upsert: false);
    }
}
