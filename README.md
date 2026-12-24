# Componenta Redis

Shared Redis infrastructure for Componenta libraries. PHP 8.4+ (64-bit), with no runtime Composer dependencies or Redis PHP extension required.

**Development package:** cluster slot and keyspace helpers, driver-neutral execution contracts and the EVAL bridge are available. The optional native PhpRedis transport supports integer-valued EVAL scripts. The optional Predis transport supports standalone synchronous RESP2 commands, including Redis Streams. The dependency-free native socket script transport is also available with the bounded reply contract used by Rate Limiter.

## Cluster slot calculation

`Componenta\Redis\RedisHashSlot::of(string $key): int` returns the slot (0–16383) for any binary Redis key. It uses Redis Cluster CRC16/XMODEM and the first brace-pair rule.

```php
use Componenta\Redis\RedisHashSlot;

RedisHashSlot::of('orders:{123456789}:stream'); // 12739
RedisHashSlot::of('orders:{123456789}:delayed'); // 12739
```

If the first pair is empty or incomplete, the whole key is hashed. Keys are not modified or normalized.

`RedisHashSlot::common(string ...$keys): ?int` returns the common slot, or null if no keys were supplied or their slots differ.

## Keyspace

```php
use Componenta\Redis\RedisKeyspace;

$keyspace = new RedisKeyspace('componenta:queue', 'emails');
$stream = $keyspace->key('v1:stream'); // componenta:queue:{emails}:v1:stream
$delayed = $keyspace->key('v1:delayed'); // componenta:queue:{emails}:v1:delayed
```

The readonly properties `prefix` and `hashTag` retain the exact constructor bytes. With no explicit tag (null), `key(string $suffix): string` returns prefix + ':' + suffix; otherwise it returns prefix + ':{' + tag + '}:' + suffix.

An explicit tag must be nonempty; an opening brace in the prefix or a closing brace in the tag would change the selected hash material and is rejected with InvalidArgumentException. No trimming, encoding, length policy or normalization is applied. An untagged prefix/suffix may contain braces and Redis may derive a tag from those bytes. The domain adapter remains responsible for its own namespace restrictions and persisted formats. Serialization preserves and revalidates the configuration; do not deserialize untrusted data.

## Command and script execution

Implement RedisExecutorInterface in a concrete synchronous Redis transport. It accepts a command name, an ordered list of exact string arguments, the explicit operation effect and optional ordered routing keys. RedisScriptExecutor adapts such a transport to RedisScriptExecutorInterface:

```php
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\RedisScriptExecutor;

// $transport implements RedisExecutorInterface.
$scripts = new RedisScriptExecutor($transport);
$result = $scripts->executeScript(
    new RedisScript('return redis.call("GET", KEYS[1])'),
    ['orders:{42}:state'],
    [],
    RedisOperationEffect::ReadOnly,
);
```

The bridge sends EVAL once and preserves the exact KEYS, ARGV, routing keys and operation effect. Invalid lists are rejected before dispatch. RedisScript retains its source bytes and an optional explicit reserved-error contract; the bridge does not cache or replay scripts.

Successful RESP2 replies are strings, integers, null or ordered nested lists of successful replies. The transport must not convert a missing value to false, an integer to a string, or a driver failure to a success. A declared read-only operation must have no mutation effect, including delivery ownership or metadata changes. Use MayMutate when uncertain.

Expected execution failures extend Exception\RedisExecutionException:

- RedisNotExecutedException: positive evidence the operation did not execute.
- RedisReadFailedException: no confirmed successful reply to a read-only operation.
- RedisIndeterminateException: a mutation may have applied fully or partially; do not automatically replay.

The exception retains its previous cause and an optional serverErrorCode. Predis and the native socket transport expose the first space-delimited token of a complete error only when it matches `[A-Z][A-Z0-9_]{0,31}`. Otherwise the code is `null`. A server error code alone does not establish that a mutation did not execute.

## PhpRedis transport

For trusted scripts whose successful reply is an integer, use Componenta\Redis\Transport\PhpRedisExecutor with phpredis 6.1+ within 6.x. The native extension is optional; the core does not require it.

```php
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\RedisScriptExecutor;
use Componenta\Redis\Transport\PhpRedisExecutor;

$client = new Redis();
if (!$client->connect('127.0.0.1', 6379, 1.0, null, 0, 1.0)
    || !$client->setOption(Redis::OPT_MAX_RETRIES, 0)) {
    throw new RuntimeException('Cannot configure Redis.');
}

try {
    $scripts = new RedisScriptExecutor(new PhpRedisExecutor($client));
    $result = $scripts->executeScript(
        new RedisScript('return 123'),
        [],
        [],
        RedisOperationEffect::ReadOnly,
    ); // 123
} finally {
    $client->close();
}
```

