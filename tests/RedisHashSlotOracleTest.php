<?php

declare(strict_types=1);

use Componenta\Redis\RedisHashSlot;

/** Independent bit-at-a-time reference, deliberately not the bytewise implementation. */
function referenceRedisClusterSlot(string $key): int
{
    $open = strpos($key, '{');
    if ($open !== false) {
        $close = strpos($key, '}', $open + 1);
        if ($close !== false && $close > $open + 1) {
            $key = substr($key, $open + 1, $close - $open - 1);
        }
    }
    $crc = 0;
    for ($i = 0; $i < strlen($key); ++$i) {
        $crc ^= ord($key[$i]) << 8;
        for ($bit = 0; $bit < 8; ++$bit) {
            $crc = (($crc << 1) ^ (($crc & 0x8000) !== 0 ? 0x1021 : 0)) & 0xffff;
        }
    }
    return $crc % 16384;
}

test('bytewise slot calculation matches the polynomial reference for every two-byte key and binary hash tags', function (): void {
    // Includes every two-byte value, including embedded NUL and non-UTF8.
    for ($i = 0; $i < 65536; ++$i) {
        $key = pack('n', $i);
        if (RedisHashSlot::of($key) !== referenceRedisClusterSlot($key)) {
            throw new RuntimeException('Slot mismatch for key ' . bin2hex($key));
        }
    }

    $keys = ['', '{', '}', '{}', '{}{later}', '{tag}{second}', '{{tag}}',
        'prefix{tag', 'prefix}suffix{tag}', "prefix{\0\xff}suffix", "prefix\0\xff",
        '{x}{', '{x}{y}', 'x{{}y}z'];
    $random = new Random\Randomizer(new Random\Engine\Mt19937(617786));
    for ($i = 0; $i < 1024; ++$i) {
        $binary = $random->getBytes($random->getInt(1, 512));
        $keys[] = match ($i % 3) {
            0 => $binary,
            1 => 'prefix{' . $binary . '}suffix',
            2 => '{}{' . $binary . '}',
        };
    }
    foreach ($keys as $key) {
        expect(RedisHashSlot::of($key))->toBe(referenceRedisClusterSlot($key));
    }
    // Redis hashes the whole key when the first brace pair is empty.
    expect(RedisHashSlot::of('{}{later}'))->toBe(referenceRedisClusterSlot('{}{later}'));
    expect(RedisHashSlot::of('{x}{y}'))->toBe(RedisHashSlot::of('x'));
});

test('common cluster slot accepts exact shared materials and true collisions while rejecting every mismatched member', function (): void {
    // All two-byte binary keys partition into the actual CRC16 slots.
    // Distinct raw keys in each partition are accepted; equality of tags
    // must not become a necessary condition for same-slot operations.
    $groups = [];
    for ($i = 0; $i < 65536; ++$i) {
        $key = pack('n', $i);
        $groups[referenceRedisClusterSlot($key)][] = $key;
    }
    foreach ($groups as $slot => $keys) {
        if (RedisHashSlot::common(...$keys) !== $slot || RedisHashSlot::common(...array_reverse($keys)) !== $slot) {
            throw new RuntimeException('Rejected a true Redis hash-slot collision.');
        }
    }

    $oracle = static function (array $keys): ?int {
        $slot = referenceRedisClusterSlot($keys[0]);
        foreach ($keys as $key) {
            if (referenceRedisClusterSlot($key) !== $slot) {
                return null;
            }
        }
        return $slot;
    };
    $random = new Random\Randomizer(new Random\Engine\Mt19937(70621));
    foreach ([1, 4, 32, 128] as $length) {
        foreach ([1, 8, 32, 128] as $size) {
            $tag = str_repeat('a', $length);
            $keys = array_map(static fn (int $i): string => 'p:{' . $tag . '}:' . $i, range(1, $size));
            expect(RedisHashSlot::common(...$keys))->toBe($oracle($keys));
            foreach ([0, intdiv($size, 2), $size - 1] as $position) {
                $changed = $keys;
                $changed[$position] = '{foreign}:' . $position;
                expect(RedisHashSlot::common(...$changed))->toBe($oracle($changed));
            }
        }
    }
    // A bare key and a tagged key can have the same material. Only the
    // first pair matters: empty braces do not permit later-tag selection.
    foreach ([
        ['tag', '{tag}', 'a:{tag}:b'],
        ['{}later{tag}', '{tag}'],
        ["a:{x\0y}:b", "c:{x\0y}:d", "x\0y"],
        ['{', '}', '{{}}', '{x}{y}'],
        ['a:{0}', '0', 'b:{00}'],
        ['0', '0'],
        ['', ''],
    ] as $keys) {
        expect(RedisHashSlot::common(...$keys))->toBe($oracle($keys));
    }
    for ($i = 0; $i < 2000; ++$i) {
        $tag = $random->getBytes($random->getInt(1, 128));
        $keys = [];
        for ($j = 0, $size = $random->getInt(1, 16); $j < $size; ++$j) {
            $prefix = $random->getBytes($random->getInt(1, 16));
            $keys[] = match ($i % 5) {
                0 => 'p:{' . $tag . '}:' . $prefix,
                1 => '{}' . $prefix . '{' . $tag . '}',
                2 => $prefix,
                3 => '{' . $tag . '}',
                default => $j % 2 === 0 ? 'x{' . $tag . '}' : $tag,
            };
        }
        if (RedisHashSlot::common(...$keys) !== $oracle($keys)) {
            throw new RuntimeException('Common slot diverged from the polynomial reference.');
        }
    }
    expect(true)->toBeTrue();
});
