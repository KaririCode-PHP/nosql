# ADR-023: Instruction Lanes for the Key-Value and Search Clients

## Status

Accepted — 6.0.0

## Date

2026-12-18

## Context

KaririCode Specification 4.8.1 §13.4 (E-078) keeps the speed of a component
on the request path with instruction lanes: workloads that Valgrind counts,
run in the `opcache` and `jit` modes, against a committed baseline. An
application asks the key-value store and the search cluster on the requests
it serves, so the work the clients add to each command is on that path:
building the command, prefixing its keys, encoding a body, decoding the
answer into its types. Wall-clock timings of a store would measure the
network and the server, not the client.

## Decision

- Two lanes, declared in `devkit.php` under `performance.benchmarks` and run
  by `composer perf-cachegrind` (`kcode perf:cachegrind`), with a tolerance
  of 1%:
  - `nosql-keyvalue` (`tools/quality/lane-keyvalue.php`): a pass serves 100
    requests under a key prefix, each with GET, INCR, HGETALL of 8 fields,
    EXISTS of 3 keys, ZRANGE of 10 members with their scores and SET with a
    TTL, against a connection that answers from memory.
  - `nosql-search` (`tools/quality/lane-search.php`): a pass serves 100
    requests, each a search with a bool query, a sort and a page of 20 hits,
    a GET of one document and the indexing of one, against a connection
    that answers from memory with the JSON a cluster sends.
- Each lane checks the totals of what it ran and fails when they differ.
- The document family has no lane: its work is the MongoDB library's and
  the extension's, which the lane would measure instead of this package.
- CI does not run Valgrind: the quality record states the lanes of a local
  run on the PHP build of the baseline, and `composer perf-cachegrind`
  repeats them.

## Consequences

### Positive

- A change that slows a command or the decoding of an answer by more than 1%
  fails the lane before it ships.

### Negative

- The baseline is tied to one PHP build; a new build means a new baseline,
  recorded in the same commit as the reason for it.

## Alternatives Considered

- **Time a real Redis and a real cluster.** Rejected: the network and the
  server dominate the timings, which vary from run to run.
- **One lane for both clients.** Rejected: a regression of one would hide
  behind the other.

## References

- KaririCode Specification 4.8.1 §13.4; erratum E-078.
- ADR-012; ADR-020; ADR-021.
