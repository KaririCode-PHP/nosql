<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Core\Document;

use KaririCode\NoSql\Exception\ArgumentException;

// ── Document: Names ──────────────────────────────────────────────────
// The rules for the names of collections, fields and buckets.
// ─────────────────────────────────────────────────────────────────────

/**
 * Checks a name before anything is sent, so a name MongoDB refuses fails
 * with the rule that was broken rather than with the server's error
 * after a round trip: a collection name of 1 to 255 bytes of UTF-8 with
 * no NUL and no "$", outside the "system." collections the server keeps;
 * a field path that does not start with "$"; a bucket name of letters,
 * digits, ".", "_" and "-".
 *
 * Preconditions: none.
 *
 * Thread-safety: stateless.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Names::collection('insertOne', 'users'); // 'users'
 *
 * References: ADR-017; MongoDB manual, "Naming Restrictions".
 *
 * @internal
 */
final class Names
{
    /**
     * @throws ArgumentException for a name MongoDB refuses
     */
    public static function collection(string $command, string $name): string
    {
        if (preg_match('/\A(?!system\.)[^\x00$]{1,255}\z/', $name) !== 1 || preg_match('//u', $name) !== 1) {
            throw ArgumentException::invalidDocument($command, 'a collection name must be 1 to 255 bytes of UTF-8, with no NUL or "$", outside "system.".');
        }

        return $name;
    }

    /**
     * @throws ArgumentException for an empty field path or one that starts with "$"
     */
    public static function field(string $command, string $field): string
    {
        if (preg_match('/\A(?!\$)[^\x00]{1,1024}\z/', $field) !== 1 || preg_match('//u', $field) !== 1) {
            throw ArgumentException::invalidDocument($command, 'a field path must be 1 to 1024 bytes of UTF-8, with no NUL, and not start with "$".');
        }

        return $field;
    }

    /**
     * @throws ArgumentException for a bucket name outside the allowed characters
     */
    public static function bucket(string $command, string $name): string
    {
        if (preg_match('/\A[A-Za-z0-9_.-]{1,64}\z/', $name) !== 1) {
            throw ArgumentException::invalidDocument($command, 'a bucket name must be 1 to 64 letters, digits, ".", "_" or "-".');
        }

        return $name;
    }
}
