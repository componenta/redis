# Componenta Redis

Shared Redis infrastructure for Componenta libraries. PHP 8.4+ (64-bit), with no runtime Composer dependencies or Redis PHP extension required.

**Development package:** cluster slot calculation is available; execution contracts and client adapters are not implemented yet.

## Cluster slot calculation

`Componenta\Redis\RedisHashSlot::of(string $key): int` returns the slot (0–16383) for any binary Redis key. It uses Redis Cluster CRC16/XMODEM and the first brace-pair rule.

```php
use Componenta\Redis\RedisHashSlot;

RedisHashSlot::of('orders:{123456789}:stream'); // 12739
RedisHashSlot::of('orders:{123456789}:delayed'); // 12739
```

If the first pair is empty or incomplete, the whole key is hashed. Keys are not modified or normalized.

See the [development contract](docs/contract.md) and [verification record](docs/verification.md).
