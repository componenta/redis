<?php

declare(strict_types=1);

use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\Transport\PredisExecutor;

function componentaPredisParameters(): array
{
    $port = getenv('COMPONENTA_REDIS_TEST_PORT');
    if (!is_string($port) || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('Configure an explicit disposable loopback Redis test port.');
    }

    return [
        'scheme' => 'tcp',
        'host' => '127.0.0.1',
        'port' => (int) $port,
        'timeout' => 1.0,
        'read_write_timeout' => 1.0,
    ];
}

test('Predis executes one real command and returns the complete status as a string', function (): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    try {
        expect($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }
})->group('redis-integration');
