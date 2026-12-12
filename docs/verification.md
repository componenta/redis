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

## Keyspace and shared slot — 2026-12-12

| Public behavior | Observed RED | Observed GREEN |
| --- | --- | --- |
| Exact byte composition and consumer key formats | [e762896 / CI](https://github.com/componenta/redis/actions/runs/48912157331): 9 failed (class absent), 10 passed | [0d8d3ff / CI](https://github.com/componenta/redis/actions/runs/48912226124): all contracts and analysis passed |
| Explicit hash tag invariant | [28bef47 / CI](https://github.com/componenta/redis/actions/runs/48912326493): 4 failed, 19 passed on PHP 8.5 | [5297b51 / CI](https://github.com/componenta/redis/actions/runs/48912394155): all contracts and analysis passed on both PHP versions |
| Restored configuration validation | [4a1095e / CI](https://github.com/componenta/redis/actions/runs/48912472242): 5 failed, 24 passed on PHP 8.5 | [bb7c688 / CI](https://github.com/componenta/redis/actions/runs/48912545850): 29 passed on PHP 8.5, both matrix jobs passed |
| Common slot, including equal slots from distinct hash materials | [0b13699 / CI](https://github.com/componenta/redis/actions/runs/48912666775): 6 failed (method absent), 29 passed on PHP 8.5 | [16a61ce / CI](https://github.com/componenta/redis/actions/runs/48912743245): 35 passed, 36 assertions on PHP 8.4.28 and 8.5.13, PHPStan maximum level passed |

Pest 4.7.8. No changed assertions between RED and GREEN. The keyspace fixtures use literal existing formats, not the implementation. For the common-slot collision, Python binascii.crc_hqx independently confirmed key:56 and key:3200 both map to slot 14754, and the auth and binary tag literals. The original slot algorithm is now shared by of and common; equal hash material skips repeated CRC computation.

The reviewed skills repository HEAD remained 91f8c6a1ac0bccd590c4b1b06d5072c1355cecc0, so the prior reviewed TDD snapshot was reused. No new standalone integrity-script run or independent sub-agent review. Ordinary review checked exact concatenation, explicit tag identity, serialization type/shape validation, and common-slot collision handling. No timing improvement measured. No real Redis, coverage or mutation run in this slice. No consumer migration.

Next: define and exercise the neutral raw command/script execution boundary and failure classification, then real client adapters.
