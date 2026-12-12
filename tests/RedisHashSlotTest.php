<?php

declare(strict_types=1);

use Componenta\Redis\RedisHashSlot;

test('a Redis key maps to the CRC16 XMODEM cluster slot', function (): void {
    // CRC16/XMODEM check vector, 0x31C3 modulo 16384.
    expect(RedisHashSlot::of('123456789'))->toBe(12739);
});

test('Redis Cluster hashes only the first nonempty brace pair, otherwise the whole key', function (string $key, int $slot): void {
    expect(RedisHashSlot::of($key))->toBe($slot);
})->with([
    'shared tag' => ['orders:{123456789}:stream', 12739],
    'first empty pair disables tagging' => ['foo{}{bar}', 8363],
    'nested opening brace is part of the tag' => ['foo{{bar}}zap', 4015],
    'first pair wins' => ['foo{bar}{zap}', 5061],
    'unclosed tag hashes the full key' => ['foo{bar', 15278],
    'closing brace before tag' => ['}{bar}', 5061],
    'binary tag' => ["\x00{\xff\x00}\x01", 1023],
    'empty key' => ['', 0],
    'binary key' => ["\x00\xff\x80", 4727],
]);

test('a set of keys has a common slot only when their actual Redis slots agree', function (array $keys, ?int $expected): void {
    expect(RedisHashSlot::common(...$keys))->toBe($expected);
})->with([
    'no keys' => [[], null],
    'one key' => [['bar'], 5061],
    'shared tag' => [['p:{auth}:stream', 'p:{auth}:delayed'], 13741],
    'different slots' => [['foo', 'bar'], null],
    'different hash materials with equal CRC slots' => [['key:56', 'key:3200'], 14754],
    'binary hash tag' => [["a:{\xff\x00}:x", "b:{\xff\x00}:y"], 1023],
]);
