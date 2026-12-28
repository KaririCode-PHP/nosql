<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

// ── Exception: UnexpectedReplyException ──────────────────────────────
// A reply of the wrong shape (codes 6228, 6261, 6307).
// ─────────────────────────────────────────────────────────────────────

/**
 * A reply that does not have the shape of its command or API: the server,
 * a proxy or the library answered something the package does not expect.
 * Since 6.0.0 a Runtime failure, a fault of the dependency, not a
 * malformed request.
 *
 * Implemented by the final failures UnexpectedDocumentReplyException
 * (NS_6228), UnexpectedKeyValueReplyException (NS_6261),
 * UnexpectedSearchReplyException (NS_6307). Since 6.0.0 it is an
 * interface: each failure is its own final class (ADR-022), and a catch of
 * this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Contract\KeyValue\RedisConnection;
 * use KaririCode\NoSql\Core\KeyValue\RedisKeyValueClient;
 * use KaririCode\NoSql\Exception\NoSqlCode;
 * use KaririCode\NoSql\Exception\UnexpectedReplyException;
 *
 * // stands in for a Redis server: it answers as Redis would
 * $server = new class implements RedisConnection {
 *     public function connect(): void {}
 *     public function disconnect(): void {}
 *     public function isConnected(): bool { return true; }
 *     public function ping(): bool { return true; }
 *
 *     public function execute(string $command, array $arguments): array|string|int|bool|null
 *     {
 *         return 'not an integer';
 *     }
 * };
 * $redis = new RedisKeyValueClient($server);
 *
 * try {
 *     $redis->incr('visits');
 * } catch (UnexpectedReplyException $e) {
 *     $refused = $e->errorCode;
 * }
 * assert(isset($refused));
 * assert($refused === NoSqlCode::UnexpectedReply);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-006, ADR-022.
 *
 * @api
 */
interface UnexpectedReplyException extends NoSqlException {}
