# ADR-009: Sentinel Kept, Cluster Withdrawn

## Status

Accepted — V4.0.0 (amends the 4.0.0 tarball's cluster and Sentinel support)

## Date

2026-12-06

## Context

The tarball detected three modes from its parameters: single node,
Cluster (`RedisCluster` or Predis's cluster option) and Sentinel
(`RedisSentinel` or Predis's replication option). On phpredis 6 its
Sentinel path called `new RedisSentinel($host, $port, $timeout)`, which
phpredis 6 replaced with an options array; the ArgumentCountError was
swallowed and the connection failed with "No Sentinel could resolve
master" even with a healthy Sentinel. Its cluster path routed commands
through clients that cannot route raw commands (Predis) or need a node
for server commands (`RedisCluster`).

### Prior Art

- Redis documentation, "Sentinel clients guidelines": ask the Sentinels
  in turn with `SENTINEL get-master-addr-by-name`, then connect.

## Decision

- Sentinel: SentinelConfig lists the Sentinels and the service; each
  driver asks them in order with that command over its own client
  (no RedisSentinel class), then connects to the master with the
  connection's credentials and database. No answer from any Sentinel
  throws ConnectionException 6202.
- Cluster is not offered in 4.0.0; it needs per-command key routing that
  a later release can add over the same Command values.

## Consequences

### Positive

- Sentinel works on phpredis 6 and Predis alike, verified against a
  local Sentinel.

### Negative

- Applications on Redis Cluster use their driver directly for now.
- Master discovery happens when a connection opens; after a failover
  the next connection finds the new master.

## Alternatives Considered

- **Fix the RedisSentinel call:** still two discovery paths with
  different behaviour, and Predis's replication mode answers raw
  commands from the master only by its own rules.

## References

- Redis documentation, "High availability with Redis Sentinel",
  "Sentinel clients guidelines"; phpredis 6 RedisSentinel options.
