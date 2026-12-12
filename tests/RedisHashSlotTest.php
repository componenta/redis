<?php

declare(strict_types=1);

use Componenta\Redis\RedisHashSlot;

test('a Redis key maps to the CRC16 XMODEM cluster slot', function (): void {
    // CRC16/XMODEM check vector, 0x31C3 modulo 16384.
    expect(RedisHashSlot::of('123456789'))->toBe(12739);
});
