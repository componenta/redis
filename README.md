# Componenta Redis

Shared Redis infrastructure for Componenta libraries. PHP 8.4+ (64-bit), with no runtime Composer dependencies or Redis PHP extension required.

**Development package:** cluster slot and keyspace helpers, driver-neutral execution contracts and the EVAL bridge are available. The optional native PhpRedis transport supports integer-valued EVAL scripts. Other client transports are not implemented yet.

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

The bridge sends EVAL once and preserves the exact KEYS, ARGV, routing keys and operation effect. Invalid lists are rejected before dispatch. RedisScript retains its source bytes; the bridge does not cache or replay scripts.

Successful RESP2 replies are strings, integers, null or ordered nested lists of successful replies. The transport must not convert a missing value to false, an integer to a string, or a driver failure to a success. A declared read-only operation must have no mutation effect, including delivery ownership or metadata changes. Use MayMutate when uncertain.

Expected execution failures extend Exception\RedisExecutionException:

- RedisNotExecutedException: positive evidence the operation did not execute.
- RedisReadFailedException: no confirmed successful reply to a read-only operation.
- RedisIndeterminateException: a mutation may have applied fully or partially; do not automatically replay.

The exception retains its previous cause and an optional serverErrorCode. A server error code alone does not establish that a mutation did not execute.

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

See the [development contract](docs/contract.md) and [verification record](docs/verification.md).
