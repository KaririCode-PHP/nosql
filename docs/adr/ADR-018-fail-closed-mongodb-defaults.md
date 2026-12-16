# ADR-018: Fail-Closed MongoDB Defaults

## Status

Accepted — V4.1.0

## Date

2026-12-16

## Context

What a MongoDB write returns depends on settings the application rarely
sees. An unacknowledged write (`w: 0`) reports success whatever happens;
a majority write with no time limit waits for ever while members are
down; the driver gives a server thirty seconds to be found and a socket
five minutes to answer, long past the deadline of a web request. A
connection string with credentials in it travels into exception
messages and logs. The 4.0.0 tarball sent `"journal"` and `"0"` as `w`
values, which MongoDB reads as tag sets and refuses.

### Prior Art

- MongoDB manual, "Write Concern" (`w`, `j`, `wtimeout`) and "Read
  Preference"; the implicit default write concern of MongoDB 5.0 and
  later is majority on most replica sets.
- MongoDB Driver specifications: "Connection String", "URI Options",
  "Server Selection", "Retryable Writes", "Retryable Reads".
- libmongoc defaults: `serverSelectionTimeoutMS` 30 000,
  `connectTimeoutMS` 10 000, `socketTimeoutMS` 300 000.
- OWASP ASVS 5.0 V16.2.5 (no secrets in logs), V16.5.3 (fail closed).

## Decision

- `ValueObject\WriteConcern` defaults to `w: "majority"` within 10
  seconds (`wtimeoutMS`), and refuses `w` below 1: the results the family
  returns count what took effect, which an unacknowledged write cannot
  say. `w` is a number of members, `"majority"` or a tag the replica set
  defines; `journal` and the time limit are separate fields.
- A write the members do not acknowledge in time throws
  WriteConcernException (6222) after the write has taken effect on the
  primary; the message says so, so the caller does not repeat a write
  that is there.
- `DocumentConnectionParams` defaults: reads from the primary;
  5 seconds to select a server, 10 to connect, 30 for a socket to
  answer; retryable writes and reads on (the drivers' default, set
  explicitly).
- Credentials reach the driver as options, never in the connection
  string; the endpoint in errors is the connection string, which holds
  the hosts only. The password is `#[\SensitiveParameter]` and masked in
  `__debugInfo()`.
- TLS is one flag and an optional CA file; no option turns the
  certificate or host name checks off.
- Values the driver would read in surprising ways are refused when the
  parameters are built: a database or `authSource` name MongoDB would
  refuse, a host without a valid port, `mongodb+srv` with more than one
  host or a port, `directConnection` with more than one host, a CA file
  without TLS, a timeout of zero or less.

## Consequences

### Positive

- A failed or unconfirmed write is an exception, never a success.
- Requests fail within seconds when the deployment cannot be reached.
- Exception messages and dumps carry no credential.

### Negative

- Applications that relied on `w: 1` or on longer timeouts set them in
  the parameters.
- A write that times out waiting for the members is applied but
  reported as an exception; the caller must read before writing again.

## Alternatives Considered

- **Keep the driver's defaults:** thirty seconds of server selection and
  five minutes per socket hold a request far past its deadline.
- **Allow `w: 0` for speed:** the counts and ids the client returns
  would be guesses.
- **Accept a full connection string:** its credentials and options
  would bypass the checks above and reach the messages.

## References

- ADR-001; ADR-006; ADR-017; SPEC-001 §4.2 and §9.
- MongoDB manual, "Write Concern", "Read Preference", "Read Concern";
  MongoDB Driver specifications "URI Options" and "Server Selection";
  libmongoc `mongoc-client.h` and `mongoc-topology-private.h`.
