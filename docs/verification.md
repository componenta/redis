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

## Neutral command and script contracts — 2026-12-12

| Public behavior | Observed RED | Observed GREEN |
| --- | --- | --- |
| Exact EVAL delegation, binary arguments, routing and reply preservation | [0893779 / CI](https://github.com/componenta/redis/actions/runs/48913777463): 1 failed, 35 passed on PHP 8.5, interface absent | [e9681ec / CI](https://github.com/componenta/redis/actions/runs/48913869661): both PHP jobs and analysis passed |
| Invalid ordered string lists rejected before dispatch | [fd92a6f / CI](https://github.com/componenta/redis/actions/runs/48913977553): 9 failed, 36 passed on PHP 8.4, expected exception absent | [94ed190 / CI](https://github.com/componenta/redis/actions/runs/48914053731): both PHP jobs and analysis passed |
| Typed failures propagated without replay | [6762c53 / CI](https://github.com/componenta/redis/actions/runs/48914125812): 4 failed, 45 passed on PHP 8.5, exception classes absent | [4d76c04 / CI](https://github.com/componenta/redis/actions/runs/48914211837): 49 passed, 72 assertions on each PHP 8.4.28 and 8.5.13, PHPStan maximum level passed |

Pest 4.7.8. No changed assertions between RED and GREEN. Tests observe the script executor through its public API and a test double representing the external command transport. The double does not run Lua or validate a driver. The verified guarantees are exact request construction, pre-dispatch validation and failure preservation/no replay by the bridge. They do not prove actual Redis execution or classification by a concrete transport.

Ordinary review checked the two explicit public execution interfaces, ordered string validation, null vs scalar/list result forwarding, effect propagation and conservative exception semantics. The reviewed skills repository HEAD was unchanged (91f8c6a1ac0bccd590c4b1b06d5072c1355cecc0). No new standalone integrity-script run or independent sub-agent review. No real Redis, coverage or mutation check performed in this slice. No consumer migration.

Next: implement and exercise a concrete transport. Preserve the Lock adapter's integer reply framing checks and no-retry guarantees, and the Rate Limiter adapter's existing routing and bounded transport guarantees. Validate supported RESP2 replies and real driver failures before migration.

## Native PhpRedis integer-script transport — 2026-12-12

| Public behavior | Evidence |
| --- | --- |
| Real server integer EVAL reply | Intended RED [084f55d / CI](https://github.com/componenta/redis/actions/runs/48916276563): both environments installed dependencies, started Redis, passed the 49 core tests and failed the new integration test because the class was absent. GREEN [80562e5 / CI](https://github.com/componenta/redis/actions/runs/48916422809): both real-server jobs and maximum-level PHPStan passed. |
| Ported native transport compatibility | [c6262f5 / CI](https://github.com/componenta/redis/actions/runs/48916659501): binary key/argument preservation, direct request validation, retry/timeout rechecks, transaction/pipeline/disconnected states, unsupported reply classification, actual mutation before a server error, and clone/serialization guards. Characterization of the port, not additional historical RED/GREEN. |
| Controlled loopback network failures | [9ee44c6 / CI](https://github.com/componenta/redis/actions/runs/48916809091): 26 integration tests (78 assertions) and 49 core tests (72 assertions) on both environments. Six fault cases confirmed the conservative outcome, persisted effect (zero or one), invalidated executor and absence of replay. A disposable local fixture and random test keys were used; no external endpoint. |
| Process isolation and optional extension | [e27fc79 / CI](https://github.com/componenta/redis/actions/runs/48916965899): 49 core tests (72 assertions) without ext-redis, and all contracts on both real-server environments, including fork isolation. |

Final matrix: PHP 8.4.28 + Redis 7.4.12 and PHP 8.5.13 + Redis 8.4.10, phpredis 6.3.0, Pest 4.7.8. Each server job passed 49 core + 27 integration cases (76 total, 154 assertions) and PHPStan maximum level. The extension-free PHP 8.4 job passed all 49 core cases. No changed assertions between the initial intended RED and GREEN. Subsequent characterization checks were not represented as historical TDD failures.

Ordinary review compared the new native transport with the original Lock source (blob 11ecef084b25a5da8dc815bd2b81e73cb6089fab), including complete integer framing, pre-dispatch failure boundary, configuration and lifetime guards. The skills HEAD was unchanged; no new standalone integrity-script run or independent sub-agent review. The declared 6.1–6.x native extension target is not a verified matrix for all releases. No full coverage, mutation, performance, cluster/TLS/failover or consumer migration verification in this slice. Native transport intentionally supports only integer EVAL; arbitrary RESP2 reply types still need another concrete transport. Next: Predis raw RESP2 execution, then the native socket port and consumer migrations.

## Predis synchronous RESP2 transport — 2026-12-12

| Public behavior | Evidence |
| --- | --- |
| Real Predis PING reply | Intended RED [ab25a43 / CI](https://github.com/componenta/redis/actions/runs/48918182970): real Redis started, 27 existing integration cases passed, the new test failed because the class was absent. [885a4b0 / CI](https://github.com/componenta/redis/actions/runs/48918423145): new behavior passed on both server jobs, but PHPStan reported eight boundary typing/ownership issues. Full GREEN [b11f864 / CI](https://github.com/componenta/redis/actions/runs/48918548835): all matrix jobs and maximum-level static analysis passed. |
| Binary data, RESP2 response shapes, Streams, complete error replies, request/configuration validation and ownership | [e171348 / CI](https://github.com/componenta/redis/actions/runs/48918736116): both real-server jobs and analysis passed. Characterization of the implemented transport, not additional historical RED/GREEN. |
| Controlled loopback transport loss and extension-free operation | [b943200 / CI](https://github.com/componenta/redis/actions/runs/48918843868): both full server jobs and Predis tests without ext-redis passed; production smoke failed due to a PHP namespace escaping error in CI. [5f8a073 / CI](https://github.com/componenta/redis/actions/runs/48918889914): corrected smoke and all three jobs passed. Eight Predis network cases verify conservative classification, persisted effect (zero or one), absence of replay and invalidation on incomplete replies, including bulk and nested array replies. |

Verified with Predis 3.8.0, phpredis 6.3.0 where installed and Pest 4.7.8. PHP 8.4.28 + Redis 7.4.12 and PHP 8.5.13 + Redis 8.4.10 each passed 49 core + 69 integration cases (118 total, 258 assertions); the integration cases comprise 27 PhpRedis and 42 Predis cases. PHPStan maximum level passed on both. PHP 8.4 without ext-redis + Redis 6.2.24 passed 49 core and 42 Predis cases (91 total, 176 assertions). Installation with --no-dev and production dependency smoke also passed. No changed assertions between the initial intended RED and GREEN.

Ordinary review inspected the Predis 3.8.0 connection, raw command, RESP2 protocol processor, stream and retry implementation. The adapter uses the existing Predis codec with stricter line and bulk completion checks, a dedicated owned single-node connection and direct raw execution. No independent sub-agent review or new standalone TDD snapshot integrity check was performed in this slice. No coverage, mutation, throughput or latency benchmark was run. TCP verified; Unix socket, TLS, authentication variants, additional Predis releases and failover not verified. No consumer migration or release publication. The remaining major transport work is the native socket transport and consolidation of shared request validation, followed by consumer migrations and full verification.

## Native socket transport extraction and validation unification — 2026-12-12

Source baseline: componenta/rate-limiter-redis, refactor/unify-throttle-rate-limiter. Original RedisSocketExecutor blob 6df03dcf9ce42e90867412b5c45c5ee8eb3928f8, RespConnection a7db51ce95a83038bbd94603edd25e5099909e02, DnsName d710405c191c4e1607a804ab4fcd33693b332d46, TlsCertificateIdentity a3f495da7999c39288e4dc46418becd76af6f968. Port retains existing bounded reply and transport behavior, replacing domain exceptions and duplicate slot calculation. The default script contract now conservatively avoids error-code-based replay; only explicit audited reserved-error scripts retain the original cached execution and redirect path.

| Slice | Evidence |
| --- | --- |
| Real native socket reply | Intended RED [683786e / CI](https://github.com/componenta/redis/actions/runs/48965155809): real-server jobs failed because RedisSocketExecutor was absent, with 69 existing integration cases passed on PHP 8.5. GREEN [ef03bdf / CI](https://github.com/componenta/redis/actions/runs/48965295079): both full server jobs, PHPStan maximum level and portable job passed. |
| Public ported transport contracts and real script error/cache behavior | [b95b193 / CI](https://github.com/componenta/redis/actions/runs/48965487314): 49 core + 154 integration cases on both server jobs; 85 socket cases on Redis 6.2 without ext-redis. Ported 33 existing public test definitions with their data sets, excluding internal cache reflection and consumer-specific tests. Added real default-script error and opt-in cache recovery checks. |
| Internal request validation consolidation | [829abb5 / CI](https://github.com/componenta/redis/actions/runs/48965697628): 49 core + 160 integration cases (209 total, 393 assertions), maximum-level analysis passed on both server jobs. Six additional public socket validation cases, 91 socket cases on Redis 6.2. Behavior-preserving refactoring and characterization tests, not fabricated RED/GREEN. |
| TLS and actual three-primary cluster | [4a54fbb / CI](https://github.com/componenta/redis/actions/runs/48965947328): all four jobs passed. 11 separate topology cases, 125 assertions; real mutual TLS, typed SAN checks with TLS 1.2/1.3, CA/identity rejection and timeout, actual three-primary Redis Cluster routing and real server CLUSTER KEYSLOT comparisons. |

Final observed matrix: PHP 8.4.28 + Redis 7.4.12 and PHP 8.5.13 + Redis 8.4.10 each passed 49 core + 160 integration cases (209 tests, 393 assertions), including 27 PhpRedis, 42 Predis and 91 native socket cases. PHPStan maximum level passed. PHP 8.4 without ext-redis + Redis 6.2.24 passed 49 core, 42 Predis and 91 socket cases (182 tests, 311 assertions), and the production dependency smoke passed. The separate topology job passed 11 tests (125 assertions). Total distinct cases across the full and topology suites: 220. No new standalone TDD snapshot integrity check or independent sub-agent review; the reviewed skills HEAD remained 91f8c6a1ac0bccd590c4b1b06d5072c1355cecc0. No coverage, mutation or benchmark evidence in this slice. No consumer migration, real cluster replica failover/resharding or full broader native RESP2 command contract verification yet. The original source tests not ported at this seam remain in Rate Limiter and must be run during its migration. Next: verify script reserved-error contract at each consumer, migrate Lock and Rate Limiter on dedicated branches, then Queue; assess need for broader native socket command support and complete final quality gates.

## First consumer integration — Lock Redis, 2026-12-12

Verified migration candidate: [componenta/lock-redis, refactor/unify-redis-transport](https://github.com/componenta/lock-redis/tree/refactor/unify-redis-transport), implementation commit [a3cb143](https://github.com/componenta/lock-redis/commit/a3cb143fd9c9e96ffc21cc8fb8300a00189f4604), documentation commit [fecad0b](https://github.com/componenta/lock-redis/commit/fecad0bc89af2812389ef91add53d31e393eb7ce). The consumer pins this library at 144fb985fa9409315061ca03ce3fbfbad48415b9 using a provisional ^1.0 package dependency in a CI-only path fixture. Its duplicate script interface and native PhpRedis executor were removed from the candidate. RedisLeaseManager now uses shared RedisScriptExecutorInterface, RedisScript, RedisOperationEffect and RedisKeyspace. Lease Lua and the persisted key format remain unchanged. Domain exception translation preserves the neutral failure as previous cause and never assumes that an ambiguous mutation did not execute.

The migration passed six new TDD cases (observed [RED](https://github.com/componenta/lock-redis/actions/runs/48967033012), then [GREEN](https://github.com/componenta/lock-redis/actions/runs/48967259058)); 22 Pest cases / 166 assertions, all 6 PHP/Redis configurations, PHPStan MAX, 144 network fault cases and 4 native short-write checks. [Exact driver matrix](https://github.com/componenta/lock-redis/actions/runs/48967259065): 3/3 phpredis versions, 72 further fault cases. Lua model: 101,080 comparisons. [Mutation](https://github.com/componenta/lock-redis/actions/runs/48967259075): 115/120 PHP mutants (95.83%), 20/20 targeted Lua faults; scope is consumer PHP, not the extracted Redis transport. [Load](https://github.com/componenta/lock-redis/actions/runs/48967259073): 60,000 operations and 6,400 critical sections without incompatible overlap or lost updates. Consumer coverage 105/111 executable PHP lines (94.59%). Transport diagnostics were retained as integration/dependency regression checks.

Status: verified candidate branch, not merged to the consumer main. No release published; provisional Lock/Clock/Redis dependencies must be coordinated before merging. Rate Limiter and Queue migrations, central Redis coverage/mutation audit and performance comparison remain open.

## Consumer migrations and central quality audit — 2026-12-12

All consumers remain on their existing unification branches, without a merge into main:
- [Lock Redis](https://github.com/componenta/lock-redis/tree/refactor/unify-lock-contracts), fecad0b, verified previous consumer matrix.
- [Rate Limiter Redis](https://github.com/componenta/rate-limiter-redis/tree/refactor/unify-throttle-rate-limiter), 5fc8a8c, [20/20 CI jobs](https://github.com/componenta/rate-limiter-redis/actions/runs/48969536708), 99.0% consumer PHP line coverage and 99.72% mutation score; real cluster failover and persistence.
- [Queue](https://github.com/componenta/queue/tree/refactor/unify-redis-delivery), 8649485, [3/3 CI jobs](https://github.com/componenta/queue/actions/runs/48970140444), 335 tests, 95.9% line coverage and 81.95% mutation score. [Additional Queue validation and settlement contracts](https://github.com/componenta/queue/actions/runs/48971831868) at ead2ed7c pass all three Redis versions: 363 tests, 4596 assertions, 96.5% line coverage and 83.64% mutation score (1130 tested, 148 untested, 75 uncovered, 10 timeouts). These scores apply to each consumer's own PHP source, not this library.

The central audit is on refactor/unify-redis-contracts. It adds a complete PCOV and Pest mutation job with standalone Redis, TLS and a real three-primary cluster; all tests run on the same job. No production source changed during this audit slice. Existing public seam tests and independent certificate/CRC component checks from consumers were adapted rather than inventing assertions about the private implementation. The independently calculated polynomial reference exhaustively checks all 65,536 two-byte keys and collision partitions and deterministic binary/tag cases. A native-driver model extends the real external Redis class, with no network or private executor access; real-server tests remain separate.

| Evidence | Tests / observations |
| --- | --- |
| [Initial complete baseline](https://github.com/componenta/redis/actions/runs/48970886708) at 28f89a6 | 220 passed, 518 assertions, 86.8% PHP line coverage, mutation score 93.27% (1373 tested, 99 uncovered of 1472). |
| [Expanded fixture port](https://github.com/componenta/redis/actions/runs/48971222987) at 60bd23c | An incomplete test extraction caused a syntax failure. This was corrected, not a production RED. |
| [Authentication/TLS checks](https://github.com/componenta/redis/actions/runs/48971367236) at 55ffe16 | Normal tests passed; the parallel mutation baseline exposed a cross-file fixture dependency. The fixture was made explicitly includable and expected CA-rejection warnings checked locally. |
| [First complete improved result](https://github.com/componenta/redis/actions/runs/48971552632) at 70b4d0c | 302 passed, 1870 assertions, 94.9% PHP line coverage, 98.64% mutation score. |
| [Final observed quality matrix](https://github.com/componenta/redis/actions/runs/48972016285) at 2f8d0e8 | 5/5 jobs, 308 tests, 1883 assertions in complete quality suite; 94.9% coverage; 98.64% mutation score (1452 tested, 20 uncovered of 1472). No mutation timeout or untested count reported. |

The full PHP 8.4/Redis 7.4 and PHP 8.5/Redis 8.4 standalone jobs passed 111 core + 182 integration tests (293 each), with PHPStan MAX. Without ext-redis on Redis 6.2: 111 core + 45 Predis + 91 native socket cases (247), production dependency boundary passed. Separate topology job: 15 tests, 159 assertions, including real TLS and Unix sockets for Predis, typed certificate identity verification and three-primary cluster. Real Predis ACL authentication, selected database and TCP scheme alias verified. All tests are against disposable local fixtures. No independent subagent review or new standalone skill snapshot integrity script was run; skill repository HEAD unchanged.

Initial regression floors in the central quality job are 94% PHP line coverage and 90% mutation score. The desired 95% line coverage is not yet achieved (94.9% rounded); the uncovered exceptional paths must be reviewed for actual reachability before adding tests. These floors are new, not a lowering of an existing gate. Queue still has surviving/uncovered/time-out mutations; no claim of 90% mutation score there. Central Redis performance comparison, additional optional driver version matrices, broader contract review and release coordination remain open. No release or main merge authorized.

### Closure of the central Redis coverage target

[CI 48972328748](https://github.com/componenta/redis/actions/runs/48972328748) confirmed the initial 94%/90% regression floors on revision 294e50d. [CI 48973399750](https://github.com/componenta/redis/actions/runs/48973399750) on d8d82cc5a8e568a923cdff75d2268ca7c26b521e passed all five jobs, with 312 tests, 1895 assertions, 95.2% PHP line coverage and a 98.64% mutation score (1452 tested, 20 uncovered out of 1472). The four additional cases verify preservation of definite server refusal codes and read-only classification after loss of a confirmed reply, without replay or a persisted mutation. No production source changed. The 95% line-coverage target is now measured, and the CI regression floor is raised to 95%; mutation minimum remains 90%. The new threshold requires its own CI result. Main remains unchanged. Exceptional/unreachable paths, independent performance comparison and release coordination remain open.

## Reused keyspace optimization and consumer revalidation — 2026-12-12

The 95%/90% floors subsequently passed in all five jobs at baseline `577091c30c50b5a1132c646fa4b2a2818e5d78e7`: [CI 48973831105](https://github.com/componenta/redis/actions/runs/48973831105). This change remains on `refactor/unify-redis-contracts`.

`RedisKeyspace` now computes its immutable prefix/tag segment once during construction. Public properties, accepted inputs, binary key bytes and the two-field serialization format are unchanged. The cache holds one string, never suffixes or a growing map. It is restored by the existing validated constructor path. Lock and Rate Limiter retain keyspaces for repeated use; Queue uses one to construct its three stored keys, so a Queue operation speedup is not implied.

This is a behavior-preserving refactor, not a bug fix with a fabricated RED. The original 111 core tests passed first. Two public reuse/clone/restoration dataset cases use literal binary expectations and pass against both the previous source and the candidate. Candidate `RedisKeyspace.php` SHA-256: `3583f87d162d9fcda627659bd6f2802a9e0b486bd117c31abc89cba5568f7c07`.

| Local verification | Result |
| --- | --- |
| Core, PHP 8.5.13 / Pest 4.7.8 | 113 passed, 1,373 assertions |
| Real standalone Redis 7.4.2 / phpredis 6.3.0 / Predis 3.8.0 | 186 passed, 387 assertions; no skipped cases |
| Focused keyspace suite on previous and candidate source | 21 passed, 44 assertions on each |
| Focused keyspace mutation, Xdebug 3.5.3 | 42/42 detected, 100%; one source file, no uncovered or surviving mutation |
| PHPStan 2.4.0, maximum level; Composer strict validation | Passed |

Focused mutation command: `XDEBUG_MODE=coverage php vendor/bin/pest tests/RedisKeyspaceTest.php --mutate --class='Componenta\Redis\RedisKeyspace' --no-cache --min=90`. An initial invocation also supplied `--everything`, which overrides the class filter in Pest's installed mutation plugin and generated unrelated uncovered mutations. That invocation was rejected as incorrectly scoped; it is not a full-library mutation result. Full-library coverage/mutation and PHP 8.4/topology acceptance remain the existing CI jobs, with unchanged thresholds.

### Measured cost

The same benchmark runs against the exact old and new source in separate PHP processes: seven alternating pairs, seven samples of 300,000 operations per scenario, 10,000 warm-up calls. PHP 8.5.13 CLI, OPcache CLI disabled, JIT disabled. Results consume the produced length and exact key bytes are checked separately. See [the reproducible comparison](../benchmarks/README.md).

| Scenario | Median old ns/op | Median new ns/op | Median paired new/old ratio | Paired range |
| --- | ---: | ---: | ---: | ---: |
| Reused, untagged | 90.00 | 49.74 | 0.5855 | 0.5175–0.9060 |
| Reused, tagged | 138.06 | 55.56 | 0.3993 | 0.3143–0.5623 |
| Construction plus one untagged key | 218.85 | 228.36 | 1.1163 | 0.8170–1.6962 |
| Construction plus one tagged key | 317.92 | 478.77 | 1.3798 | 1.0207–1.8958 |

Medians of individual timings and medians of paired ratios are distinct statistics. The shared runtime was noisy: the reliable direction is faster repeated key assembly, with additional construction work. These are method-level measurements, not Redis request or consumer throughput gains. Retained allocation increased by 72 bytes per object for both short-prefix fixtures. That is a before/after delta of equal retained-object batches, not an absolute object-size claim; the additional string's cost grows with prefix/tag length.

A separate Lock comparison held its consumer revision, transport, configuration and Redis server fixed and changed only the loaded keyspace source. Five alternating pairs, 50 warm-up and 300 measured lease cycles per trial, completed 3,000 cycles / 12,000 operations with all lease and cleanup checks passing. The median paired cycle ratio was 0.9351, but individual ratios ranged from 0.4736 to 1.2744. The end-to-end speedup is therefore unproven; no consumer latency improvement is claimed from this noisy experiment.

### Consumer candidate acceptance

The previously pinned Redis production sources at `144fb985` (Lock) and `a22ada5` (Limiter/Queue) were identical to the central baseline. Consumers were exercised with copied candidate source, verifying every installed Redis source file by SHA-256; local path-package metadata still identifies the base commit plus this working diff. No production Composer constraint or consumer implementation was changed to obtain these passes.

| Consumer revision | Local candidate result |
| --- | --- |
| Lock `e8e3840aaed3b9805584d867ebe3626bd267adb9` | 22 Pest tests / 166 assertions, 16 portable cases, process isolation, real concurrent lease operations, ACL/configuration and 24 transport regressions; PHPStan MAX |
| Rate Limiter `7b5e96b1958e46c76ece6f266f418706c15e8016` | 372 passed / 28,455 assertions; PHPStan; 51 explicit environment skips for Redis 8.4 or unavailable topology fixtures |
| Queue `4797c5d0596f2426eb34ea3416f8187e49ae1372` | 452 passed / 4,931 assertions, no skips; PHPStan MAX, style and example |

The consumers' existing CI-only exact-source pins now all select published commit `5b6419b56e24c0f20a1b9b9a358cb052ba431882`; their full remote matrices passed as recorded below. The skipped Limiter topology/Redis-8.4 cases and central Unix socket topology were not verified locally and retain separate CI evidence. Main branches and releases remain unchanged.

Independent review checked immutable ownership, binary serialization, clone/restoration and repeated initialization failures; no blocker found. A separate public real-Redis experiment rejected a proposed Predis normalization fast path: bulk/Streams latency did not improve reliably and large status lists regressed. That prototype was not added to production. Skill sources were rechecked at `Shelamkoff/skills` `91f8c6a1ac0bccd590c4b1b06d5072c1355cecc0` (PHP Pro 1.1.3, PHP Pest Testing 1.4.5); bundled TDD integrity passed for all five locked files at `f72828b1963140a33111a18bb3c4c64ebac305bc`. Design Software Interfaces 1.1.1 guided the ownership and API-family review. These were ordinary independent reviews; the unavailable external code-review workflow is not claimed.

### Published CI acceptance

All eight runs below completed successfully: **41 jobs passed, zero failed, skipped or pending jobs**. These job counts do not count environment-skipped individual tests as passes.

| Repository / published revision | Current remote evidence |
| --- | --- |
| Redis `5b6419b56e24c0f20a1b9b9a358cb052ba431882` | [5/5 jobs](https://github.com/componenta/redis/actions/runs/48979987058): PHP 8.4/8.5, real Redis 7.4/8.4, portable extension-free Redis 6.2, TLS/Unix/cluster topology and full quality |
| Lock `47e0cfe8cb64485f2cd0859e399b61ab0cfbe8ad` | [6/6 verification](https://github.com/componenta/lock-redis/actions/runs/48980139832), [3/3 phpredis versions](https://github.com/componenta/lock-redis/actions/runs/48980139876), [load](https://github.com/componenta/lock-redis/actions/runs/48980139840), [mutation](https://github.com/componenta/lock-redis/actions/runs/48980139944) |
| Rate Limiter `d18f131d6adaceca0c96865a54a796b584d87378` | [20/20 CI jobs](https://github.com/componenta/rate-limiter-redis/actions/runs/48980144187), including cluster/resharding, primary failover, replication, Redis 7.4/8.4 persistence and TLS; [paired migration benchmark](https://github.com/componenta/rate-limiter-redis/actions/runs/48980144207) |
| Queue `b7da8c71af5983c724f9099b82f1e53441ec7408` | [4/4 jobs](https://github.com/componenta/queue/actions/runs/48980149591): Redis 6.2/7.4/8.4 checks and the existing paired migration benchmark |

The central quality log reports **314 passed / 1,919 assertions, 95.2% PHP line coverage, 1,452/1,472 detected mutations (98.64%) and 20 uncovered mutations**, with no surviving or timeout mutations reported. The established 95% line / 90% mutation gates passed. The focused 42/42 keyspace result above is not substituted for this complete run.

Consumer metrics concern their own source scopes. Lock reports 105/111 executable PHP lines (94.59%), 115/120 detected PHP mutations (95.83%, five survivors) and 20/20 targeted Lua faults. Its load job completed 60,000 operations and 6,400 critical sections across 16 clients without incompatible overlap or lost updates. Rate Limiter reports 99.0% line coverage and 723/725 detected mutations (99.72%, two uncovered). The standalone quality configuration has 404 passed / 19 environment skips / 37,894 assertions; TLS has 414 passed / nine environment skips / 38,032 assertions, with complementary topology jobs recorded above. The existing stress profile completed 480,000 operations with zero observed allocated-memory growth in its workers; this is one CI environment, not a production throughput guarantee.

Each of Queue's Redis 6.2/7.4/8.4 jobs reports 452 passed / 4,931 assertions, no test skips, and 98.9% line coverage. Its mutation result is **1,279 detected + 93 surviving/untested + 66 uncovered + seven timeouts = 1,445 total**. Strict detection is **88.51%**; Pest's displayed 89.00% counts timeouts in the numerator. The desired Queue 90% gate is still open: at this denominator it needs at least 1,301 detections, 22 more than observed. Successful CI execution is not evidence that this separate quality target has been met.

The integration scope is Lock, Rate Limiter and Queue on their unification branches. A bounded repository check also confirmed that `componenta/cqrs-transport-redis` remains active, not archived, at main `db58f47c784d00a27ab54a6417a5e0e553382a5e`, with its own command contract and Predis 2.3 adapter. Its [separate migration to cqrs-queue](https://github.com/componenta/queue/blob/b7da8c71af5983c724f9099b82f1e53441ec7408/docs/integrations.md#migration) retains old workers for draining existing messages. This slice does not claim removal of every legacy Redis boundary in the organization. Coordinated stable dependency releases, that migration, Queue's outstanding mutation work and review of the remaining uncovered central paths remain separate work.

## Remaining mutation classification — 2026-12-12

The report-only revision `8f3d27b82812726caf89c9b1bb809785c995461a` also
passed [all five CI jobs](https://github.com/componenta/redis/actions/runs/48980873971).
Its quality job `150653184091` retains the full result: 314 tests / 1,919
assertions, 95.2% line coverage, 1,452/1,472 detected mutations (98.64%),
20 uncovered, with no surviving or timeout mutations reported.

All 20 uncovered entries were reviewed against the current source, public
contracts and existing tests. The result is not a new official mutation score:

| Classification | Count | Evidence and remaining limit |
| --- | ---: | --- |
| Existing public tests detect the mutation when explicitly selected | 12 | Five initial executor state flags, four native timeout boundary mutations, the initial RESP buffer and two initial offsets; each produced the expected public test failure |
| Equivalent initial deadline | 2 | `request()` unconditionally replaces the initial value before its first read; both public replay checks pass |
| Defensive paths or internal boundaries without an established public trigger | 6 | Predis exceptional cleanup, native stream setup cleanup, two certificate budget boundaries and two native certificate export guards; detection is not claimed |

### Why existing tests do not enter the reported numerator

Pest 4.7.8 uses mutation plugin 4.0.1 (`d9b32b60b2385e1688a68cc227594738ec26d96c`)
and php-code-coverage 12.5.8. The plugin's
[test selector](https://github.com/pestphp/pest-plugin-mutate/blob/d9b32b60b2385e1688a68cc227594738ec26d96c/src/MutationTest.php)
uses only test IDs mapped to the mutated source lines. An empty mapping is
reported as `Uncovered` without executing the mutation.
[The Pest documentation](https://pestphp.com/docs/mutation-testing#pest-mutate-ignore)
describes this limitation for non-executable declaration lines.

Coverage exports confirmed the missing declaration mappings with both PCOV
1.0.12 / PHP 8.4.28 and Xdebug 3.5.3 / PHP 8.5.13. PCOV checked the two
socket/Predis tests (two assertions); Xdebug checked all 12 baseline cases
(22 assertions). The called public methods have the expected test IDs,
but property initializers are absent; Xdebug also
omits the native timeout constants. Changing the coverage engine therefore
does not repair this selection. The installed `--everything`, `--class`,
`--id` and `covers()` mechanisms do not provide an all-tests fallback for
these unmapped declarations.

The separate replay used `PEST_MUTATION_TESTING` and `PEST_MUTATION_FILE`,
the plugin's own worker stream override, with one exact source change per
scratch file. Existing socket and Predis tests used disposable Redis 7.4.2;
existing native timeout tests used the approved external driver model.
Their baselines passed 12 tests / 22 assertions. All 12 targeted mutations
failed for the expected reason: an invalid first-operation state, an
incorrect accepted/rejected timeout boundary, or the wrong RESP result.
Startup failures and timeouts were not counted. Original source hashes
remained unchanged.

| Source / mutation group | CI IDs | Replay classification |
| --- | --- | --- |
| Socket initial busy flag | `fd522c5851ff2a36` | Detected by the existing binary EVAL test |
| Predis initial busy/failed flags | `c7aed402ac4ef7a2`, `e42fe2e4410c2e26` | Detected by the existing first PING test |
| Native timeout lower/upper constants | `20f01f31689a46b0`, `fd3d71c5836dcc2e`, `9298cb84724ea6ba`, `5338f8370e806f8f` | Detected by the existing literal boundary tests |
| Native initial busy/failed flags | `1e60b7471e6be9ff`, `6abcdccfec4c422e` | Detected by the existing accepted-boundary tests |
| RESP initial buffer/offset | `307ba6f7367c8231`, `b4e90611c6588cff`, `34035aad57754456` | Detected by the existing binary EVAL test |
| RESP initial deadline | `0b5f7573bd9348de`, `ac3a9693fc7fba12` | Equivalent before the first public request |
| Predis / native setup cleanup | `05e8302c87ce6109`, `8c6f18eb2cc94878` | No supported deterministic public trigger established |
| Certificate budget boundaries | `bdbfa5539940cb20`, `1a57b9ba1612d797` | Public reachability of the exact internal boundary not established |
| Native certificate export guard | `badab093ebb62c75`, `ad5935f8aff0f246` | No supported deterministic public trigger established |

The six defensive cases remain open evidence limits; they are not declared
universally equivalent or removed from the denominator. The two deadline
cases remain in the official denominator as well. This review found no new
public regression gap among these 20 entries. No private-state tests,
duplicate assertions, vendor patches or declaration rearrangements were
introduced to change coverage metadata. Production source, dependency pins,
the 95%/90% gates and main branches are unchanged.

### Queue regression continuation

Queue revision `2bcf4914980617c0660ec43bab9195c8d92fe7b3` adds two public
regression cases through the common external execution interface: rejecting
a negative persisted delivery offset even when the resulting total would be
positive, and continuing to use a receiver after a short positive idle wait.
The original implementation passes both. Scratch sensitivity checks verified
the expected public failures for all three targeted mutations; this is a
test-only strengthening, not a production bug-fix RED/GREEN claim.

[CI 48983250713](https://github.com/componenta/queue/actions/runs/48983250713)
passed the Redis 6.2/7.4/8.4 matrix and paired migration benchmark. The exact
shared production source remains pinned to `5b6419b`. Each server job reports:

| Queue metric | Prior `b7da8c7` | Current `2bcf491` |
| --- | ---: | ---: |
| Tests / assertions | 452 / 4,931 | 454 / 4,938 |
| PHP line coverage | 98.9% | 99.0% |
| Detected mutations | 1,279 | 1,282 |
| Surviving / untested | 93 | 90 |
| Uncovered | 66 | 66 |
| Timeouts | 7 | 7 |
| Strict detected / 1,445 | 88.51% | 88.72% |
| Pest displayed score, including timeouts | 89.00% | 89.20% |

No test skips are reported. PHPStan MAX, style, platform requirements, the
basic example and the benchmark workload also passed. Benchmark completion
does not establish an additional performance gain from these test changes.
The strict 90% Queue target remains open: 1,301 detections are required,
19 more at the unchanged denominator. The seven timeouts are not counted
as detections.

Queue's own declaration audit also replayed 12 of its 66 uncovered mutations
against unchanged public tests: two Worker flags, two InMemory poll budgets,
codec depth and seven envelope fields. All 12 were detected, with passing
baselines of 11 tests / 68 assertions. This is supplementary evidence only,
not an adjustment to the raw CI table above. The other skipped declarations
and reviewed survivors retain their reported status; source review of an
equivalent or unreachable candidate does not remove it from the denominator.

An initial local full-mutation invocation was explicitly rejected as invalid.
Workers could not find `php` on PATH; after correcting PATH, an explicit
`--processes=4` option leaked into the non-parallel worker and produced an
unknown-option startup failure. The installed plugin classifies nonzero
worker exits as tested mutations, so its apparent 95.43% from that invocation
is not accepted evidence. Exact worker stderr/stdout confirmed both causes.
With corrected PATH and no explicit process-count option, an unchanged
baseline passed 77 tests / 296 assertions and a known equivalent single
mutation correctly survived. The complete result in the table comes from
the independent published CI matrix, whose commands do not use that option.

## Definite refusal integration fixes — 2026-12-12

The shared executor contract guarantees that `InvalidArgumentException` is
raised before dispatch. Lock and Queue previously classified this definite
refusal as an indeterminate mutation at some direct executor boundaries.
The fixes preserve the original cause and report an ordinary `LockException`
or Queue `TransportException` with outcome `NotApplied`, respectively.
No automatic retry or replay was added.

Lock acquisition and inspection retain the cause; a refused renewal or release
leaves the handle usable for a later explicit action. Queue publication and
settlement use the same definite-refusal mapping, preserving an active
caller-owned delivery after a refused settlement. Consumer cleanup still
closes the local session before attempting Redis cleanup: `NotApplied` refers
to that Redis operation, not to reversal of the local close. Receive and
snapshot paths, where a reservation may already exist, retain their conservative
classification. The new mapping is limited to the direct dispatch boundaries.

| Consumer revision | Regression evidence | Accepted suite |
| --- | --- | --- |
| Lock `adf71482d3b10571eab08b0ac83389615f46702e` | 3 intended pre-fix failures | 26 tests / 199 assertions |
| Queue `45d537112c3ea83456f5c5c1dff564295457ac37` | 7 intended pre-fix failures | 461 tests / 4,990 assertions; 99.0% line coverage |

All 15 jobs for these exact consumer revisions passed:

| CI run | Accepted scope |
| --- | --- |
| Lock [48986212274](https://github.com/componenta/lock-redis/actions/runs/48986212274) | 6/6 matrix jobs |
| Lock [48986212298](https://github.com/componenta/lock-redis/actions/runs/48986212298) | 3/3 native-driver jobs |
| Lock [48986212250](https://github.com/componenta/lock-redis/actions/runs/48986212250) | 1/1 mutation job |
| Lock [48986212241](https://github.com/componenta/lock-redis/actions/runs/48986212241) | 1/1 load job |
| Queue [48986217036](https://github.com/componenta/queue/actions/runs/48986217036) | 4/4 jobs: Redis 6.2/7.4/8.4 and paired benchmark |

Lock reports 117/122 PHP mutations detected (95.90%), 20/20 targeted Lua
mutations detected, and 105/111 executable PHP lines covered (94.59%). Queue
retains 1,282/1,445 strict detections (88.72%), 90 untested mutations, 66
uncovered and seven timeouts. Its displayed Pest score of 89.20% includes
timeouts; the strict 90% target remains open. These public regression tests
verify exception mapping, cause preservation, capability lifetime and absence
of replay at the external Redis interface. They do not prove that an arbitrary
custom executor obeys the before-dispatch exception guarantee.

### Supplementary public temporal oracle

The session artifacts `diagnostics/queue-time-public-results.json` and
`diagnostics/queue-time-public-manifest.json` record 4,870 public scenarios
over 1,238 inputs, including 244 overflow rejections, with zero mismatches.
The independent Python oracle uses arbitrary-precision total microseconds;
PHP observes only Queue's public publisher, receiver, delivery, lease and
failure-store APIs with a controlled clock. The scenarios cover delayed
publication, retry, lease renewal and failure redrive, including exact
eligibility boundaries and recoverable state after an overflow refusal.
The manifest records Queue `2bcf4914980617c0660ec43bab9195c8d92fe7b3`; all four
InMemory source files it hashes are unchanged at `45d5371`. This is supplemental
InMemory evidence, not Redis timing, network or concurrency validation, and
does not add to the Pest totals or mutation numerator above.

The shared Redis production source and consumer pins remain
`5b6419b56e24c0f20a1b9b9a358cb052ba431882`. The preceding central report revision
`0bea1af030c63c8a4d38a98b89867b8416f461ce` passed
[CI 48983714460](https://github.com/componenta/redis/actions/runs/48983714460)
(5/5 jobs); this documentation update does not claim another central code or
test run.

## Queue mapped-header allocation follow-up — 2026-12-12

Queue revision
[`6e4f3169ad567775ddfcd07919aa7e6054f9d2d5`](https://github.com/componenta/queue/commit/6e4f3169ad567775ddfcd07919aa7e6054f9d2d5)
shares one fixed immutable transport Headers value inside `JsonMessageCodec`.
The initializer holds no message, codec, limits or application context. All
admission limits remain per call and per codec. JSON wire bytes and mapped
header values are preserved; the codec's native snapshot is byte-identical in
the tested fixture, and a preceding-version snapshot still works. Shared
Headers identity may change native serialization of a larger composite object
graph; no claim of byte identity for arbitrary object graphs is made.

The exact final codec source SHA-256 is
`5e8dacde3c8e3c08a864d7d516b0a0c89f2a4b3e99b2705825357eaab82009b0`.
The same public codec tests passed on baseline and final candidate: 86 tests /
849 assertions. Complete local acceptance passed 462 tests / 5,005 assertions,
PHPStan MAX, style, platform requirements and the basic example. Source review
was independent. This optimization has GREEN baseline evidence; the real
pre-dispatch defect above has separate RED/GREEN evidence.

Equal warmed batches on PHP 8.5.13 measured no extra allocation per codec.
For 10,000 retained RawMessages, `memory_get_usage(false)` decreased from
11,786,296 to 7,466,296 bytes: 432 fewer bytes per retained result, excluding
the one already initialized shared value. This is a retained-allocation
measurement, not an RSS or total Queue latency claim.

Final-source paired encode ratios were 0.8968 (256 B), 0.9499 (64 KiB) and
0.9471 (fresh codec after shared-value warmup). Every pair range crossed one.
A real Redis 7.4.2 / Predis 3.8.0 run preserved all delivery and cleanup
invariants over 10,000 measured round trips; final-source mean-latency ratios
were 0.9086 and 1.0517 with wide variation. No stable encode percentage, full
Queue speedup or CPU improvement is claimed. The allocation reduction is the
accepted optimization benefit.

The Queue
[verification record](https://github.com/componenta/queue/blob/6e4f3169ad567775ddfcd07919aa7e6054f9d2d5/docs/verification.md#bounded-mapped-header-reuse--2026-12-12)
contains runtime/source identities, all measurement-series summaries,
limitations and the portable comparison command. Earlier prototype results,
including apparent slowdowns, are retained separately and are not relabeled
as final-source measurements. Main branches and releases remain untouched.

Published optimization CI
[48988366743](https://github.com/componenta/queue/actions/runs/48988366743)
passed all four jobs. Redis 6.2/7.4/8.4 each passed 462 tests / 5,005 assertions,
PHPStan MAX, style and 99.0% line coverage. The complete mutation result is
1,285 detected, 91 untested, 66 uncovered and seven timeouts out of 1,449.
Strict detected/generated is 88.68%; Pest displays 89.16% including timeouts.
At this denominator, strict 90% requires 1,305 detections: 20 more than observed.

The added survivor `0b16699acaa633ef` (`InstanceOfToFalse`) unconditionally
recreates the same immutable Headers on every encode, restoring the preceding
allocation behavior while preserving the promised public values. It remains
in the official denominator; no identity assertion, exclusion, timeout credit
or runner change was introduced to remove this allocation-only survivor.

## Mixed-transport leases and Queue survivor review — 2026-12-12

This follow-up changes consumer tests, integration documentation and one
development dependency. Shared Redis, Lock and Queue production sources are
unchanged from their preceding reviewed revisions. All consumer CI fixtures
retain the exact shared Redis source pin `5b6419b56e24c0f20a1b9b9a358cb052ba431882`.
The preceding central report `cebd72f9646773472daf4f3ac7524e137d70059a` passed
[five CI jobs](https://github.com/componenta/redis/actions/runs/48988862359),
including 314 tests / 1,919 assertions, 95.2% line coverage and 1,452/1,472
strict mutation detections (98.64%); 20 uncovered entries remain in that
denominator. Those numbers belong to that revision, not a new local core run.

### Lock: Predis and PhpRedis on the same lease state

Lock revision
[`b771c570772e3c8e1cef310fff79c0e7bc2cef11`](https://github.com/componenta/lock-redis/commit/b771c570772e3c8e1cef310fff79c0e7bc2cef11)
adds an explicit `composer test:redis-predis` profile. The existing public
script interface already supports this composition. Two real managers use
independent Predis and native connections with the same primary, database and
random namespace. The ten scenarios exercise both transport directions:
exclusive acquisition and renewal, shared-reader exclusion of writers,
distinct textual/binary keys, and stale renewal/release after another owner
acquires a successor. Only public acquisition and lease methods are asserted.

All granted handles are tracked for cleanup before the connections close;
TTLs are bounded and the server is disposable. The new file is outside the
default offline test directory and is selected explicitly. Predis `^3.8` is a
development dependency; the consumer's production requirements, Lua and stored
key representation are unchanged. Documentation includes the optional binding
and its connection lifecycle. This is new integration evidence, not a claim
that a production defect was fixed.

| Accepted Lock CI | Result |
| --- | --- |
| [PHP/Redis matrix 48994464431](https://github.com/componenta/lock-redis/actions/runs/48994464431) | 6/6 jobs; PHP 8.4/8.5 × Redis 7.0/7.4/8.4 |
| Mixed Predis/native profile in every matrix job | 10 tests / 64 assertions each, no skips; Predis 3.8.0 and phpredis 6.3.0 |
| Existing default suite in every matrix job | 26 tests / 199 assertions |
| [Native-driver matrix 48994464434](https://github.com/componenta/lock-redis/actions/runs/48994464434) | 3/3 jobs for verified phpredis 6.1.0, 6.2.0 and 6.3.0; this is the existing native profile |
| [Mutation diagnostics 48994464425](https://github.com/componenta/lock-redis/actions/runs/48994464425) | 117/122 PHP detections (95.90%); 20/20 named Lua faults; no timeouts or unclassified errors |
| Adapter PHP executable lines | 105/111 (94.59%); scope excludes the extracted transport and Lua |

All ten triggered jobs passed. The new mixed-transport profile does not expand
the adapter's single-primary deployment model or establish arbitrary failover
safety. No new load result is claimed for this test-only change. Local PHP
8.5.13 / Redis 7.4.2 checks also passed; all 20 installed Redis source files
matched the shared source, and installed Predis matched the existing 3.8.0
fixture. Independent review found no fixture, cleanup or contract blocker.

### Queue: two public test gaps and all 91 survivor classifications

Queue revision
[`3a1bbec2d8860d7d7372b4fc5e39c2d84f4f1f67`](https://github.com/componenta/queue/commit/3a1bbec2d8860d7d7372b4fc5e39c2d84f4f1f67)
strengthens original-cause preservation after automatic failure capture and
warning-free zero exponential backoff with fractional multipliers and large
valid retry ordinals. Current production passes both assertions. Exact scratch
replays of `635e6d6aeb7c33ad` and `e2d54ced03907d27` fail for the intended
cause-identity assertion and PHP diagnostic, respectively. Test hashes stayed
fixed across the baseline/replay pairs. No source correction, fake historical
RED or manual addition to the mutation numerator is claimed.

The complete
[91-entry review registry](https://github.com/componenta/queue/blob/3a1bbec2d8860d7d7372b4fc5e39c2d84f4f1f67/docs/evidence/redis-integration-mutations.json)
records every original UNTESTED ID once, with its path, operator, classification,
reason and execution status. Only the two useful scenarios were replayed in
this follow-up. The other classifications are source/specification review.

| Category in preceding revision `6e4f316` | Entries | Remaining evidence boundary |
| --- | ---: | --- |
| Public tests strengthened | 2 | Focused exact mutants produce intended failures |
| Public contract or reachable-state invariant | 58 | Explanation is scoped to the supported API, not arbitrary internal state |
| Opaque identity/key parameters | 8 | Byte counts/prefixes are not promised; changed entropy is not mathematical equivalence |
| Timing proof open | 13 | Native monotonic time and sleep are not controlled at the approved executor seam |
| Finite arithmetic oracle only | 4 | Existing independent 4,870-scenario evidence does not prove the entire numeric domain |
| Resource proof open | 3 | Final input rejection does not prove the earlier allocation bound |
| Allocation-only difference | 2 | Public values are preserved while allocation behavior changes |
| Complexity-only difference | 1 | Pagination output is unchanged but the remaining store is scanned |
| **Total** | **91** | No exclusion or denominator adjustment |

Current guards and pagination behavior remain intact. Timing changes are not
all equivalent: some mutants add waiting after the budget is spent, change
zero default wait or remove pacing. No private function replacement, flaky
wall-clock assertion, resource-exhaustion payload or artificial identity
promise was added to force a detection. The earlier codec allocation saving
is retained; these new tests do not establish another performance gain.

Complete local Queue acceptance passed 465 tests / 5,012 assertions, no skips,
PHPStan MAX, style, platform requirements and the basic example. The exact
published revision's complete
[CI run 48994644011](https://github.com/componenta/queue/actions/runs/48994644011)
passed all four jobs: Redis 6.2/7.4/8.4 plus the paired migration benchmark.
Every server job reported the same 465 tests / 5,012 assertions, 99.0% line
coverage and complete mutation result:

| Queue mutation result | Preceding `6e4f316` | Accepted `3a1bbec` |
| --- | ---: | ---: |
| Generated | 1,449 | 1,449 |
| Detected | 1,285 | **1,287** |
| Untested | 91 | 89 |
| Uncovered | 66 | 66 |
| Timeout, not counted as detected | 7 | 7 |
| Strict detected/generated | 88.68% | **88.82%** |
| Pest display, including timeout | 89.16% | 89.30% |

Comparing the complete survivor ID lists confirms that only the two targeted
IDs left UNTESTED; no new survivor appeared and the 66 uncovered IDs are
unchanged. This is the independent full-run confirmation of the focused
replays, without runner, threshold or source changes. The strict 90% target
remains open: 1,305 detections are required at this denominator, eighteen more
than observed. Classification does not remove any of the remaining entries.
Only unification branches are changed; no main merge or release has been
performed.

## Shared receiver timing and cross-transport rate limits — 2026-12-12

The shared Redis production source remains
`5b6419b56e24c0f20a1b9b9a358cb052ba431882`. The preceding central report revision
`d853f6ec7b4c937a6f1a0bb722c16798e4f6a075` passed
[all five CI jobs](https://github.com/componenta/redis/actions/runs/48995181318),
including 314 tests / 1,919 assertions, 95.2% PHP line coverage and 1,452/1,472
strict mutation detections (98.64%, with 20 uncovered entries). This follow-up
records consumer work; it does not change shared Redis source or consumer pins.

### Rate Limiter: Predis and Socket on the same quota

Revision
[`4c4d5057e8900f8a5e76f7ce6ba276622e432969`](https://github.com/componenta/rate-limiter-redis/commit/4c4d5057e8900f8a5e76f7ce6ba276622e432969)
adds explicit real-server integration profiles for the existing Predis and
Socket bindings. Independent connections share one random keyspace. Public
consume/inspect/reset scenarios verify both directions, including rejected
cost without debit and an atomic batch rejected without partial debit.
Buckets are registered before use; public cleanup attempts every reset and
connection close while preserving the original failure. Bounded TTLs and
disposable loopback servers limit residual test state.

The ordinary fixture debits two units from capacity five, observes three from
the other transport, rejects cost four without consuming those three, then
resets to five. The Redis 8.4 atomic fixture uses capacities `[5, 3]` and costs
`[2, 2]`: the first result is `[3, 1]`, a rejected repeat preserves both values,
and resetting the second bucket permits a final accepted result `[1, 1]`.
These independent numeric expectations observe public snapshots, not Lua records
or private state. Real Rate Limiter and Redis modules are not replaced.

Predis `^3.8` is added only as a development dependency. The two profiles live
outside the default test directory and are selected explicitly with nonempty
test discovery. Ordinary interoperability runs across PHP 8.4/8.5, Redis
7.0/7.4/8.4 and stable/unified Rate Limiter core: twelve combinations. Atomic
interoperability requires `REDIS_ATOMIC=1` and runs only in the four Redis 8.4
combinations. Existing version/topology skips in other profiles remain explicit.

| Accepted Rate Limiter scope | Result |
| --- | --- |
| [CI 49026956349](https://github.com/componenta/rate-limiter-redis/actions/runs/49026956349) | 20/20 jobs, all successful |
| New ordinary Predis/Socket profile | 2 cases / 18 assertions; both directions |
| New Redis 8.4 atomic profile | 2 cases / 26 assertions; both directions |
| Quality default suite | 406 passed / 37,903 assertions; 19 topology/version skips |
| Adapter PHP line coverage | 99.3%; excludes shared Redis/core dependencies and Lua |
| Complete PHP mutation profile | 725 detected / 725 generated, strict 100%; no timeout, untested or uncovered mutation |
| Mutation baseline suite | 412 passed / 37,966 assertions; 13 topology/version skips |

Two additional neutral-executor dataset cases verify that before-dispatch
`InvalidArgumentException` from consume and inspect becomes the existing
`UnsupportedPolicyException` with the original cause. The production mapping
already passes; neither this test-only change nor the interoperability profile
is represented as a production bug-fix RED/GREEN.

Local ordinary interoperability passed on PHP 8.5.13 / Redis 7.4.2 / Predis
3.8.0. The complete local default suite passed 374 tests / 28,461 assertions,
with 51 explicit topology/version skips. Atomic acceptance comes from the
Redis 8.4 CI jobs above. Maximum-level PHPStan, Composer strict validation and
source comparisons passed. All 20 shared Redis source files, 36 unified core
source files and both imported conformance fixtures matched their reviewed
pins; the unified core pin is `1b0b0d43d8ce6b425286fc86b0d0beac0da2505d`.
Independent review found no fixture, cleanup or contract blocker.

The native PhpRedis integer-EVAL profile is not used for Rate Limiter's array
replies. This interoperability evidence does not make the transports' deployment
and failure profiles identical: Predis remains conservative after server errors
and terminal after close; Socket retains its documented reserved-error,
NOSCRIPT/redirect and reconnect behavior. No general cluster/failover guarantee
is added to the Predis profile. Consumer production source, Lua and production
requirements are unchanged.

### Queue: shared monotonic receive budgets

Revision
[`60658b0e84f2af34e64aaaa84ee2c160094ec937`](https://github.com/componenta/queue/commit/60658b0e84f2af34e64aaaa84ee2c160094ec937)
composes the existing shared `MonotonicClockInterface`, `Deadline` and
`SleeperInterface` through optional parameters on `RedisQueue::receiver()`.
No-argument factory calls retain native defaults; `ReceiverInterface` and the
existing duration range remain unchanged. Every positive call creates a local
deadline before Redis I/O. Zero wait performs one bounded poll without time
access. An acquired delivery returns even when its I/O completes after the
budget, without subsequent timing access that could hide the delivery.

Local clock/sleep failures preserve the original Throwable and do not by
themselves invalidate an idle receiver or reclassify confirmed Redis maintenance.
Explicit zero-wait recovery remains available; Worker keeps its existing
close-before-propagating infrastructure errors. Redis still determines storage
eligibility, ownership and settlement time. Queue does not duplicate Clock's
contracts or import LockWaiter's stronger interval policy.

This changes a production dependency: Queue now requires `componenta/clock:^2.1`,
which introduces `ext-mbstring` for the whole installation. Local platform
acceptance used its installed Symfony polyfill; CI installs the native extension.
The reviewed development source is `3b99b84b23201e592960ef852da3a824b3e8703f`:
all 29 installed Clock PHP files match, and the ten monotonic/deadline/sleeper
dependency files are unchanged from the previously reviewed Clock pin
`728700c39c9524abb3e13b954aab1b21bdd35151`. Exact checkout and installed-source
checks cover both Queue CI profiles. Redis 1.0 and Clock 2.1 are still provisional
unpublished dependencies; compatible releases are required before a stable Queue
release. Production manifests contain no development path repositories.

Two sequential test-first slices observed the intended original-exception
identity failures, then passed unchanged assertions after connecting Clock and
Sleeper. Clock alone passed 1 case / 5 assertions; both timing failure cases
passed 2 / 10. Supplemental already-GREEN cases use real manual timing providers
to verify I/O exhausting the budget, a late acquired delivery and a subsequent
clock failure before new Redis I/O. The latter does not independently prove a
full second successful budget; fresh Deadline creation is confirmed by review.

Complete local acceptance passed 468 tests / 5,030 assertions with no skips,
including the delivery contract file's 85 / 357. PHPStan MAX, style, manifest,
platform and basic example passed. Independent production/API and test reviews
found no blocker. Full TDD sequence, exact source/test hashes and dependency
evidence are recorded in the Queue
[verification record](https://github.com/componenta/queue/blob/60658b0e84f2af34e64aaaa84ee2c160094ec937/docs/verification.md#shared-monotonic-waiting-for-redis-receivers--2026-12-12).

Published Queue [CI 49028004168](https://github.com/componenta/queue/actions/runs/49028004168)
passed all four jobs. Redis 6.2, 7.4 and 8.4 each passed 468 tests / 5,030
assertions with no skips, PHPStan MAX, style, the basic example and 99.0% PHP
line coverage. The paired Redis migration benchmark also passed; that single
CI run is functional acceptance, not evidence of a stable latency improvement.

| Complete Queue mutation scope | Preceding `3a1bbec` | Accepted `60658b0` |
| --- | ---: | ---: |
| Generated | 1,449 | 1,442 |
| Detected | 1,287 | 1,287 |
| Untested | 89 | 82 |
| Uncovered | 66 | 66 |
| Timeout, not counted as detected | 7 | 7 |
| Strict detected/generated | 88.82% | 89.25% |
| Pest display, including timeout | 89.30% | 89.74% |

The Queue source scope changed when native timing responsibilities moved to
Clock. Aggregate detected count is unchanged; the higher percentage at the
smaller denominator is not claimed as new detections on an unchanged program.
Shared Clock/Redis dependency code is outside Queue's coverage and mutation
scope. The strict 90% Queue target remains open: 1,298 detections are required
at this denominator, eleven more than observed. No exclusions, timeout credit
or runner/threshold changes have been applied. The earlier survivor registry
remains evidence for its own revision rather than a current-source equivalence
claim.

PHP Pro 1.1.3, Pest Testing 1.4.5, the verified bundled original TDD snapshot and
Design Software Interfaces 1.1.1 were applied. Independent ordinary reviews
covered the changed production/API contracts, test boundaries and reports.
This central change is documentation only; all consumer changes remain on their
unification branches. No main merge or release was performed.

### Queue follow-up: bounded positive pauses

Test-only revision
[`ff86deec8d762bd5b178a27f4d8061429f54351d`](https://github.com/componenta/queue/commit/ff86deec8d762bd5b178a27f4d8061429f54351d)
adds literal 499 ns and 1,000 ns remaining-budget cases through the public
Clock/Sleeper capabilities. The external recorder delegates to the real manual
providers. It bounds only requested positive pauses: at those boundaries any
positive integer-microsecond request must be 1 µs. Early return, absent sleep
and zero no-ops are permitted. A following ready delivery supports normal
settlement and cleanup without inspecting private state.

Independent review rejected a passing prototype that required exactly 2 µs at
1,001 ns and rejected zero no-ops. Those expectations would constrain a valid
shorter polling policy and the shared Sleeper contract. The accepted test keeps
the public budget bound without fixing a polling cadence. It does not claim to
prove every rounding choice or to detect all remaining timing mutations.

Two exact scratch faults from the preceding full CI produced intended assertion
failures with unchanged final test bytes: `a3cffd33b7ac6576` changes division to
multiplication (both rows detect 20,000 µs instead of 1), and
`b09c5278f37b782f` changes the divisor to 999 (the exact-microsecond row detects
2 µs instead of 1). Two allowed control variants stay GREEN: an additional zero
no-op and a shorter 1 µs pacing cap. Source was restored byte-for-byte after
every variant. No timeout or runner error was counted as a detection; these
focused results are not added manually to the full-run numerator.

After restoration, complete local acceptance passed 470 tests / 5,034
assertions with no skips, PHPStan MAX and coding style. The final contract file
passes 87 / 361. Production source, dependencies, thresholds and runners are
unchanged from `60658b0`. The
[Queue follow-up record](https://github.com/componenta/queue/blob/ff86deec8d762bd5b178a27f4d8061429f54351d/docs/verification.md#positive-receive-pause-bounds--2026-12-12)
preserves the reviewed test hash, rejected prototype rationale and exact
sensitivity/control outcomes. This is test-only characterization and mutation
sensitivity evidence, not a historical production RED/GREEN.

The exact published follow-up passed
[CI 49029932324](https://github.com/componenta/queue/actions/runs/49029932324):
all four jobs, including Redis 6.2/7.4/8.4 and the paired migration benchmark.
Each core job passed 470 tests / 5,034 assertions, no skips, and 99.0% PHP line
coverage. Production `src` tree is identical in parent and candidate
(`2c136044979e4067bf7411136ae171ff04d9a70b`).

| Complete Queue mutation scope | Parent `60658b0` | Accepted `ff86dee` |
| --- | ---: | ---: |
| Generated | 1,442 | 1,442 |
| Detected | 1,287 | **1,289** |
| Untested | 82 | 80 |
| Uncovered | 66 | 66 |
| Timeout, not counted as detected | 7 | 7 |
| Strict detected/generated | 89.25% | **89.39%** |
| Pest display, including timeout | 89.74% | 89.88% |

The complete UNTESTED ID comparison confirms that only the two targeted
scale-conversion mutations left the list, with no added survivor. This is the
independent full-run confirmation on unchanged production source; no manual
credit is used. The remaining strict 90% target requires nine further detections
at this denominator (1,298 required). The 80 untested, 66 uncovered and seven
timeout entries remain part of the full scope. Neither allowed-policy controls
nor source-level reasoning remove them from that denominator.

## Consumer contract follow-up — 2026-12-13

### Queue: immutable date snapshots

Revision
[`ebf632f9e38987617b632d82513f777d4ee36309`](https://github.com/componenta/queue/commit/ebf632f9e38987617b632d82513f777d4ee36309)
fixes one shared public-value defect in `DeliveryMetadata::receivedAt`,
`LeaseSnapshot::expiresAt` and `FailureSummary::failedAt`. The constructors
copied incoming dates, but reads returned their retained native date objects.
Reinitializing a returned `DateTimeImmutable` therefore changed an ostensibly
immutable timestamp, including the metadata retained by a Redis delivery.

The repaired values retain their constructor signatures, validation and typed
public field names. Get-only date properties now return native copies from
private readonly snapshots, retaining the instant, microseconds and timezone.
Other fields remain individually readonly; a shared internal write guard keeps
the values closed to additional writes. PHP property hooks require changing
these three class declarations from readonly classes to final classes with
readonly stored state. Native serialized layout changes, while same-version
value round trips and ordinary clone remain usable. There is no old native
payload compatibility or stable native persistence-format claim. Date reads
allocate a copy, so this is not presented as a speed optimization.

Three sequential TDD slices each observed the intended timestamp mismatch
(one failed assertion), then passed the same two assertions after the minimal
repair of that value class. The Redis case observes held metadata and a repeated
public delivery read, with acknowledgement and cleanup completed before its
assertions. Twelve supplemental cases were GREEN from their first execution:
clone/native round trips, public PHP and decoded JSON projections, valid-typed
forbidden writes, date unset and constructor-reentry state preservation. Reentry
allows either an Error or a no-op rather than freezing an unspecified exception
policy. These new regression and compatibility tests do not inspect private
state, require date identity, pin field order or compare native serialized bytes.

Final local acceptance passed **485 tests / 5,103 assertions**, no skips,
PHPStan MAX and coding style (zero changes in 108 files). A separate complete
PCOV run passed the same suite at **99.0% line coverage**; the three value
classes and shared guard each have 100% line coverage. Manifest validation,
installed platform checks and the basic example passed. All 104 source, test
and configuration hashes stayed unchanged during acceptance. Installed Redis
20/20 source files and Clock 29/29 source files match the existing CI pins
`5b6419b56e24c0f20a1b9b9a358cb052ba431882` and
`3b99b84b23201e592960ef852da3a824b3e8703f`.

The Queue
[verification record](https://github.com/componenta/queue/blob/ebf632f9e38987617b632d82513f777d4ee36309/docs/verification.md#immutable-date-snapshots--2026-12-13)
contains the exact RED/GREEN sequence, test hashes, final acceptance and
representation limits. PHP Pro 1.1.3, Pest Testing 1.4.5, Design Software
Interfaces 1.1.1 and the five verified original TDD files guided the work.
Independent ordinary production and test reviews found no blocker.

Shared Redis source, Redis/Clock dependency pins, message codec, stored Redis
wire formats and settlement authority are unchanged. No production or test
changes were made to Rate Limiter Redis or Lock Redis in this follow-up. All
consumer changes remain on their unification branches; no main merge or
release was performed.

Published Queue [CI 49100127929](https://github.com/componenta/queue/actions/runs/49100127929)
passed all four jobs. Redis 6.2, 7.4 and 8.4 each passed 485 tests / 5,103
assertions, no skips, PHPStan MAX, style, the basic example and 99.0% line
coverage. The paired Redis migration benchmark passed as well; this run is
not evidence of a stable latency improvement. Raw core logs are jobs
`151036098664`, `151036098731` and `151036098699`, respectively.

| Complete Queue mutation scope | Parent `ff86dee` | Accepted `ebf632f` |
| --- | ---: | ---: |
| Generated | 1,442 | 1,454 |
| Detected | 1,289 | 1,289 |
| Untested | 80 | 92 |
| Uncovered | 66 | 66 |
| Timeout, not counted as detected | 7 | 7 |
| Strict detected/generated | 89.39% | **88.65%** |
| Pest display, including timeout | 89.88% | 89.13% |

The complete UNTESTED ID comparison retains all 80 preceding entries and adds
exactly 12, all in the new write guard's error-message concatenation:
four each of `ConcatRemoveLeft`, `ConcatRemoveRight` and `ConcatSwitchSides`.
They change diagnostic text rather than the thrown Error type or snapshot
state. The tests verify rejection and preserved state without declaring exact
diagnostic prose to be a new public contract. These entries remain in the
denominator; they are not excluded or manually credited as detected. The
aggregate detected count did not increase, even though separate genuine
RED/GREEN regressions established the timestamp defect and its repair.

Strict 90% remains an open Queue gate. At the new denominator it requires
1,309 detections, twenty more than observed. The parent revision's nine-case
gap belongs to its older source scope. No timeout credit, survivor exclusion,
runner modification or score-threshold change was used.

### Queue: active delivery after a failed close

Test-only revision
[`0b0de047d07d1e3f545dd52065716d7923944d7b`](https://github.com/componenta/queue/commit/0b0de047d07d1e3f545dd52065716d7923944d7b)
adds two cases through the real RedisQueue, Receiver and Delivery lifecycle.
Only the external Redis executor is doubled. When the first receiver close
fails during consumer cleanup, its previously active delivery must already
reject acknowledgement, retry and failure, and the receiver must reject a new
receive. These checks occur before a repeated close. The observed request list
must stay unchanged during those rejected operations and the repeated close.

The two external outcomes preserve the expected public exception, operation
outcome and direct original cause: proven nonexecution remains NotApplied;
an uncertain cleanup remains Indeterminate. Production already satisfied the
contract. The tests passed from their first execution, so this is honest
characterization of an uncovered lifecycle combination, not a production
RED/GREEN repair.

An isolated source-copy control moved delivery revocation behind the fallible
cleanup while retaining the other close-state transitions. Four preceding
idle-failure and active-success cases still passed (24 assertions), while the
two new cases failed at their first acknowledgement assertion. The original
source passed both with the same test bytes (18 assertions). This establishes
the new oracle's sensitivity to that ordering fault. It does not separately
prove sensitivity of the later retry/fail assertions or count as a generated
Pest mutation. Tracked production source was not edited for the control.

Local acceptance passed **487 tests / 5,121 assertions**, no skips, PHPStan
MAX, coding style, strict Composer validation and the basic example. The exact
revision then passed all four jobs in
[CI 49103369121](https://github.com/componenta/queue/actions/runs/49103369121),
attempt 1. Redis 6.2.24, 7.4.12 and 8.4.10 each passed the same complete suite,
PHPStan MAX, style and **99.0% PHP line coverage** under PHP 8.5.13. The existing
paired migration benchmark passed; no new latency gain is inferred from it.

Production `src` tree remains
`1c97d8bf258ffcc7fda8b938f15b6107c3054396` in both parent and candidate. The
Redis and Clock pins are unchanged. The full mutation result also remains
**1,289 detected / 1,454 generated = 88.65% strict**, with 92 untested,
66 uncovered and seven timeouts. All 92 UNTESTED and 66 UNCOVERED IDs, shown
changes and contexts match the preceding revision in each of the three raw
core logs; none was added or removed. Pest displays 89.13% because it includes
timeouts. No manual detection credit is applied to the isolated control.
Strict 90% still requires twenty additional detections at this denominator.

The consumer
[verification record](https://github.com/componenta/queue/blob/0b0de047d07d1e3f545dd52065716d7923944d7b/docs/verification.md#active-delivery-cleanup-failures--2026-12-13)
records the public seam, source/test hashes and sensitivity limits. Independent
ordinary reviews covered the final test and the isolated fault. The five
bundled original TDD files were reverified against their locked snapshot.

### Rate Limiter Redis: bounded reuse of the packaged script

Revision
[`fec0a4e08394a239a1753eea01380e894902c0c0`](https://github.com/componenta/rate-limiter-redis/commit/fec0a4e08394a239a1753eea01380e894902c0c0)
removes repeated loading and allocation of the same packaged Lua script when
several backends are constructed within one PHP execution. Engine retains one
successfully loaded final readonly RedisScript, containing only a source string
and a boolean. Executors, keyspaces, options and mutable quota state remain
separate. Keyspace validation runs before cache access; the general source
loader stays uncached. Production changes are limited to the local static
declaration and cached assignment. Lua, public signatures, wire format, policy
semantics, Composer requirements and the shared Redis/core CI pins are unchanged.

The cache lives until the PHP userland state ends. Ordinary PHP requests do not
share it; long-lived workers must restart after a package update to load new
packaged bytes. Replacing the Lua file after a successful load no longer changes
the script used by later backend constructors in that same execution. This
lifecycle boundary is documented in the consumer README. A failed initial load
does not assign the static value; that retryability conclusion is source review,
not an additional runtime experiment against the packaged file.

The existing local gates were identical before and after the edit: 212 focused
unit/migration cases / 13,475 assertions; 369 default-suite passes / 28,396
assertions and the same 56 environment skips; two ordinary Predis interoperability
cases / 18 assertions. PHPStan MAX, strict Composer validation and installed
platform checks passed. Local Redis 7.4.2 does not cover the separate Redis 8.4
atomic, TLS or topology gates. Installed shared Redis matched all 20 source
files at `5b6419b56e24c0f20a1b9b9a358cb052ba431882`; the unified core matched
all 36 source files and both imported fixtures at
`1b0b0d43d8ce6b425286fc86b0d0beac0da2505d`. This is a GREEN baseline,
behavior-preserving refactor and GREEN verification, with no fabricated RED.

A portable paired benchmark runs complete old and new source trees using the
same dependency environment. Its final version rejects preloaded adapter
symbols and missing source-map entries. Independent controls reproduced the
first prototype's fallback when Engine.php was missing, then verified rejection
of that case. Both measured source trees were complete and differed only in
Engine; the harness is not a general validator of arbitrary PHP declarations.
The final published harness was then run once for nine alternating pairs of
5,000 constructions per batch.

| Repeated construction with public defaults | Parent median batch mean, ns | Candidate median batch mean, ns |
| --- | ---: | ---: |
| RedisBackend | 2941.9300 | 564.1454 |
| RedisAtomicBackend | 2988.8322 | 566.4110 |

Runtime is PHP 8.5.13 CLI with CLI OPcache, JIT and coverage disabled. Class
definitions load before timing; the loop includes replacing and releasing the
preceding object. These are medians of batch means, not individual latency
percentiles. First-construction medians were 113,940 and 117,686 ns, so initial
construction did not improve. OS file cache was not flushed. Eight separate
public inspect controls preserved source bytes, flags, request contexts and
literal quota snapshots without Redis I/O.

Including retained warmup allocations, 512 simultaneously held backends used
increments of 14,828,072 versus 136,208 bytes under memory_get_usage(false).
One live backend used 29,632 versus 30,040 bytes, so it has no memory saving in
this fixture. The cached script leaves about 29 KB of additional fixed retention
after backend objects are released. Prepared input contexts are outside these
increments; these values are PHP allocations rather than RSS. There is no
consume, Redis/network, FPM request, production throughput or leak-freedom claim.

The consumer
[verification record](https://github.com/componenta/rate-limiter-redis/blob/fec0a4e08394a239a1753eea01380e894902c0c0/docs/core-unification.md#reuse-of-the-packaged-script--2026-12-13)
contains the full before/after profile, source identities, all four timing
profiles, memory samples, reproduction command and limits. Independent ordinary
reviews checked immutable ownership, existing public behavior coverage, source
selection controls and final benchmark arithmetic. PHP Pro, Pest Testing, the
verified original TDD snapshot and Design Software Interfaces guided this work.

Published [CI 49104712462](https://github.com/componenta/rate-limiter-redis/actions/runs/49104712462)
passed **20/20 jobs**, attempt 1, on that exact revision. All twelve PHP
8.4/8.5, Redis 7.0/7.4/8.4 and stable/unified-core combinations passed. Ordinary
Predis interoperability passed two cases / 18 assertions in all twelve jobs;
atomic interoperability passed two cases / 26 assertions in all four Redis 8.4
jobs. The atomic steps are explicitly skipped on older Redis versions.
Real cluster/resharding, primary failover, replication, both AOF persistence
profiles, TLS and static analysis passed as well.

| Complete adapter PHP gate | Published result |
| --- | --- |
| Quality suite | 406 passed / 37,902 assertions; 19 environment skips |
| TLS coverage suite | 416 passed / 38,026 assertions; nine environment skips |
| PHP line coverage | 99.3% |
| Mutation baseline suite | 412 passed / 37,967 assertions; 13 environment skips |
| Strict PHP mutation | 726/726 detected, 100%; zero untested, uncovered or timeout entries |

The parent generated and detected 725 mutations; the changed source generates
and detects 726. This is a changed program scope, not a new-test detection on
identical source. Shared Redis/core dependencies and Lua are outside this PHP
mutation/line-coverage scope. The existing suite also contains direct internal
ScriptSource and CounterClockPhase checks, so the complete mutation result is
not presented as evidence exclusively through public interfaces. No exclusions,
timeout credit, weakened thresholds or runner changes were used.

The existing stress job completed 480,000 operations across eight workers and
30 rounds with its quota invariants passing. Its one-run throughput and
allocated-memory observations are not a production speed or leak guarantee.
The separate existing
[paired migration benchmark](https://github.com/componenta/rate-limiter-redis/actions/runs/49104712576)
also passed. That workflow compares its historical migration baseline, rather
than isolating this constructor edit, and is not new evidence of an operation
latency improvement from the script cache. No CI rerun was used for acceptance.

This central follow-up changes documentation only. Redis production source
still has tree `f73c35de7dea94c59f33ce41cb261e9bafa80f7c`, identical to the
consumer pin `5b6419b56e24c0f20a1b9b9a358cb052ba431882`. Its preceding exact
revision `ac7e55213165d2a1be83318c45cf7b831d3118aa` passed all five jobs in
[CI 49100866984](https://github.com/componenta/redis/actions/runs/49100866984):
314 cases / 1,919 assertions in the complete quality suite, 95.2% line coverage
and 1,452/1,472 detected mutations (98.64% strict), with 20 uncovered and zero
untested/timeouts. Lock Redis was not changed or newly retested in this slice.
Queue's strict 90% mutation target remains open as recorded above. Consumer
changes remain on their unification branches; no main merge or release occurred.

## Queue input ownership and live pagination — 2026-12-13

Queue revision
[`c7473c5bc059a83b6fedd09d2883d0b17ece3f9e`](https://github.com/componenta/queue/commit/c7473c5bc059a83b6fedd09d2883d0b17ece3f9e)
adds four characterization cases through existing public boundaries. Production
source stays at tree `1c97d8bf258ffcc7fda8b938f15b6107c3054396`; dependencies,
workflow, thresholds and persisted formats are unchanged.

Three dataset rows verify the input side of DeliveryMetadata::receivedAt,
LeaseSnapshot::expiresAt and FailureSummary::failedAt. The caller constructs
a real value, reinitializes the original native DateTimeImmutable to a different
date/timezone, and reads the retained public snapshot. The expected instant,
microseconds, offset and timezone are an independent literal. There is no
object-identity or private-state assertion. The previous subclass-property and
outgoing-date tests did not establish this input-alias boundary.

The fourth case exercises live Pending failure pages in InMemoryQueue. After
the first page returns A from failures A,B,C,D, the caller discards the returned
A and unreturned B, confirms their new statuses through find(), and continues
with the original opaque cursor. The result must be C,D in stable storage
order. Failure IDs come from public summaries and are passed unchanged; cursor
contents are not parsed. The final test does not require null immediately after
a full final page: independent review removed that draft assertion because
exact lookahead/exhaustion is not part of the specified live keyset guarantee.

This changes status/filter membership, not physical history retention.
RedisQueue has publisher/receiver capabilities and a failed stream but does
not expose FailedMessageStoreInterface. The new page case is therefore an
InMemory contract check, not a Redis or PostgreSQL failure-store runtime claim.

Both scenarios were GREEN on the existing implementation. Separate source-copy
controls established sensitivity with the final test bytes: retaining incoming
date objects let the 27 old value cases pass but failed all three new rows;
requiring the cursor anchor to retain its old filter status let two previous
pagination cases pass but failed the new C,D result. Actual production files
were never replaced for these controls. They are not historical production RED
or generated mutation detections.

| Final local evidence | Result |
| --- | --- |
| Date-value contract file | 30 passed / 121 assertions |
| InMemory integration file | 42 passed / 187 assertions |
| Complete composer check | 491 passed / 5,134 assertions; no skips |
| PHPStan MAX / coding style | No errors; zero changes in 108 files |

The 102 source/test/manifest/XML hashes stayed unchanged during acceptance on
PHP 8.5.13 and owned loopback Redis 7.4.2. The
[Queue verification record](https://github.com/componenta/queue/blob/c7473c5bc059a83b6fedd09d2883d0b17ece3f9e/docs/verification.md#input-dates-and-live-failure-page-continuation--2026-12-13)
contains baseline/draft/final counts, hashes, public oracles and control limits.

The new
[dated survivor inventory](https://github.com/componenta/queue/blob/c7473c5bc059a83b6fedd09d2883d0b17ece3f9e/docs/evidence/redis-integration-mutations-2026-12-13.json)
preserves all 92 UNTESTED records and exact shown patches from the preceding
`0b0de047` run. Read-only review found no further justified public test candidate
beyond the two selected scenarios. Seventeen entries remain open: ten timing,
three native date-reconstruction, two backoff numeric-cast and two early JSON
materialization variants. Fifty were not promoted after source/contract review,
24 retain previous dispositions without new execution, and one changes only
immutable-header allocation. These are review dispositions, not detection or
formal equivalence results. The historical 91-entry inventory is retained for
its own revision; no source is excluded and no timeout receives manual credit.

PHP Pro, Pest Testing, the five verified original TDD files and Design Software
Interfaces guided the work. Independent ordinary reviews accepted the final
date oracle, narrowed pagination oracle, control evidence and dated inventory.
The exact Queue revision passed all four jobs on its first attempt in
[CI 49108794010](https://github.com/componenta/queue/actions/runs/49108794010).
The PHP 8.5.13 jobs used Redis 6.2.24, 7.4.12 and 8.4.10. Each profile passed
the complete check, public example, coverage and mutation workflow steps:

| Complete Queue CI, each Redis profile | Result |
| --- | --- |
| Suite | 491 passed / 5,134 assertions; no failures, skips, risky cases or TODOs |
| Line coverage | 99.0% |
| PHPStan MAX / coding style | No errors; zero changes in 108 files |
| Generated / detected mutations | 1,454 / 1,289 |
| UNTESTED / UNCOVERED / timeouts | 92 / 66 / 7 |
| Strict detection, excluding timeouts | 88.6519945% |
| Pest displayed score, including timeouts | 89.13% |

The repeated suite stages overlap and are not added as unique tests. Compared
with the parent `0b0de047` run, all 92 UNTESTED and all 66 UNCOVERED records
match in every profile: IDs, paths, lines, operators and shown patch/context,
after removing timestamp/ANSI presentation and trailing display whitespace.
The previous raw logs were independently reparsed and matched their saved
registry before this comparison. There are no added, removed or changed
records. The new state cases therefore strengthen public regression coverage
without raising the generated mutation score. Reaching strict 90% still needs
20 additional detections at this denominator; controls and review dispositions
add no detection credit.

The existing paired migration benchmark job also passed. It does not isolate a
performance effect of these test additions. No rerun or extra local test gate
was used for this CI acceptance. Both consumer fixture pins were present in
all three core logs: Redis `5b6419b56e24c0f20a1b9b9a358cb052ba431882` and
Clock `3b99b84b23201e592960ef852da3a824b3e8703f`.

This central change is documentation only. Redis production source remains
at tree `f73c35de7dea94c59f33ce41cb261e9bafa80f7c`. Its preceding revision
`dcce85f29e893e4ec9ca7aca1aa3cbd9d044d1ea` passed all five jobs in
[CI 49105282475](https://github.com/componenta/redis/actions/runs/49105282475):
314 cases / 1,919 assertions, 95.2% line coverage and 1,452/1,472 detected
mutations, with 20 uncovered and zero untested/timeouts. Rate Limiter Redis
and Lock Redis were not changed or newly retested in this slice. All migrations
remain on their unification branches; no main merge or release occurred.

## Lock script reuse and Queue review follow-up — 2026-12-13

Lock Redis revision
[`a4e0f0ae9a97b430535d571086e003224bcc4485`](https://github.com/componenta/lock-redis/commit/a4e0f0ae9a97b430535d571086e003224bcc4485)
reuses one immutable RedisScript after the first successful load of its packaged
4,224-byte Lua source. The cache belongs to the consuming adapter, where the
package lifetime is known; the shared Redis API and generic script value are
unchanged. A private typed loader retains the existing source-read validation
and LockException. PHP-width, namespace and PID checks still precede cache
access. Executor, keyspace, PID and busy state remain per manager, and
reservesTransportErrors stays false.

The immutable script contains no transport resource, ownership capability or
tenant state. Lua bytes, stored keys, public signatures, lease transitions,
dependencies, tests and workflow thresholds are unchanged. Cache lifetime is
one PHP execution, including the period after managers have been released;
ordinary request state is not a shared cross-request cache. Long-running
workers must restart when the package is updated. The consumer's English and
Russian usage guides now explain that creating another manager does not reload
the Lua file after a successful initial load. Retry after an initial load
failure is preserved by the lazy assignment; this is a source-review finding,
not a newly executed missing-file diagnostic.

The existing baseline and final candidate each passed 26 Pest tests / 199
assertions, 16 portable cases, six fork groups, PHPStan MAX and strict Composer
validation. Portable cases overlap Pest and are not added as unique tests.
All 31 selected source/test/resource/manifest/workflow hashes were stable
during the final gate. The precise accepted manager SHA256 is
`7781980a6e65a7711b0aa2bf46a683b69b919270872137a4068674a3d3cd49d2`.
The local environment was restored from existing tooling with exact Lock,
Clock and Redis CI fixtures, without Composer install/update or version changes.
Its PHP lacks ext-redis, so the mixed Predis/native profile was not counted
locally and remains part of the exact candidate CI acceptance below.

The initial cache prototype exposed a PHPStan mixed-to-RedisScript assignment
finding after its behavior suites passed. The private typed loader and lazy
null-coalescing assignment resolve that finding. The final source was then
remeasured and the same existing gates repeated. A separate first benchmark
attempt had stopped before construction because the dependency bootstrap
overwrote the source selector's local prefix; an isolated require scope fixed
that harness defect. Both intermediate failures are recorded without a
production behavior RED or accepted performance sample being invented.

The constructor comparison uses nine alternating pairs, 5,000 measured
constructions per profile per revision, separate PHP processes, real owned
objects and an external executor that rejects any attempted operation. PHP
8.5.13 CLI is 64-bit, with OPcache CLI, JIT and coverage disabled. The default
profile omits namespace; the prepared profile cycles sixteen prebuilt strings.
The final source, Lua and benchmark identities remained stable.

| Repeated construction, median of batch means | Baseline | Final candidate |
| --- | --- | --- |
| Default namespace | 2,188.361 ns | 278.8722 ns |
| Prepared namespaces | 2,233.6566 ns | 299.8032 ns |

The measured batches include assignment/destruction of the preceding manager.
First-manager observations are recorded separately after definitions/inputs
are loaded; the operating-system file cache was not flushed. No cold-start,
lease-operation, EVAL or network performance improvement is claimed. Existing
callers commonly reuse one manager and may see no practical benefit.

For 512 retained managers, PHP allocation deltas including warmup and the
retaining array fell from 4,444,712 to 218,128 bytes in the default profile and
from 4,452,904 to 226,320 bytes in the prepared profile. These deltas start
after definitions, inputs and provenance metadata: the single-manager delta
increases by 408 bytes, while the initial default-profile allocation differs
by another 1,760 bytes outside that delta. This is not the complete process or
package overhead. After releasing managers the measured residual difference
is 8,680 bytes; a common 8,192-byte residual at 512 managers was not
isolated. No RSS or leak-freedom conclusion follows from these readings.

The consumer publishes the
[benchmark and method](https://github.com/componenta/lock-redis/blob/a4e0f0ae9a97b430535d571086e003224bcc4485/benchmarks/README.md),
[all timing and memory results](https://github.com/componenta/lock-redis/blob/a4e0f0ae9a97b430535d571086e003224bcc4485/docs/evidence/constructor-comparison-2026-12-13.json)
and [contract acceptance](https://github.com/componenta/lock-redis/blob/a4e0f0ae9a97b430535d571086e003224bcc4485/docs/verification.md#shared-lease-script-construction--2026-12-13).
The full process-report SHA256 is
`5e91d0e5017353a7f2a48153bb82122f9866f8d6c7965419b8a4431716088f9d`.
Ordinary independent reviews checked ownership, lifetime, measurement scope,
all 52 process results and final acceptance evidence. The work uses PHP Pro,
Pest Testing, the verified original TDD snapshot and Design Software Interfaces;
it is a behavior-preserving optimization with GREEN baseline evidence.

The exact Lock revision passed all eleven jobs across its four normal push
workflows on attempt one:
[PHP/server verification](https://github.com/componenta/lock-redis/actions/runs/49113124149),
[phpredis compatibility](https://github.com/componenta/lock-redis/actions/runs/49113124184),
[mutation diagnostics](https://github.com/componenta/lock-redis/actions/runs/49113124117)
and [load diagnostics](https://github.com/componenta/lock-redis/actions/runs/49113124125).
No manual dispatch or rerun was used. All six PHP 8.4/8.5 and Redis 7.0/7.4/8.4
jobs passed the existing 26-case / 199-assertion Pest suite and the real mixed
Predis/native profile with ten cases / 64 assertions. The native driver matrix
also passed for phpredis 6.1.0, 6.2.0 and 6.3.0. This supplies the real-driver
and server evidence that was unavailable in the local PHP runtime.

| Exact Lock candidate CI result | Observed value |
| --- | --- |
| Adapter executable PHP lines | 107/113 = 94.69%, from 20 process reports |
| Strict PHP mutation | 117 detected / 123 generated = 95.1219512% |
| Surviving PHP mutations | Six, all retained in the denominator |
| Named Lua faults | 20 detected / 20 |
| Load correctness | 16 clients, 6,400 critical sections, 1,600 writes and 4,800 reads; no incompatible overlap or lost updates |

The preceding source had 105/111 executable lines and 117/122 PHP detections.
The new mutation is an AssignCoalesce change at RedisLeaseManager line 51:
it replaces lazy reuse with unconditional loadScript() assignment on every
construction. Its exact patch is printed in the raw mutation log; that log
does not supply a mutant ID. It remains a survivor, with no exclusion, invented
identifier, equivalence certification or manual detection credit. The other
five survivor changes still match the preceding records despite moved line
offsets and surrounding context. No errors or timeouts are credited as kills.
The named Lua set is not exhaustive Lua mutation coverage; the PHP metrics
cover the adapter rather than the shared Redis transport. The normal load
workflow is separate from the constructor comparison and does not establish
an operation-latency improvement from this cache.

Queue's separate documentation-only revision
[`c363bf32070e6eb1369b4964cd8dd036e7aaf772`](https://github.com/componenta/queue/commit/c363bf32070e6eb1369b4964cd8dd036e7aaf772)
records source-level analysis of two backoff numeric-cast variants. On the
reviewed reachable path and official PHP 8.5.13 Zend implementation, removing
the initial float cast moves the same conversion to the first mandatory
float multiplication; removing the integer-bound cast moves the same conversion
to the mixed float/integer comparison. The production casts remain unchanged.
The analysis is limited to the reviewed 64-bit binary64 model, without a new
runtime/JIT/floating-point-environment matrix or a formal all-runtime proof.

The [dated Queue inventory](https://github.com/componenta/queue/blob/c363bf32070e6eb1369b4964cd8dd036e7aaf772/docs/evidence/redis-integration-mutations-2026-12-13.json)
preserves every original entry, patch/context and raw-log provenance, plus the
prior review counts and inventory hash. Current dispositions are 52 not
promoted after source review, 15 open, 24 prior without new execution and one
allocation-only difference. The fifteen open entries comprise ten timing,
three native date-reconstruction and two early JSON materialization variants.
These are review counts: official UNTESTED remains 92 and no detection credit
or exclusion is introduced.

Exact Queue [CI 49111967159](https://github.com/componenta/queue/actions/runs/49111967159)
passed all four jobs on attempt one. Each Redis 6.2/7.4/8.4 profile reported
491 tests / 5,134 assertions, no skips, 99.0% line coverage, PHPStan without
errors and zero style changes in 108 files. Official mutation counts remain
1,289 detected / 1,454 generated, with 92 UNTESTED, 66 UNCOVERED and seven
timeouts: 88.6519945% strict, twenty further detections needed for 90%. The
normal migration benchmark also passed; no new performance effect follows
from the documentation update. Source, tests, dependencies and workflows
remain identical to the preceding Queue revision.

This central follow-up changes documentation only. Redis source remains at
tree `f73c35de7dea94c59f33ce41cb261e9bafa80f7c`, identical to the consumer pin.
The preceding exact central revision `67314643f807da2418092b990fd4d7447686ee74`
passed all five jobs in
[CI 49109408314](https://github.com/componenta/redis/actions/runs/49109408314):
314 cases / 1,919 assertions, 95.2% line coverage, and 1,452/1,472 detected
mutations with 20 uncovered and zero untested/timeouts. Rate Limiter Redis was
not changed or newly retested in this slice. All migrations remain on their
unification branches; no main merge or release occurred.

## Queue native time boundaries and plain-member decoding — 2026-12-13

Queue revision
[`8d3e47107d9eb47199419914ed79d1c7cf51edc8`](https://github.com/componenta/queue/commit/8d3e47107d9eb47199419914ed79d1c7cf51edc8)
adds eight public-contract cases: two Redis receiver clock-failure cases and
six native-date cases with sentinel and ordinary epoch controls. Production
source, dependency pins, workflows and thresholds were unchanged in that
revision. The suite grew from 491 cases / 5,134 assertions to 499 / 5,203.

The Redis cases cover a clock failure after completed idle polling and after
a successful positive sleep. If the receiver reads the failed clock, the
original error must reach its caller; an allowed early idle return is also
accepted. The same receiver must subsequently deliver and acknowledge a real
message and honor its closed state. The fixtures keep the first receive idle
and do not prescribe polling counts, precise sleep durations or Queue object identity.
Clock and executor doubles remain external boundaries; the receiver, codec,
delivery, manual clock and manual sleeper are real owned implementations.

The native date cases use genuine DateTimeImmutable inputs on 64-bit PHP.
PHP 8.5.13 timelib's internal unset-year sentinel also denotes a reachable
calendar year. Reconstructing its timestamp through the existing U.u parser
can therefore change the seconds while retaining microseconds. The current
Queue guard already rejects that loss; this work adds regression evidence,
not a historical production RED or a newly fixed parser defect. Publication,
retry and renewal must either retain the exact requested instant or reject
atomically, preserving identifier availability, delivery authority and the old
lease respectively. Every successful path checks the public boundary before
and at eligibility/expiry, plus real payload and delivery behavior. Ordinary
epoch controls must succeed, so rejecting every tested duration cannot satisfy
the suite. A future exact implementation remains permitted. The native fixture
is conditional on 64-bit PHP; the accepted local and CI runs had no skipped cases.

Exact test-only [CI 49118166165](https://github.com/componenta/queue/actions/runs/49118166165)
passed all four jobs on attempt one. Each Redis 6.2.24, 7.4.12 and 8.4.10
profile reported 499 / 5,203, 99.1% line coverage, PHPStan MAX without errors
and zero style changes in 109 files. Mutation detection rose from 1,289 to
1,291 of the same 1,454 generated mutations: 88.7895461% strict, with 90
UNTESTED, 66 UNCOVERED and seven timeouts. No timeout or review disposition
adds manual detection credit.

Exactly the two timestamp-loss variants a432e8df49377ba4 and 548775c3ea9f8ce5
left the complete UNTESTED sets in all three profiles, with the UNCOVERED sets
and generated source unchanged. The stock compact formatter prints no
individual TESTED or TIMEOUT IDs. Their inferred detection is therefore
qualified by the reconciled counts, unchanged-source comparison, slowest-profile
and reporter/timeout source evidence under ordinary nondecreasing wall-clock
progression; it is not a directly printed per-ID TESTED result or an
assertion-level failure trace. The native false-result
variant 0c3b8609ff1f8850 remains explicitly UNTESTED. The historical inventory
retains all 92 original records and raw patches. Its follow-up review has
13 open entries: ten timing, one native false-result and two early JSON
materialization variants. These dispositions are not the official UNTESTED
total and do not claim formal equivalence for the other records.

The separate optimization
[`b9fcc767839ca35075a28cace9126d86871d1eaa`](https://github.com/componenta/queue/commit/b9fcc767839ca35075a28cace9126d86871d1eaa)
changes only the private JsonMessageCodec member-name scan in production.
After whole-document JSON validation, an unescaped name is copied directly;
a name containing an escape still uses the native JSON decoder. Escape state
is reset for every scanned string. Root/header duplicate detection, decoded
header budgets, object/array validation and deferred payload materialization
retain their existing paths. Public contracts, Redis transport behavior,
encoding, dependencies and workflow gates are unchanged.

A read-only integration review also compared Queue b9fcc767, Lock Redis
a4e0f0ae and Rate Limiter Redis fec0a4e0. All three require componenta/redis
^1.0 and declare only their own Composer namespaces. None duplicates a
production FQCN owned by the shared Redis component. All fifteen Redis
checkout pins across their workflows remain at 5b6419b56e24c0f20a1b9b9a358cb052ba431882,
whose production source tree equals the current central Redis source tree.
The Queue commit changes no adapter source, Redis resource, dependency
manifest or workflow; this is static integration evidence, not a new execution
of the unchanged Lock or Rate Limiter suites.

The existing codec suite passed 86 cases / 849 assertions both before and
after the candidate. Final local acceptance passed 499 / 5,203 against owned
loopback Redis 7.4.2, PHPStan MAX and coding style in all 110 files. No new
codec test fixes private implementation choices or promises an allocation
count. The two preallocation review entries remain open.

The [benchmark method and executable harness](https://github.com/componenta/queue/blob/b9fcc767839ca35075a28cace9126d86871d1eaa/benchmarks/codec-member-decode.md)
and [both complete timing projections](https://github.com/componenta/queue/blob/b9fcc767839ca35075a28cace9126d86871d1eaa/docs/evidence/codec-member-decode-comparison-2026-12-13.json)
are published with the candidate. Each series has nine alternating pairs per
profile, 72 fresh PHP processes and 216 measured batches. The second series
uses the final publishable harness after a required closure-use formatting
correction; the first series is retained. The change did not alter fixtures,
protocol, source-loading mechanism, public-value oracles or codec source bytes.
The final series selected the published production path instead of the scratch
candidate path, with the same verified codec content.
Independent review recomputed every pair and batch from both series.

| Warm decode profile | Final median paired candidate/baseline | Faster candidate pairs |
| --- | --- | --- |
| 256-byte body, three plain headers | 0.929820 | 6/9 |
| 256-byte body, escaped root/header member names, three headers | 0.987924 | 6/9 |
| 256-byte body, 32 plain headers | 0.884683 | 9/9 |
| 65,536-byte body, three plain headers | 0.969011 | 5/9 |

The strongest consistent local result is the 32-header plain profile: all
nine pairs were faster in both series. The small three-header plain profile
has a favorable median with contrary individual pairs. The escaped and large
profiles do not establish a stable improvement. The final large-profile
paired range is 0.737438–1.204370, and its separate process medians have a
ratio of 1.024658; that different statistic is not substituted for the paired
median. These are PHP 8.5.13 CLI warm-decode observations with OPcache CLI,
JIT and coverage disabled. They do not measure memory, cold startup, Redis
operation latency or network effects, and are not confidence intervals or a
general proof of JSON parser equivalence. There was no speed acceptance threshold.

PHP Pro, Pest Testing, the five verified original TDD files and Design Software
Interfaces guided the changes. Existing-correct behavior and optimization use
honest GREEN baselines; no historical RED, unavailable external review
certification, mutation replay, workflow rerun or weakened gate is claimed.

Exact optimization [CI 49119993153](https://github.com/componenta/queue/actions/runs/49119993153)
passed all four jobs on attempt one at b9fcc767. Each Redis 6.2.24, 7.4.12
and 8.4.10 profile on PHP 8.5.13 passed 499 cases / 5,203 assertions with
no failures, skips, risky cases or TODOs, 99.1% line coverage, PHPStan MAX
without errors and zero style changes in 110 files. The unchanged normal
migration benchmark job also passed; it is separate from the decode comparison.

| Exact optimization CI, each Redis profile | Result |
| --- | --- |
| Generated / detected mutations | 1,465 / 1,301 |
| UNTESTED / UNCOVERED / timeouts | 91 / 66 / 7 |
| Strict detection, excluding timeouts | 88.8054608% |
| Pest displayed score, including timeouts | 89.28% |
| Further detections needed for strict 90% at this denominator | 18 |

Relative to the test-only parent, the changed source generates eleven further
mutations: the aggregate detected count increases by ten and UNTESTED by one.
The newly printed FalseToTrue variant 7a93df0d03e6dc11 at codec line 237
initializes hasEscapes to true and therefore keeps every member name on the
native JSON-decoder path. It remains UNTESTED in all three profiles, in the
full denominator, without an identity/call-count test, exclusion or manual
credit. The correctness suite does not promise use of the faster private path.

Pest IDs include the modified source file, so codec IDs change even where a
mutated behavior predates this optimization. Disappearing old codec IDs are
not treated as newly detected mutations. Exact matches use unique changed-line
signatures. The three previous native-decoder associative/depth variants now
occur inside a ternary and have separately qualified source correspondences.
The exact candidate's official counts above stand independently of the
historical 92-record review inventory. No mutation replay or rerun was used.

The [exact CI and mutation-ID checkpoint](evidence/queue-codec-ci-2026-12-13.json)
preserves the current run/source identities, per-profile results, changed-ID
correspondences, the new explicit survivor and the two still-open preallocation
records. The retained original review inventory is not silently rewritten to
substitute this changed source or its denominator.

This central follow-up changes documentation only. Redis production source
remains at tree f73c35de7dea94c59f33ce41cb261e9bafa80f7c. Its preceding exact
revision 692fe17c0d59f6a687bd6ceba2ec18c966967f70 passed all five jobs in
[CI 49113906906](https://github.com/componenta/redis/actions/runs/49113906906):
314 cases / 1,919 assertions, 95.2% line coverage and 1,452/1,472 detected
mutations, with 20 uncovered and zero untested/timeouts. Lock Redis and Rate
Limiter Redis were not changed or newly retested in this slice. All migrations
remain on their unification branches; no main merge or release occurred.

## Retry recovery and validated batch reuse — 2026-12-13

Queue revision
[`4123cb989e02c46c9c0b76af87b7f085d301c334`](https://github.com/componenta/queue/commit/4123cb989e02c46c9c0b76af87b7f085d301c334)
adds two real-Redis recovery cases without changing production source. When
Redis accepts retry(0) but its response is lost at the external executor
boundary, the caller receives Indeterminate, the original receiver is closed,
and a new receiver can obtain and acknowledge the successor. This is a
controlled response-loss fixture after a real completed command, not a physical
network-failure reproduction or a global exactly-once guarantee.

When a wrong-type delayed destination refuses ZADD, the outcome is NotApplied.
Removing that fixture obstruction lets the same original delivery retry
successfully. Both cases check the original raw body and headers, retryCount=1,
deliveryCount=2, successor acknowledgement and a following idle poll. They
exercise public recovery behavior without a private call sequence, diagnostic
wording or object-identity requirement. Both were GREEN against the existing
implementation; no historical RED or production fix is claimed.

Local acceptance passed 501 cases / 5,226 assertions, PHPStan MAX, strict
Composer validation and zero style changes in 110 files. Exact
[CI 49129384212](https://github.com/componenta/queue/actions/runs/49129384212)
passed all four jobs on attempt one at 4123cb989. Each Redis 6.2.24, 7.4.12
and 8.4.10 profile on PHP 8.5.13 passed 501 / 5,226 with no skipped cases,
99.1% line coverage, PHPStan MAX without errors and zero style changes in
110 files. The unchanged migration benchmark job also passed.

Mutation counts remain 1,301 detected / 1,465 generated, with 91 UNTESTED,
66 UNCOVERED and seven timeouts: 88.8054608% strict, eighteen further
detections needed for strict 90% at this denominator. All 157 explicit
UNTESTED/UNCOVERED records match the parent in each profile, including IDs,
operators, source locations and patches; only their log positions differ.
The new recovery evidence therefore earns no new mutation-detection credit.
Queue source remains at tree fd316a894bd64759fa3aea33f9257d96dd9aaa3d.

Read-only review of the 66 UNCOVERED entries found declarations: constants,
flags, property defaults and interface argument defaults. This inventory does
not establish 66 missing executable behavior branches. All variants remain in
the official denominator. The ten open timing entries
still have no justified public oracle for a minimum wait, fixed cadence or
clock-provider call count. The historical review retains thirteen open entries:
ten timing, one native false-result and two early JSON materialization records.
No formal equivalence, exclusion, timeout or manual detection credit is added.

Rate Limiter Redis revision
[`bf79d1d88b6b575f17738d1fa2004fefa1e0c7d1`](https://github.com/componenta/rate-limiter-redis/commit/bf79d1d88b6b575f17738d1fa2004fefa1e0c7d1)
removes the repeated array_unique traversal inside Engine::run. Scalar public
operations supply one charge; the only public multi-input method accepts a
final readonly RateLimitBatch, which already rejects repeated canonical bucket
digests. Its native restoration validates inputs through the same constructor.
Charge and bucket key values are also final readonly with validated restoration,
and the immutable RedisKeyspace adds one fixed prefix to every digest.

The reviewed RateLimitBatch, RateLimitCharge, BucketKey and atomic backend
interface are byte-identical in the core's stable v1.0.0 Git object
29ba06fe1f2d8d50e9bb3113306c61e691f5c4df, CI pin
1b0b0d43d8ce6b425286fc86b0d0beac0da2505d and installed runtime. The invariant
therefore holds at the existing ^1.0 dependency floor. Internal raw-array engine
methods are not the supported consumer API. Other input/reply validation,
public signatures, Lua, persisted formats, dependencies and workflow gates are
unchanged. The new adapter source tree is
112dd9e19eb66c4f03d092b439f192eed72806dc.

Existing unit and real Predis/socket integration passed 196 cases / 13,447
assertions before and after the isolated candidate. Final local acceptance
passed 369 cases / 28,396 assertions, PHPStan and strict Composer validation;
the separate non-atomic Predis/socket profile passed two / eighteen. The 56
skipped default-suite case names match the preceding accepted environment:
33 Redis 8.4, ten TLS, five cluster/failover, four administrative opt-ins,
two replication/admin, one two-phase AOF restart and one unavailable POSIX
signal capability. These are not counted as passes. Tracked inputs stayed
stable during verification. The optimization has a GREEN baseline, not a
fabricated behavior regression.

The published [benchmark method and executable harness](https://github.com/componenta/rate-limiter-redis/blob/bf79d1d88b6b575f17738d1fa2004fefa1e0c7d1/benchmarks/consume-many.md)
and [complete timing projection](https://github.com/componenta/rate-limiter-redis/blob/bf79d1d88b6b575f17738d1fa2004fefa1e0c7d1/docs/evidence/consume-many-comparison-2026-12-13.json)
retain one fixed-protocol series: nine alternating pairs in each of three
profiles, 54 fresh PHP processes and 162 timed batches. The real public
consumeMany denial path uses prepared valid fixed-window batches; only the
external executor is a bounded response fixture. Independent request and public
result oracles run outside the timers. There is no Redis I/O in this benchmark.

| Distinct buckets | Median paired candidate/baseline | Full paired range | Candidate faster |
| --- | --- | --- | --- |
| 1 | 0.971031 | 0.796964–1.122248 | 5/9 |
| 16 | 0.972160 | 0.914451–1.227886 | 6/9 |
| 128 | 0.897595 | 0.760848–1.043773 | 7/9 |

The observed 128-bucket paired median is about 10.2% lower elapsed time, with
two contrary pairs. The small profiles do not establish a stable improvement.
For one bucket the separate process medians have the opposite ordering; those
medians are a different statistic and are not substituted for the paired ratio.
These are warm PHP 8.5.13 CLI observations with CLI OPcache, JIT and coverage
disabled. Scheduling, scaling and temperature were not controlled. No memory,
cold-start, Redis/network latency, production throughput or confidence-interval
claim follows. There was no speed threshold or rerun to improve the result.
Independent review recomputed all process/sample/pair values and verified the
published production/harness bytes against the measured files.

Exact Rate Limiter Redis [CI 49130663639](https://github.com/componenta/rate-limiter-redis/actions/runs/49130663639)
passed all twenty jobs on attempt one at bf79d1d88. The separate normal
[paired migration benchmark 49130663621](https://github.com/componenta/rate-limiter-redis/actions/runs/49130663621)
also passed on attempt one: twenty-one successful jobs across two workflows.
All twelve integration combinations of PHP 8.4/8.5, Redis 7.0/7.4/8.4 and
stable/unified core fixtures passed. Ordinary Predis interoperability ran in all
twelve; atomic Predis interoperability ran in the four Redis 8.4 combinations,
with the other eight steps skipped by their existing conditions. TLS, cluster,
cluster failover, replication and both AOF persistence profiles also passed.

| Exact Rate Limiter Redis CI | Observed result |
| --- | --- |
| Quality suite | 406 passed / 37,901 assertions; 19 environment skips |
| TLS suite | 416 passed / 38,034 assertions; nine environment skips |
| Line coverage in quality and TLS profiles | 99.6% |
| Generated / detected PHP mutations | 723 / 723 |
| PHP UNTESTED / UNCOVERED / timeouts | 0 / 0 / 0 |
| Strict PHP mutation score | 100% |

The preceding source generated and detected 726 mutations. Removing the
redundant guard reduces both counts by three; this is a changed mutation
population, not three new detections or an improved test score. Engine IDs
are source-dependent, so their disappearance is not credited as detection.
The Lua diagnostics and unchanged migration benchmark remain separate from
the PHP mutation score and the consumeMany timing comparison above. Suite
stages and integration profiles overlap; their totals are not added as unique
test cases. The new source is accepted by its own normal CI results.

PHP Pro, Pest Testing, the verified original TDD snapshot and Design Software
Interfaces guided the contract and test reviews. Ordinary independent reviews
do not imply certification by an unavailable external review skill. No local
mutation replay, workflow rerun, exclusion or weakened acceptance gate was used.

This central follow-up changes documentation only. Redis production source
remains at tree f73c35de7dea94c59f33ce41cb261e9bafa80f7c, identical to the
consumer pin. The preceding exact central revision 4f0c9395 passed all five
jobs in [CI 49121003008](https://github.com/componenta/redis/actions/runs/49121003008):
314 cases / 1,919 assertions, 95.2% line coverage and 1,452/1,472 detected
mutations, with 20 uncovered and zero untested/timeouts. Lock Redis was not
changed or newly retested in this slice. Work remains on the existing
unification branches; no main merge or release occurred.
