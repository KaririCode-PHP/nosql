# ADR-022: One Final Class per Failure

## Status

Accepted — 6.0.0 (amends ADR-006)

## Date

2026-12-18

## Context

KaririCode Specification 4.8.1 §8.4 (errata E-073 to E-076) settles the
shape of a failure: each failure a component raises is a final class on
the base of its family; its private constructor fixes the code; each
public static named constructor states one rule and takes no text from
its caller; what a handler needs is typed data. The family follows who can
fix the failure (E-075, E-076).

NoSql 5.0.0 kept 16 classes for 30 codes (ADR-006). `ConnectionException`
carried three codes, `CommandFailedException`, `ArgumentException`,
`ConfigurationException`, `UnexpectedReplyException` and
`TransactionException` three or four each, and `OperationTimedOutException`
two. Four named constructors took the rule as text: `invalid($command,
$rule)`, `invalidDocument($command, $rule)`, `invalidSearch($command,
$rule)` and `invalidOption($option, $rule)`, with some sixty wordings among
the call sites; `UnexpectedReplyException` took the expected shape as text,
and `driverUnavailable()` and `wrongConnectionType()` their requirement and
the kind expected. An unexpected reply was a Protocol failure, the family of
a malformed request, though it is the server, a proxy or the library that
answered out of shape.

## Decision

- **One final class per code.** Each `NoSqlCode` case has its own final
  class on its kariricode/exception base, whose private constructor fixes
  the code: 30 classes and 140 named constructors (the README lists them).
  `ArgumentException`, `CommandFailedException`, `ConfigurationException`,
  `ConnectionException`, `OperationTimedOutException`,
  `TransactionException` and `UnexpectedReplyException` become the
  interfaces of their codes, so a `catch` of them keeps working;
  `CommandFailedException` keeps `$command` and `$reply`, and
  `OperationTimedOutException` `$command`. The nine classes that carried
  one code keep their names.
- **No text from callers.** Each rule is a named constructor, such as
  `InvalidCommandArgumentException::noKeys($command)`,
  `InvalidOptionException::port()` or
  `DriverUnavailableException::predis()`. The shape a reply should have had
  is the enum `ReplyShape`, kept as `$expected`; a search answer that lacks
  a field names it in `$field`.
- **The family of an unexpected reply is Runtime** (E-075): the fault is the
  dependency's, not a request the caller malformed. The other families stay.
- **The server's text stays out of the message**, as ADR-006 decided: an
  error reply is named by its `$kind`, a MongoDB error by its code and
  `$codeName`, a search error by its status and `$errorType`.
- **Adapters at the boundary.** `Document\Failures`,
  `Search\Failures::of()` and `HttpSearchConnection::unanswered()` map a
  caught driver failure or an error answer to the package's own; Operations
  dispatches it in CommandFailed before it throws (ADR-013). The
  conformance suite lists them as the only methods outside an exception
  that return one.

## Consequences

### Positive

- One rule has one wording, written once in its class; a handler reads the
  class and its typed data, or catches an interface as before.
- An application that counts or alerts on a dependency's misbehaviour sees
  an unexpected reply with the other Runtime failures.

### Negative

- A major release: the named constructors and the classes change, and a
  catch of `Protocol` no longer takes an unexpected reply. The README's
  "Upgrading from 5.x" maps every 5.x named constructor.

## Alternatives Considered

- **Keep the classes with several codes.** Rejected: §8.4 gives each code
  its class.
- **Keep the expected shape as text.** Rejected: §8.4 asks for no text from
  callers, and a handler could not tell the shapes apart without reading
  it.

## References

- KaririCode Specification 4.8.1 §8.4; errata E-047, E-073 to E-076.
- kariricode/exception CODE-BLOCKS.md; ADR-006; ADR-013.
