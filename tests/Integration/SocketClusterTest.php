<?php

declare(strict_types=1);

use Componenta\Redis\RedisHashSlot;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\Transport\PredisExecutor;
use Componenta\Redis\Transport\RedisSocketExecutor;

test('native socket routing reaches all three real Redis Cluster primaries and preserves the common slot', function (): void {
    $nodes = ['127.0.0.1:7000', '127.0.0.1:7001', '127.0.0.1:7002'];
    $configured = getenv('COMPONENTA_REDIS_CLUSTER');
    if ($configured !== implode(',', $nodes)) {
        throw new RuntimeException('Requires the disposable loopback three-primary test cluster.');
    }

    $prefix = 'componenta:redis:cluster:' . bin2hex(random_bytes(16));
    $observer = new PredisExecutor(['host' => '127.0.0.1', 'port' => 7000]);
    $first = new RedisSocketExecutor($nodes[0], cluster: true, clusterNodes: $nodes);
    $second = new RedisSocketExecutor($nodes[2], cluster: true, clusterNodes: $nodes);
    $keys = [];

    $increment = new RedisScript(
        'local r = redis.pcall("INCR", KEYS[1]); if type(r) == "table" then return {"failed"} end; return {r}',
        reservesTransportErrors: true,
    );
    $read = new RedisScript(
        'local r = redis.pcall("GET", KEYS[1]); if type(r) == "table" then return {"failed"} end; return {r}',
        reservesTransportErrors: true,
    );
    $delete = new RedisScript(
        'local r = redis.pcall("DEL", KEYS[1]); if type(r) == "table" then return {"failed"} end; return {r}',
        reservesTransportErrors: true,
    );

    try {
        for ($i = 0; $i < 1000 && count($keys) < 3; ++$i) {
            $key = $prefix . ':{' . $i . '}:value';
            $slot = $observer->execute('CLUSTER', ['KEYSLOT', $key], RedisOperationEffect::ReadOnly);
            expect($slot)->toBe(RedisHashSlot::of($key));
            $range = $slot <= 5460 ? 0 : ($slot <= 10922 ? 1 : 2);
            $keys[$range] = $key;
        }
        expect(count($keys))->toBe(3);
        foreach ($keys as $key) {
            expect($first->executeScript($increment, [$key], [], RedisOperationEffect::MayMutate))->toBe([1])
                ->and($second->executeScript($read, [$key], [], RedisOperationEffect::ReadOnly))->toBe(['1'])
                ->and($first->executeScript($increment, [$key], [], RedisOperationEffect::MayMutate))->toBe([2]);
        }

        $sameSlot = substr($keys[0], 0, -strlen('value')) . 'other';
        $atomic = new RedisScript('return {KEYS[1], KEYS[2]}', reservesTransportErrors: true);
        expect($first->executeScript($atomic, [$keys[0], $sameSlot], [], RedisOperationEffect::ReadOnly))
            ->toBe([$keys[0], $sameSlot])
            ->and(fn () => $first->executeScript($atomic, [$keys[0], $keys[1]], [], RedisOperationEffect::ReadOnly))
            ->toThrow(InvalidArgumentException::class);
    } finally {
        try {
            foreach ($keys as $key) {
                $first->executeScript($delete, [$key], [], RedisOperationEffect::MayMutate);
            }
        } finally {
            $first->close();
            $second->close();
            $observer->close();
        }
    }
})->group('redis-integration', 'socket-topology');
