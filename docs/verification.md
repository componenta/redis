# Verification record

## RedisHashSlot::of — 2026-12-12

Contract: [Redis Cluster specification](https://redis.io/docs/latest/operate/oss_and_stack/reference/cluster-spec/), CRC16/XMODEM and the first brace-pair rule. Test seam: public slot calculation only, independent literal values (official check vector and Python's CRC16 oracle), no internal mocks.

| Slice | Intended RED | GREEN |
| --- | --- | --- |
| CRC16 | [fd88d17 / CI](https://github.com/componenta/redis/actions/runs/48910807643): one test fails because the new public class does not exist | [bf84f81 / CI](https://github.com/componenta/redis/actions/runs/48910918906): 1 passed |
| Hash tags | [8fc6a29 / CI](https://github.com/componenta/redis/actions/runs/48911015391): 5 failed, 5 passed on PHP 8.5, wrong slot for tagged keys | [643de13 / CI](https://github.com/componenta/redis/actions/runs/48911084024): 10 passed, 10 assertions on each PHP 8.4.28 and 8.5.13 |

Pest 4.7.8, real hosted CI. Initial bootstrap failure was a missing tests directory, not behavior RED. No expectations changed between the failing test commit and its implementation.

Supplemental independent check: PHP 8.4.24, source blob 8437cfc076623e7cdc8554c1fabbd325676ab3c7 verified with git hash-object; php -l passed. 20,263 deterministic keys (all single bytes, empty key, brace cases, random binary strings, and tagged/empty-tag cases) compared against Python binascii.crc_hqx with independently selected hash material; 0 mismatches. This diagnostic is not a live Redis integration test or a coverage/mutation result.

Ordinary static review checked byte preservation, first empty tag handling, offset bounds, bounded integer arithmetic and output range. Independent sub-agent review was not executed.

The next gates are RedisHashSlot shared-slot detection if needed by consumers, keyspace, command/script and transport slices, real Redis CLUSTER KEYSLOT differential integration, performance, coverage and mutation. No transport or consumer migration has been verified.
