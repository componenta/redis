# Redis infrastructure contract — development baseline

Status: development contract; RedisHashSlot, RedisKeyspace and the neutral execution/script bridge contracts are implemented and verified through public seams. The PhpRedis integer-script and Predis synchronous RESP2 transports are implemented and verified on the documented matrix; the native socket transport and consumer migrations remain proposed. No stable release. PHP 8.4+ (64-bit), PSR-4 namespace Componenta\\Redis. Standalone library; no dependency on Queue, Lock, Rate Limiter, Config or DI. Optional client-specific dependencies must not enter the core runtime manifest.

## Evidence and scope

Existing consumers (inspect their actual revision again before migration):
- [Rate Limiter Redis](https://github.com/componenta/rate-limiter-redis/tree/refactor/unify-throttle-rate-limiter): script executor accepts a nonempty key list, string arguments and mutation flag; native socket transport owns RESP, TLS, redirects and slot routing.
- [Lock Redis](https://github.com/componenta/lock-redis/tree/refactor/unify-lock-contracts): script executor accepts a single key and mutation flag; PhpRedisExecutor validates ownership, connection mode, timeouts, disabled retries and complete integer replies.
- [CQRS Transport Redis](https://github.com/componenta/cqrs-transport-redis/tree/main): command interface and Predis raw-command adapter.
- [Queue Redis development](https://github.com/componenta/queue/tree/refactor/unify-redis-delivery): closure-based command boundary, Streams, delayed and failed records.

Unify the infrastructure, not queue delivery or distributed-lock semantics. Do not copy domain exceptions or persisted state formats into this package. No ORM, generic cache, new Redis server, business scripts, automatic reconnection/replay or unrelated storage abstractions.

## Intended API and ownership

- RedisExecutorInterface::execute(string $command, array $arguments, RedisOperationEffect $effect, array $keys = []): string|int|array|null. Synchronous execution of one trusted raw command. Arguments and routing keys are ordered binary-safe string lists (integer values must be encoded as exact decimal strings by the caller). Routing keys are explicit metadata, not extra wire arguments. Concrete transports validate input before dispatch and must reject unsupported commands, modes or routing contexts before dispatch where possible; never infer read-only safety from an arbitrary command name. ReadOnly is a caller guarantee of no mutation, including delivery ownership and metadata changes; use MayMutate when uncertain.
- RedisScriptExecutorInterface::executeScript(RedisScript $script, array $keys, array $arguments, RedisOperationEffect $effect): string|int|array|null. The implemented RedisScriptExecutor validates ordered string lists (including empty lists), then delegates exactly one EVAL request with source, decimal key count, KEYS and ARGV, retaining the supplied effect and keys. No implicit script replay, EVALSHA cache or fallback in this bridge. Any transport-level recovery must obey the non-execution and authority rules below. Raw reply validation specific to Lock or Rate Limiter remains in the domain adapter.
- RedisHashSlot: deterministic Redis Cluster slot calculation for arbitrary byte strings, 0..16383 inclusive. Use CRC16/XMODEM and Redis first opening brace/first subsequent closing brace rule, using the whole key when the first tag is empty or incomplete. No Unicode normalization or implicit key rewriting. common(string ...$keys): ?int returns the common slot, or null for zero keys or different slots. Compare actual slots rather than assuming different hash materials cannot collide.
- RedisKeyspace: shared explicit prefix/tag composition; preserve existing byte mappings when migrating consumers, keep domain-specific digest and storage formats in those consumers. No universal restrictions on raw Redis keys. The readonly RedisKeyspace(string $prefix, ?string $hashTag = null) retains both properties exactly. key(string $suffix): string appends a colon, an optional braced tag plus colon, and the exact suffix. With explicit tag, reject an empty tag, an opening brace in prefix, or a closing brace in tag, so the selected hash material is exactly that tag. With null tag, Redis may recognize braces in the prefix or suffix; nothing is rewritten. Empty strings, binary bytes, and trailing colons are otherwise preserved. Restored serialized state must have exactly the two typed configuration members and satisfy the constructor invariant.
- RedisScript: final readonly value carrying exact source bytes in the public source property. It does not validate Lua syntax, compile or execute Lua, or create a storage key. Script cache identity may be introduced when a transport actually needs it.
- Connection/factory and capabilities: introduce only when actual consumer lifecycle, feature checks or driver composition justify a public contract; do not make a connection interface merely alias the executor.

### Successful replies and failure classification

The common success shape is the RESP2 subset required by the existing consumers: string (simple or bulk string), int, null, or ordered lists recursively containing those successful values. No RESP3-specific types are promised. A driver's false sentinel is not a successful RESP2 reply. Nested errors are not successful replies; a transport unable to establish a complete supported reply must fail conservatively. Domain-level validation of an otherwise complete reply remains the consumer's responsibility.

Expected failures extend Componenta\Redis\Exception\RedisExecutionException. RedisNotExecutedException requires positive evidence that the operation did not execute; RedisReadFailedException represents an unconfirmed read-only operation; RedisIndeterminateException represents possible full or partial mutation. Invalid local arguments are InvalidArgumentException before dispatch, not infrastructure errors. All three execution failures preserve the previous cause and an optional serverErrorCode; transports may populate the code only from a reliable server reply. The code is not itself proof of non-execution. The EVAL bridge propagates transport failures unchanged without a second dispatch. Driver-specific failure mapping and complete-reply detection must be verified in the later transport slices.

### PhpRedis transport (implemented subset)

Componenta\Redis\Transport\PhpRedisExecutor implements RedisExecutorInterface with covariant int return type. It supports EVAL (ASCII case-insensitive name) for trusted scripts designed to return a canonical RESP2 integer. This deliberately preserves the existing Lock transport's verified framing guarantee rather than claiming support for arbitrary raw commands or replies. RedisScriptExecutor is the common EVAL construction bridge. Standalone authoritative-primary use only; no cluster routing, redirects, EVALSHA or automatic retry.

The raw argument list must contain source, canonical decimal key count, exactly the declared routing keys in order, and any string ARGV. Both lists must be contiguous and binary-safe. Unsupported names, non-string elements and mismatched routing metadata are local InvalidArgumentException before dispatch. The caller owns script semantics, including accurate ReadOnly/MayMutate classification; an unexpected reply is not necessarily proof of no mutation.

Use phpredis 6.1+ within 6.x, a compatible PHP runtime, a dedicated caller-configured nonpersistent connection, atomic mode, zero retries and finite connect/read timeouts within 0.001–2147482 seconds. Constructor and each dispatch validate connected state, mode, timeout bounds and retry configuration, checking disconnected state before timeout getters. Configuration/lifetime failures before dispatch yield RedisNotExecutedException. PID, reentrancy, poisoned-executor, clone and serialization guards retain the original native transport behavior. The caller must not share or reconfigure the borrowed client, including use from concurrent fibers or signals, and must close/discard it after failure; the library does not own it.

The raw command bypasses client key-prefix and serialization transformations. The consumed-byte delta must match the canonical integer frame size. A false sentinel, noninteger, incomplete reply or exception after dispatch invalidates the executor and yields RedisReadFailedException for ReadOnly or RedisIndeterminateException for MayMutate. This transport does not populate serverErrorCode because an error string alone does not establish reliable complete framing or non-execution. Preserve the previous cause. No replay or automatic recovery.

The new adapter is not yet a replacement dependency in Lock, Rate Limiter, or Queue; their state and code were not changed. The contract still requires concrete transports for other reply types. Compatibility outside the recorded phpredis/Redis/PHP matrix and performance/mutation coverage remain verification gaps.

### Predis transport (implemented subset)

Componenta\Redis\Transport\PredisExecutor owns a dedicated single-node Predis connection built from trusted named parameters. The optional dependency is Predis 3.8+ within 3.x; the verified release is 3.8.0. It uses Predis's composite RESP2 protocol processor and raw command serialization rather than high-level client command execution, reply transformation or retries. The internal connection requires complete CRLF-terminated response lines, canonical integer/length headers, positive progress during bulk reads and the exact bulk terminator. This complements Predis's protocol codec rather than implementing a second full RESP codec.

The constructor establishes the connection before application dispatch. Use finite connect/read-write timeouts (0.001–2147482 seconds, default 1.0), RESP2 and nonpersistent synchronous mode. Retry configuration is rejected. Accepted transport schemes are tcp, redis, unix, tls and rediss. The verified matrix is TCP only. TLS peer and certificate verification are forced on, with self-signed acceptance disabled; the separate native socket transport's certificate identity/routing policy is not implied. The endpoint and credentials are trusted deployment configuration. Unix sockets, TLS certificate cases, authentication variants and failover require additional integration verification before broad transport acceptance.

Commands use exact string argument and key lists; command names must be single ASCII tokens. Commands changing connection protocol, database, transaction, subscription or other connection state are outside this executor's contract and rejected before dispatch. EVAL, EVALSHA and read-only variants require canonical key count and routing metadata matching wire keys. Routing keys are validated metadata only; no cluster routing is performed. Callers must supply accurate effect classifications, particularly for Streams delivery/acknowledgement and scripts.

The result is a supported successful RESP2 value, including nested arrays. Predis status wrappers become exact strings; error wrappers at any depth are failures. A complete server error preserves an optional uppercase error-code token and the underlying ServerException, but is conservatively classified by the declared effect. Complete server error replies do not require disconnecting a synchronized dedicated connection; they never authorize automatic retry. Diagnostic previous causes may contain server-supplied information and must not be blindly exposed. I/O, framing and unsupported-reply failures after dispatch invalidate and disconnect the owned executor on a best-effort basis, yielding RedisReadFailedException or RedisIndeterminateException. Subsequent execution is rejected as not executed. Constructor and availability failures precede application dispatch and are not-executed outcomes. Local argument/configuration errors use InvalidArgumentException.

The executor is synchronous and not shareable between concurrent operations; inherited, busy, closed and failed instances are rejected. close() releases the owned connection and is idempotent after success. No clone, serialization, automatic reconnection or replay. No generalized RESP3, cluster, subscription, pipeline or transaction API is provided. Very large responses and unusually deep nesting require an explicit resource-budget policy; this slice does not establish a general bounded-memory or end-to-end deadline guarantee.

## Failure and lifetime guarantees

1. Invalid local arguments are rejected before dispatch. Invalid command construction is a programming error, not Redis unavailability.
2. A definite pre-dispatch failure is distinct from a possibly executed mutation. Never report a timeout, lost response, partial response or ambiguous driver result as definite non-execution.
3. Redis script/transaction errors can occur after earlier effects. A server error alone is not proof of rollback. Preserve original failures for diagnostics, without placing credentials or raw sensitive payloads in library-generated messages.
4. Never retry an ambiguous mutation. Explicit MOVED/ASK routing or script cache fallback may only occur with proven non-execution, a bounded budget, the correct authority and a verified endpoint; a Lock adapter may forbid redirects altogether.
5. Reject inherited, busy, invalidated or incompatible connection state where relevant. Do not share synchronous dedicated transports between concurrent fibers, pipelines or subscription sessions. Borrowed connections have an explicit lifetime; do not silently close or reconfigure a caller-owned connection unless its contract says so.
6. No weakening of existing finite timeout, TLS identity, endpoint allowlist, complete-reply or process/fiber isolation guarantees. Preserve authoritative-primary semantics. Domain code translates neutral transport outcomes into its own exceptions.
7. No hidden key prefixes, serializers, compression, float conversion, or automatic retries by client libraries. Transport capabilities are explicit; reject unsupported modes before dispatch when possible.

## Planned vertical slices and public verification boundaries

| Slice / public seam | Detects | Does not establish |
| --- | --- | --- |
| RedisHashSlot | Literal known slot vectors; empty/incomplete/multiple braces; binary keys; differential real CLUSTER KEYSLOT | Network routing or failover |
| RedisKeyspace | Exact bytes and co-location; original consumer key compatibility | Backend state schema |
| RedisExecutorInterface | Observable raw command result, failure classification, no ambiguous replay | Driver correctness on every RESP shape |
| RedisScriptExecutorInterface | Ordered script keys/arguments, raw result, failure classification | Domain script correctness |
| PhpRedisExecutor | Same public execution contract on a dedicated real client; truncated reply and retry configuration | Predis or native socket behavior |
| PredisExecutor | Same supported execution contract with real Predis; raw response and errors | Cluster failover unless separately demonstrated |
| RedisSocketExecutor | Existing native transport guarantees with real Redis and controlled transport failure cases | Consumer-level delivery/lease semantics |

The user approved implementing the previously proposed API; these are the named candidate acceptance boundaries. Confirm any additional or changed seam before new behavior tests. Test only public behavior; no private-method assertions or mocks of owned modules. Use independent literal or protocol oracles. A real controlled Redis instance is required for transport acceptance; fake replies do not replace integration evidence.

## Order and migration

1. Bootstrap actual Pest runner; verify reviewed bundled TDD dependency and observe intended RED before each minimal implementation. Start with RedisHashSlot, then keyspace.
2. Agree exact execution/reply/failure shapes from consumer code; implement neutral execution and scripting slices.
3. Move existing transport behavior without regression, beginning with one supported transport contract at a time; compare original contract suites, then real Redis 7.0/7.4/8.4 and supported PHP versions. Redis 6.2 Queue compatibility and 8.4-only limiter features are per-consumer requirements, not universal core floors.
4. Migrate Rate Limiter, Lock and Queue on dedicated branches; do not modify their active work or legacy keys/state without migration evidence. CQRS Transport removal follows the separate Queue replacement project. Delete superseded implementations after consumer verification, rather than preserve duplicate compatibility contracts.
5. Static analysis, coverage, mutation and real-server transport tests are separate evidence gates. Review and benchmark before release. No claim of release readiness from manifest validation or a fake backend.

## Historical bootstrap status

At bootstrap the target repository contained only an initial license commit. Local PHP 8.4.24 CLI is available, but Composer, Pest, Redis server and the PHP Redis extension are absent; network DNS to getcomposer.org failed. At bootstrap no intended RED/GREEN or transport integration test had been executed. Subsequent contract verification is recorded in [verification.md](verification.md). The initial bootstrap failed only because the tests directory was absent; the subsequent runner setup succeeded on both PHP versions.
