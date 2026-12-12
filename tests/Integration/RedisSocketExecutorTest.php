<?php

declare(strict_types=1);

use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\Transport\RedisSocketExecutor;

function componentaSocketEndpoint(): string
{
    $port = getenv('COMPONENTA_REDIS_TEST_PORT');
    if (!is_string($port) || !ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('Configure an explicit disposable loopback Redis test port.');
    }

    return '127.0.0.1:' . $port;
}

test('the native socket executor returns the real bounded RESP2 script result with exact binary arguments', function (): void {
    $executor = new RedisSocketExecutor(componentaSocketEndpoint());
    try {
        expect($executor->executeScript(
            new RedisScript('return {42, ARGV[1], ARGV[2], false}'),
            ['componenta:redis:test:' . bin2hex(random_bytes(16))],
            ["\x00\xff\r\n", ''],
            RedisOperationEffect::ReadOnly,
        ))->toBe([42, "\x00\xff\r\n", '', null]);
    } finally {
        $executor->close();
    }
})->group('redis-integration', 'socket-integration');
