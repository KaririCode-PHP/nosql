<?php

declare(strict_types=1);

namespace KaririCode\NoSql\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;

// ── Exception: NoSqlCode ─────────────────────────────────────────────
// Every code this package throws, inside block NS 6200–6399.
// ─────────────────────────────────────────────────────────────────────

/**
 * Names each failure the package can throw, inside the block
 * kariricode/exception's CODE-BLOCKS.md records for kariricode/nosql:
 * 6200–6219 opening and keeping a connection, 6220–6259 the Document
 * family (4.1.0), 6260–6299 the key-value commands, 6300–6349 the Search
 * family (4.2.0), 6350–6369 not used (the 4.0.0 tarball's
 * serializers, withdrawn by ADR-014), 6370–6399 configuration.
 *
 * ARFA 1.3 E-003: backed because getCode() reads the integer through
 * kariricode/exception's ErrorCode, and every message starts with it.
 *
 * Preconditions: none; the cases are constants.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\NoSql\Exception\NoSqlCode;
 *
 * $code = NoSqlCode::CommandFailed;
 *
 * assert($code->value === 6260 && NoSqlCode::prefix() === 'NS');
 * ```
 *
 * References: ADR-006; kariricode/exception CODE-BLOCKS.md.
 *
 * @api
 */
enum NoSqlCode: int implements ErrorCode
{
    case ConnectionFailed = 6200;
    case ConnectionLost = 6201;
    case MasterNotResolved = 6202;
    case DocumentCommandFailed = 6220;
    case DuplicateKey = 6221;
    case WriteConcernFailed = 6222;
    case BulkWriteFailed = 6223;
    case OperationTimedOut = 6224;
    case TransactionCommitUnknown = 6225;
    case InvalidDocumentArgument = 6226;
    case FileNotFound = 6227;
    case UnexpectedDocumentReply = 6228;
    case CommandFailed = 6260;
    case UnexpectedReply = 6261;
    case TransactionFailed = 6262;
    case TransactionAborted = 6263;
    case InvalidArgument = 6264;
    case RefusedUnderPrefix = 6265;
    case SearchRequestFailed = 6300;
    case VersionConflict = 6301;
    case SearchBulkFailed = 6302;
    case SearchTimedOut = 6303;
    case SearchRejected = 6304;
    case IndexNotFound = 6305;
    case InvalidSearchArgument = 6306;
    case UnexpectedSearchReply = 6307;
    case InvalidOption = 6370;
    case DriverUnavailable = 6371;
    case ConnectionNotRegistered = 6372;
    case WrongConnectionType = 6373;

    #[\Override]
    public static function prefix(): string
    {
        return 'NS';
    }

    #[\Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(6200, 6399);
    }
}
