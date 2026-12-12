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
    $unexpectedWarnings = [];
    set_error_handler(static function (int $severity, string $message) use (&$unexpectedWarnings): bool {
        if ($severity !== E_WARNING || !str_starts_with($message, 'stream_socket_enable_crypto():')) {
            $unexpectedWarnings[] = $message;
        }
        // A rejected CA is expected; unrelated warnings are asserted below.
        return true;
    }, E_WARNING);
    try {
        expect(fn () => new PredisExecutor($wrongCa))->toThrow(RedisNotExecutedException::class);
    } finally {
        restore_error_handler();
    }
    expect($unexpectedWarnings)->toBe([]);
})->with(['tls', 'rediss'])->group('redis-integration', 'socket-topology');
