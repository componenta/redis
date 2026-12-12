# Componenta Redis

Shared Redis infrastructure for Componenta libraries. PHP 8.4+ (64-bit), with no runtime Composer dependencies or Redis PHP extension required.

**Development package:** cluster slot calculation and byte-preserving keyspace composition are available; execution contracts and client adapters are not implemented yet.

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

See the [development contract](docs/contract.md) and [verification record](docs/verification.md).