The transport implements RedisExecutorInterface for EVAL only and returns complete canonical integer replies. Direct calls require a canonical decimal key count and routing keys matching the wire key list. Other command names and malformed requests are rejected before dispatch. Noninteger or incomplete replies are failures; do not use this transport for scripts that normally return strings, arrays or null.

Supply a dedicated connected, nonpersistent, atomic-mode client to the authoritative primary, with zero retries and finite connect/read timeouts of 0.001–2147482 seconds. Set credentials and TLS as appropriate before constructing the executor. Do not share, pool, reconfigure or use the borrowed client for other work while the executor is live; do not use inherited connections after fork. No redirects, retries, automatic close or clone/serialization are provided. After an uncertain dispatch or failed reply, discard the executor and the borrowed client.

## Predis transport

Install the optional dependency alongside this package: Predis 3.8 or a compatible later 3.x release. The adapter owns a dedicated connection; it does not borrow a high-level Predis client or require ext-redis.

```php
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\Transport\PredisExecutor;

$executor = new PredisExecutor([
    'host' => '127.0.0.1',
    'port' => 6379,
    'timeout' => 1.0,
    'read_write_timeout' => 1.0,
]);

try {
    $reply = $executor->execute('PING', [], RedisOperationEffect::ReadOnly);
    // 'PONG'
} finally {
    $executor->close();
}
```

Use RedisScriptExecutor with the same adapter for Lua. Successful RESP2 results preserve string bytes, integers, null and ordered nested lists. A complete Redis server error preserves a validated error code and its previous cause, without treating a potential mutation as rolled back. A complete error reply can leave the connection synchronized; do not infer that the failed mutation is safe to retry. Network or incomplete-response failures invalidate the executor and it cannot reopen the connection.

Use trusted single-node Predis parameters with RESP2, no persistence, asynchronous connection or retry configuration. The default connect and read/write timeouts are one second. Both must be finite and between 0.001 and 2147482 seconds. TCP and ACL/database initialization are verified against real Redis 6.2, 7.4 and 8.4. The Unix socket and TLS schemes have also passed disposable real-server integration checks on Redis 8.4; TLS certificate and peer-name verification cannot be disabled. No cluster routing, automatic retry, pipeline, transaction or subscription support. Commands that change connection modes or session state are rejected; use dedicated application operations. For EVAL/EVALSHA and read-only variants the supplied routing keys must agree with the wire keys.

## Native socket script transport

Componenta\Redis\Transport\RedisSocketExecutor implements RedisScriptExecutorInterface without Predis or ext-redis. It retains the bounded Rate Limiter protocol, authenticated TCP/TLS connections and explicit Redis Cluster routing.

```php
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\Transport\RedisSocketExecutor;

$executor = new RedisSocketExecutor('127.0.0.1:6379');

try {
    $reply = $executor->executeScript(
        new RedisScript('return {42, ARGV[1]}'),
        ['orders:{42}:state'],
        ['value'],
        RedisOperationEffect::ReadOnly,
    ); // [42, 'value']
} finally {
    $executor->close();
}
```

By default the socket executor sends EVAL and conservatively classifies server errors. Only set RedisScript::$reservesTransportErrors to true for an audited script whose reserved transport errors cannot originate from the script, including propagated command errors. That explicit promise permits EVALSHA cache recovery and validated Redis Cluster redirects. It is not inferred from the source or operation effect. The shared RedisScriptExecutor bridge ignores this promise and continues to dispatch one EVAL.

The socket transport accepts 1–128 keys and at most 1024 string arguments. Its success reply is a flat list of at most 259 supported RESP2 elements: nonnegative integers up to 4503599627370495, bounded strings, or null bulk values. Bulk strings are limited to 256 bytes, control lines to 4094 bytes excluding CRLF. These are the existing bounded Rate Limiter transport limits, not limits on the general RedisExecutorInterface. Use PredisExecutor for ordinary commands or larger/nested reply shapes.

Configure the constructor with trusted seed host:port, optional cluster mode and explicitly allowed clusterNodes, optional username/password, TLS and CA/client certificate files, connectTimeout/commandTimeout in (0, 60] seconds and maxRedirects in 0–16. TLS requires ext-openssl, native chain and name validation and matching typed SAN; common-name fallback is insufficient. No ambiguous mutation is replayed. A failed connection is discarded; a later independent operation may establish a new connection. close() closes cached connections and resets cluster routing, not the executor's ability to accept a new independent operation.

See the [development contract](docs/contract.md) and [verification record](docs/verification.md).
