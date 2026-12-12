<?php

declare(strict_types=1);

use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\RedisScriptExecutor;
use Componenta\Redis\Transport\PhpRedisExecutor;

/** Only an explicitly configured disposable loopback test server may be used. */
function componentaPhpRedisClient(): Redis
{
    $port = getenv('COMPONENTA_REDIS_TEST_PORT');
    if (!extension_loaded('redis') || !is_string($port) || !ctype_digit($port)
        || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('Configure phpredis and an explicit disposable loopback Redis test port.');
    }

    $client = new Redis();
    if (!$client->connect('127.0.0.1', (int) $port, 1.0, null, 0, 1.0)
        || !$client->setOption(Redis::OPT_MAX_RETRIES, 0)) {
        throw new RuntimeException('Cannot configure the isolated Redis test connection.');
    }

    return $client;
}

test('the PhpRedis transport returns a complete integer script reply from real Redis', function (): void {
    $client = componentaPhpRedisClient();
    try {
        $scripts = new RedisScriptExecutor(new PhpRedisExecutor($client));

        expect($scripts->executeScript(
            new RedisScript('return -123'),
            [],
            [],
            RedisOperationEffect::ReadOnly,
        ))->toBe(-123);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->group('redis-integration');
