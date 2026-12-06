# ADR-008: Redis Streams with Typed Replies

## Status

Accepted — V4.0.0 (amended from the 4.0.0 tarball)

## Date

2026-12-06

## Context

Streams back kariricode/queue's Redis transport. The tarball exposed
the stream commands with each driver's reply shape, sent several of
them on Predis as raw commands without the prefix, so a consumer read a
different key than the producer wrote, and shipped a RedisStreamHelper
whose `ensureGroupExists()` swallowed every exception, connection
failures included.

### Prior Art

- Redis documentation, "Redis Streams" and the consumer-group commands.

## Decision

- Stream commands have typed results: entries are `id => fields`;
  reads from several streams are `stream => entries`, keyed without the
  prefix; an entry deleted while pending comes back with no fields;
  XPENDING lines are PendingEntry values, XINFO STREAM a StreamInfo.
- `xGroupCreate()` returns false for the `BUSYGROUP` reply and throws
  everything else; the helper is withdrawn.
- Options that travel together are values: StreamTrim (MAXLEN, exact or
  `~`), Consumer (group and name), StreamReadOptions (COUNT, BLOCK,
  NOACK), PendingRange.
- Every stream key goes through the client's prefix, on both drivers.

## Consequences

### Positive

- Producers and consumers agree on keys whatever the driver.
- A connection failure while creating a group reaches the caller.

### Negative

- Calls change from the tarball's positional options to values.

## Alternatives Considered

- **Keep the helper with a narrower catch:** `xGroupCreate()` returning
  false covers it without a second class.

## References

- Redis commands XADD, XREAD, XGROUP, XREADGROUP, XACK, XPENDING,
  XCLAIM, XTRIM, XINFO STREAM; ADR-002; ADR-015.
