<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Document;

use KaririCode\NoSql\Enum\ReturnDocument;
use KaririCode\NoSql\ValueObject\AggregateOptions;
use KaririCode\NoSql\ValueObject\FindAndModifyOptions;
use KaririCode\NoSql\ValueObject\FindOptions;
use KaririCode\NoSql\ValueObject\IndexOptions;

// ── Document: Settings ───────────────────────────────────────────────
// The option values of the package in the shape the MongoDB library reads.
// ─────────────────────────────────────────────────────────────────────

/**
 * Turns FindOptions, AggregateOptions, FindAndModifyOptions and IndexOptions into the
 * option arrays of the official library. The library reads an empty
 * projection or sort and a null time limit or hint as unset, so the
 * find options go as they are; an index option the caller did not set
 * is left out, since the server refuses a null expiry and an empty
 * partial filter.
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $collection->find($filter, Settings::find(new FindOptions(limit: 10)));
 *
 * References: ADR-017; MongoDB CRUD specification.
 *
 * @internal
 */
final class Settings
{
    /** @return array<string, mixed> */
    public static function find(?FindOptions $options): array
    {
        return $options === null ? [] : [
            'projection' => $options->projection,
            'sort' => $options->sort,
            'limit' => $options->limit,
            'skip' => $options->skip,
            'maxTimeMS' => $options->maxTimeMs,
            'hint' => $options->hint,
        ];
    }

    /**
     * The options of findOneAndUpdate and findOneAndReplace: the
     * library's own constants for the version to return.
     *
     * @return array<string, mixed>
     */
    public static function modify(?FindAndModifyOptions $options, int $after, int $before): array
    {
        return [
            ...self::selection($options),
            'returnDocument' => $options?->returnDocument === ReturnDocument::After ? $after : $before,
            'upsert' => $options !== null && $options->upsert,
        ];
    }

    /**
     * The options of aggregate; the library leaves a null option out of
     * the command, so the server's defaults apply.
     *
     * @return array<string, mixed>
     */
    public static function aggregate(?AggregateOptions $options): array
    {
        return $options === null ? [] : ['allowDiskUse' => $options->allowDiskUse, 'maxTimeMS' => $options->maxTimeMs];
    }

    /** @return array<string, mixed> */
    public static function selection(?FindAndModifyOptions $options): array
    {
        return $options === null ? [] : [
            'projection' => $options->projection,
            'sort' => $options->sort,
            'maxTimeMS' => $options->maxTimeMs,
        ];
    }

    /** @return array<string, mixed> */
    public static function index(?IndexOptions $options): array
    {
        if ($options === null) {
            return [];
        }

        $settings = ['unique' => $options->unique, 'sparse' => $options->sparse];

        if ($options->name !== null) {
            $settings['name'] = $options->name;
        }

        if ($options->expireAfterSeconds !== null) {
            $settings['expireAfterSeconds'] = $options->expireAfterSeconds;
        }

        if ($options->partialFilterExpression !== []) {
            $settings['partialFilterExpression'] = $options->partialFilterExpression;
        }

        return $settings;
    }
}
