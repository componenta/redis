<?php

declare(strict_types=1);

use Componenta\Redis\Exception\RedisNotExecutedException;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\Transport\PredisExecutor;

test('Predis establishes a real mutually authenticated TLS connection', function (string $scheme): void {
    $directory = getenv('REDIS_TLS_FIXTURES');
    if (!is_string($directory) || $directory === '') {
        throw new RuntimeException('Requires generated disposable TLS fixtures.');
    }

    $parameters = [
        'scheme' => $scheme,
        'host' => 'localhost',
        'port' => 7200,
        'ssl' => [
            'cafile' => $directory . '/ca.crt',
            'local_cert' => $directory . '/client.crt',
            'local_pk' => $directory . '/client.key',
        ],
    ];

    $executor = new PredisExecutor($parameters);
    try {
        expect($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }

    $wrongCa = $parameters;
    $wrongCa['ssl']['cafile'] = $directory . '/other-ca.crt';
    expect(fn () => new PredisExecutor($wrongCa))->toThrow(RedisNotExecutedException::class);
})->with(['tls', 'rediss'])->group('redis-integration', 'socket-topology');
