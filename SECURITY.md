# Security Policy — kariricode/nosql

Part of the KaririCode Framework. Security baseline: OWASP ASVS 5.0, target
level 2 (`extra.kariricode.asvs` in `composer.json`), KaririCode
Specification V4.3.3 §12, §20–§24 and §32.

## Reporting a vulnerability

E-mail **walmir.silva@kariricode.org** with a description, the affected
version and a minimal reproduction. Do not open a public issue for
vulnerabilities. The fix timeline is agreed per report.

## Supported Versions

| Version | Status |
|---|---|
| 4.0.0 | Supported once tagged; QD-V433 (`docs/quality/QD-V433-COMPLIANCE.md`) |
| The 4.0.0 tarball | Not supported; it turned error replies into values, left streams unprefixed on Predis, stored values with a TTL of 0 for ever and swallowed connection failures (see CHANGELOG, Fixed) |

## Threat Model

The package carries an application's commands to a Redis-protocol store
and its replies back. The application, its configuration and its Lua
scripts are trusted; the values it writes may come from users; the store
answers what it holds. The threats are a value read as a command, one
tenant's client reaching another tenant's keys, a failure taken for a
value (a wrong balance, a lost job), credentials leaking into logs, and
traffic read on the network.

```
application ─► RedisKeyValueClient ─► Command (keys marked) ─► prefix + encode ─► RedisConnection ─► phpredis / Predis ─► store
            ◄─ typed value or coded exception ◄─ Replies (decode or refuse) ◄─ normalised reply ◄─────────────────────────┘
                                   └─► PSR-14 events: command name and duration only
```

| Threat | Control in this package | Residual risk | ASVS 5.0 |
|---|---|---|---|
| A value read as a command | every argument is a length-prefixed bulk string; values are never joined into command text | — | V1.2.4 |
| Script injection | keys and arguments reach scripts as KEYS and ARGV; the documentation requires script sources from the application | a script built from input runs with full access to the database | V1.3.2 |
| One tenant's client reaching another's keys | the client prefixes every key, Lua KEYS entry and channel on both drivers; SCAN matches the prefix literally; DBSIZE and FLUSHDB are refused under a prefix | a Lua script can name keys outside the prefix in its body | V8.4.1 |
| A failure taken for a value | error replies throw `CommandFailedException`; replies of another shape throw `UnexpectedReplyException`; aborted and partly failed transactions throw; invalid arguments fail before sending | — | V16.5.3 |
| A lost connection hiding a write | a broken connection throws 6201, saying the command may or may not have run; nothing is retried automatically | the caller decides whether the command can run again | V16.5.3 |
| Credentials and values in logs and dumps | passwords are `#[\SensitiveParameter]` and masked in `__debugInfo()`; messages name endpoints, commands, sizes and the kind of an error reply, never the server's text, which can repeat keys and arguments; events carry command names only | the driver's own exception, the previous one, holds its message; `CommandFailedException::$reply` holds the server's text | V16.2.5 |
| A pooled socket reused for another database | persistent sockets are keyed by database and user | — | V8.4.1 |
| Traffic read on the network | — | TLS (`rediss://`) is not offered in 4.0.0: keep the store on a private network or behind a TLS tunnel | V12.3.1 |
| Shared state between requests | the client and the registry are immutable; the only mutable state is each driver's open client, checked by the conformance suite | `watch()` holds for the connection: watch, read and transaction run in sequence | V15.4 |

## ASVS 5.0

Level 2 is the target. The controls above map to these tests:

| Control | Test |
|---|---|
| Arguments in protocol order, keys prefixed | `CommandMappingTest` (every command), `PredisStackTest` |
| Prefix on keys in replies; literal SCAN pattern | `RedisKeyValueClientTest` (`aKeyOutsideThePrefixInAReplyIsReported`, `scanMatchesThePrefixLiterally`) |
| Whole-database commands refused under a prefix | `RedisKeyValueClientTest::commandsOfTheWholeDatabaseAreRefusedUnderAPrefix` |
| Errors thrown, never values | `PhpRedisConnectionTest`, `PredisConnectionTest`, `RepliesTest` (the `fail-closed` group) |
| Transactions reported | `RedisKeyValueClientTest`, `PredisStackTest` |
| Credentials out of dumps and traces | `KeyValueConnectionParamsTest::thePasswordsStayOutOfDumps`, `thePasswordStaysOutOfStackTraces` |
| No values in messages and events; the server's text kept out of messages | `ExceptionsTest` (`anErrorReplyIsNamedByItsKindAndItsTextStaysOutOfTheMessage`), `RedisKeyValueClientTest::everyCommandAnsweredIsReportedWithoutKeysOrValues` |
| No shared mutable state | the conformance rules on static and service state |
| No secrets committed | `kcode secret:scan` and its self-test |

## Supply Chain

- Runtime dependencies are `kariricode/contract`, `kariricode/exception`
  and `psr/event-dispatcher`. The drivers (ext-redis, predis/predis) are
  suggested. No file or process access of its own; network access only
  to the configured store and Sentinels.
- `composer.lock` is committed, resolved from Packagist with a clean
  Composer home, with no path repository; `require-dev` holds
  predis/predis, which the suites run against, no QA tool.
- `composer security` validates the manifest and the lock, audits the
  lock and the toolchain lock (`.kcode/composer.lock`) for advisories,
  and scans the tree for secrets (`kcode secret:scan`).
- `composer sbom` writes a CycloneDX 1.5 document (`kcode sbom`); CI
  keeps it as a build artifact.
- The toolchain is pinned in `devkit.php`; CI installs kcode 1.3.1 with
  a verified SHA-256, pins every action by its full commit SHA and runs
  the dependency review on pull requests.
- Release tags are created by the maintainer (Spec V4.3.3 §32).

## Hardening checklist for applications

- Give each tenant or module its own prefix, and its own ACL user where
  the store supports it (`username`), with key patterns that match the
  prefix.
- Load scripts once (`scriptLoad()`) from constants and run them by SHA1;
  never build a script from input.
- Keep the store on a private network or behind a TLS tunnel until TLS
  is supported.
- Set `readTimeout` above the longest blocking wait (BLPOP, XREAD BLOCK).
- Treat 6201 as "unknown outcome": retry only idempotent commands.
- Listen to `CommandFailed` for metrics; the exception's previous holds
  the driver's message, which may name hosts: keep logs confidential.
  `CommandFailedException::$reply` can repeat keys and arguments: log it
  only where values may be logged.
