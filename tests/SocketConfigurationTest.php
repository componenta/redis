<?php

declare(strict_types=1);

use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\Transport\RedisSocketExecutor;

test('invalid transport configuration is rejected before connecting', function (array $options): void {
    expect(fn()=>new RedisSocketExecutor(...$options))->toThrow(InvalidArgumentException::class);
})->with([
    [['seed'=>'tcp://localhost:6379']],
    [['seed'=>'localhost:65536']],
    [['seed'=>'localhost']],
    [['seed'=>':6379']],
    [['seed'=>'localhost:0']],
    [['seed'=>'[127.0.0.1]:6379']],
    [['seed'=>'[1:::2]:6379']],
    [['seed'=>'[::g]:6379']],
    [['seed'=>'[::1]:65536']],
    [['cluster'=>true,'clusterNodes'=>['[1:::2]:6379']]],
    [['clusterNodes'=>['localhost:6380']]],
    [['cluster'=>true,'clusterNodes'=>[123]]],
    [['username'=>'user']],
    [['password'=>'']],
    [['connectTimeout'=>0.0]],
    [['commandTimeout'=>INF]],
    [['maxRedirects'=>17]],
]);

test('equivalent IPv6 endpoint spellings have a canonical socket identity', function (string $endpoint, string $expected): void {
    $executor = new RedisSocketExecutor($endpoint);
    expect($executor->__debugInfo()['seed'])->toBe($expected);
})->with([
    ['[0:0:0:0:0:0:0:1]:6379', '[::1]:6379'],
    ['::1:6379', '[::1]:6379'],
    ['[2001:0DB8:0:0:0:0:0:1]:6379', '[2001:db8::1]:6379'],
    ['[::ffff:192.0.2.1]:6379', '[::ffff:192.0.2.1]:6379'],
    ['127.0.0.1:6379', '127.0.0.1:6379'],
    ['redis.internal:6379', 'redis.internal:6379'],
]);

test('numeric aliases cannot enter the Redis endpoint allowlist as DNS identities', function (string $host): void {
    expect(fn () => new RedisSocketExecutor($host . ':6379'))->toThrow(InvalidArgumentException::class);
    expect(fn () => new RedisSocketExecutor(cluster: true, clusterNodes: [$host . ':6380']))
        ->toThrow(InvalidArgumentException::class);
})->with([
    '127.1', '127.0.1', '127.000.0.1', '127.0.0.01',
    '2130706433', '0x7f000001', '0X7F000001', '017700000001',
    '0x7f.0.0.1', '0177.1', '127.0.0.1.', '127.1.',
    'redis..example', '-redis.example', 'redis-.example', '.',
    'redis-.', 'redis.example-.', '9--.',
    "127.0.0.1\0junk", "redis\0.example", "redis\n.example", 'redis/example',
    str_repeat('a',64) . '.example',
]);

test('TLS options reject configurations that cannot authenticate the connection', function (): void {
    $file = __FILE__;
    expect(fn () => new RedisSocketExecutor(tlsCaFile: $file))->toThrow(InvalidArgumentException::class);
    expect(fn () => new RedisSocketExecutor(tls: true, tlsCaFile: $file . '.missing'))->toThrow(InvalidArgumentException::class);
    expect(fn () => new RedisSocketExecutor(tls: true, tlsClientKey: $file))->toThrow(InvalidArgumentException::class);
});

test('valid literal and DNS hosts retain their exact configured identity', function (string $host): void {
    $executor = new RedisSocketExecutor($host . ':6379');
    expect($executor->__debugInfo()['seed'])->toBe($host . ':6379');
})->with([
    '127.0.0.1', '192.0.2.1', 'redis', 'redis-2', 'Redis.Example',
    '123.example', '0x7f.example', 'redis.example.', str_repeat('a',63) . '.example',
]);


test('maximum DNS presentation length includes an optional root dot without weakening label limits', function (): void {
    $maximum = implode('.', [str_repeat('a',63), str_repeat('b',63), str_repeat('c',63), str_repeat('d',61)]);
    expect(strlen($maximum))->toBe(253);
    foreach ([$maximum, $maximum . '.'] as $name) {
        expect((new RedisSocketExecutor($name . ':6379'))->__debugInfo()['seed'])->toBe($name . ':6379');
    }
    foreach ([$maximum . 'd', $maximum . 'd.', $maximum . '..', str_repeat('x',64) . '.example'] as $name) {
        expect(fn () => new RedisSocketExecutor($name . ':6379'))->toThrow(InvalidArgumentException::class);
    }
});

test('oversized transport lists are rejected before allocating another list', function (): void {
    $executor = new RedisSocketExecutor('127.0.0.1:1');
    $large = array_fill(0, 131_073, 'arg');
    $reject = static function (array $keys, array $arguments) use ($executor): int {
        $baseline = memory_get_usage(false);
        memory_reset_peak_usage();
        try {
            $executor->executeScript(new RedisScript('return {}'), $keys, $arguments, RedisOperationEffect::MayMutate);
            throw new RuntimeException('Oversized argument list was not rejected.');
        } catch (InvalidArgumentException) {
            return memory_get_peak_usage(false) - $baseline;
        }
    };
    // Warm both rejection paths before measuring transient allocations.
    $reject($large, []);
    $reject(['key'], $large);
    expect($reject($large, []))->toBeLessThan(256 * 1024);
    expect($reject(['key'], $large))->toBeLessThan(256 * 1024);
});

test('native socket debug information exposes configuration but not credentials', function (): void {
    $tls = extension_loaded('openssl');
    $executor = new RedisSocketExecutor('localhost:6379', cluster: true, tls: $tls, username: 'test-user',
        password: 'fixture-only-password', connectTimeout: 2.0, commandTimeout: 3.0, maxRedirects: 4);
    expect($executor->__debugInfo())->toBe([
        'seed' => 'localhost:6379', 'cluster' => true, 'tls' => $tls,
        'connectTimeout' => 2.0, 'commandTimeout' => 3.0, 'maxRedirects' => 4,
        'credentialsConfigured' => true, 'customCaConfigured' => false, 'clientCertificateConfigured' => false,
    ]);
    expect(fn () => clone $executor)->toThrow(Error::class)
        ->and(fn () => serialize($executor))->toThrow(LogicException::class)
        ->and(fn () => $executor->__unserialize([]))->toThrow(LogicException::class);
})->group('socket-config');
