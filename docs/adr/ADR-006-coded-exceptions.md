# ADR-006: Coded Exceptions on kariricode/exception

## Status

Accepted — V4.0.0 (replaces the 4.0.0 tarball's exception conversion)

## Date

2026-12-06

## Context

The tarball's exceptions extended an abstract NoSqlException (an SPL
RuntimeException) with integer codes from 6200, but several factories
went unused, the README's codes did not match the code (6230 for a
duplicate key, 6225 in the code), messages interpolated driver text and
document ids without neutralising them, and the key-value clients threw
SPL exceptions of their own or none: error replies became 0 and false.

### Prior Art

- kariricode/exception 2.0: ErrorCode enums, a block per package in
  CODE-BLOCKS.md, family bases tied to kariricode/contract's exception
  families, messages prefixed `[XX_NNNN]` and neutralised.

## Decision

- NoSqlCode (prefix NS, block 6200–6399) names every failure: 6200–6219
  connections, 6220–6259 kept for the Document family, 6260–6299
  key-value commands, 6300–6349 kept for the Search family, 6350–6369
  not used (the tarball's serializers), 6370–6399 configuration.
- Each concrete exception implements the NoSqlException marker and
  extends one kariricode/exception base: ConnectionException,
  CommandFailedException and TransactionException (Runtime),
  UnexpectedReplyException (Protocol), ArgumentException (Validation),
  ConfigurationException (Configuration), ConnectionNotFoundException
  (NotFound).
- Messages name commands, endpoints, options and sizes; never values,
  keys or credentials (Spec V4.3.3 E-047). An error reply is named by
  its kind, its first word when it is an upper-case code; the server's
  text can repeat keys and arguments (an unknown command's first
  arguments, a NOGROUP reply's key), so it is kept only in
  `CommandFailedException::$reply`. The driver's exception is the
  previous one.

## Consequences

### Positive

- One catch for the package, a family per kind of failure, codes that
  match the registry.

### Negative

- Code that compared the tarball's integer codes reads `$errorCode`.

## Alternatives Considered

- **Keep the SPL hierarchy:** no families, no registry check, and the
  codes already disagreed with the documentation.

## References

- kariricode/exception CODE-BLOCKS.md; kariricode/contract ADR-005;
  Spec V4.3.3 §8; OWASP ASVS 5.0 V16.2.5.

## Amendment — 6.0.0 (2026-12-18)

ADR-022 gives each code its own final class: the 16 exceptions of this
record become 30, the seven that carried several codes the interfaces of
their codes, and an unexpected reply a Runtime failure instead of a
Protocol one. The block, its layout and the rule that keeps the server's
text out of the message stay as this record decided.
