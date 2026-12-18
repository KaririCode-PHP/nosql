<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Search;

use KaririCode\NoSql\Enum\ReplyShape;
use KaririCode\NoSql\Exception\UnexpectedReplyException;
use KaririCode\NoSql\Exception\UnexpectedSearchReplyException;

// ── Search: Reply ────────────────────────────────────────────────────
// Reads the fields of a decoded answer by type, never casting them.
// ─────────────────────────────────────────────────────────────────────

/**
 * A decoded answer, read field by field: each getter returns the field
 * when it has the type the APIs document and throws
 * UnexpectedReplyException (6307) otherwise, so a changed or broken answer
 * fails instead of becoming a wrong count or an empty hit.
 *
 * Preconditions: `$body` is a decoded JSON object.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new Reply('count', $answer, status: 200))->int('count');
 *
 * References: ADR-020.
 *
 * @internal
 */
final readonly class Reply
{
    /**
     * @param array<array-key, mixed> $body
     */
    public function __construct(
        private string $command,
        public array $body,
        public int $status,
    ) {}

    public function string(string $field): string
    {
        return isset($this->body[$field]) && is_string($this->body[$field]) ? $this->body[$field] : $this->unexpected($field, ReplyShape::String);
    }

    public function int(string $field): int
    {
        return isset($this->body[$field]) && is_int($this->body[$field]) ? $this->body[$field] : $this->unexpected($field, ReplyShape::Integer);
    }

    public function bool(string $field): bool
    {
        return isset($this->body[$field]) && is_bool($this->body[$field]) ? $this->body[$field] : $this->unexpected($field, ReplyShape::Boolean);
    }

    /** A number or null (a score); absent is null. */
    public function score(string $field): ?float
    {
        return match (true) {
            !isset($this->body[$field]) => null,
            is_int($this->body[$field]) || is_float($this->body[$field]) => $this->body[$field],
            default => $this->unexpected($field, ReplyShape::Number),
        };
    }

    /**
     * An object field; absent is empty.
     *
     * @return array<array-key, mixed>
     */
    public function map(string $field): array
    {
        return match (true) {
            !isset($this->body[$field]) => [],
            is_array($this->body[$field]) => $this->body[$field],
            default => $this->unexpected($field, ReplyShape::Object),
        };
    }

    /** An object field read in turn; absent is an empty reply. */
    public function reply(string $field): self
    {
        return new self(command: $this->command, body: $this->map($field), status: $this->status);
    }

    /**
     * A list field, each element read as a reply; absent is empty.
     *
     * @return list<self>
     */
    public function replies(string $field): array
    {
        $list = $this->map($field);

        return array_is_list($list)
            ? array_map(fn(mixed $element): self => is_array($element) ? new self(command: $this->command, body: $element, status: $this->status) : $this->unexpected($field, ReplyShape::Objects), $list)
            : $this->unexpected($field, ReplyShape::List);
    }

    /**
     * A list field as it is; absent is empty.
     *
     * @return list<mixed>
     */
    public function list(string $field): array
    {
        $list = $this->map($field);

        return array_is_list($list) ? $list : $this->unexpected($field, ReplyShape::List);
    }

    private function unexpected(string $field, ReplyShape $expected): never
    {
        throw UnexpectedSearchReplyException::atField(command: $this->command, field: $field, expected: $expected, reply: $this->body[$field] ?? null);
    }
}
