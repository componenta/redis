<?php

declare(strict_types=1);

use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\RedisScriptExecutor;
use Componenta\Redis\Transport\PredisExecutor;

test('Predis Unix socket connections execute the same byte-preserving command and script contracts', function (): void {
    $path = getenv('COMPONENTA_REDIS_UNIX_SOCKET');
    if (!is_string($path) || $path === '') {
        throw new RuntimeException('Requires the disposable Redis Unix socket fixture.');
    }
    $executor = new PredisExecutor(['scheme' => 'unix', 'path' => $path]);
    $key = 'componenta:redis:unix:' . bin2hex(random_bytes(16));
    try {
        expect($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG')
            ->and($executor->execute('SET', [$key, "\x00\xff"], RedisOperationEffect::MayMutate, [$key]))->toBe('OK')
            ->and((new RedisScriptExecutor($executor))->executeScript(
                new RedisScript('return redis.call("GET", KEYS[1])'),
                [$key],
                [],
                RedisOperationEffect::ReadOnly,
            ))->toBe("\x00\xff");
    } finally {
        try {
            $executor->execute('DEL', [$key], RedisOperationEffect::MayMutate, [$key]);
        } finally {
            $executor->close();
        }
    }
})->group('redis-integration', 'socket-topology');
