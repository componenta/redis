<?php

declare(strict_types=1);

use Componenta\Redis\Exception\RedisIndeterminateException;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\Transport\PredisExecutor;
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

test('unclassified script failures after a mutation are indeterminate without a replay', function (
    string $token,
    ?string $expectedCode,
    bool $reserved,
): void {
    $endpoint = componentaSocketEndpoint();
    $executor = new RedisSocketExecutor($endpoint);
    $observer = new PredisExecutor(['host' => '127.0.0.1', 'port' => (int) substr($endpoint, strrpos($endpoint, ':') + 1)]);
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));
    try {
        $script = new RedisScript(
            'redis.pcall("INCR", KEYS[1]); return redis.error_reply(ARGV[1])',
            reservesTransportErrors: $reserved,
        );
        $failure = null;
        try {
            $executor->executeScript($script, [$key], [$token . ' test failure'], RedisOperationEffect::MayMutate);
        } catch (RedisIndeterminateException $error) {
            $failure = $error;
        }

        expect($failure)->toBeInstanceOf(RedisIndeterminateException::class)
            ->and($failure->serverErrorCode)->toBe($expectedCode)
            ->and($observer->execute('GET', [$key], RedisOperationEffect::ReadOnly, [$key]))->toBe('1');
    } finally {
        try {
            $observer->execute('DEL', [$key], RedisOperationEffect::MayMutate, [$key]);
        } finally {
            $executor->close();
            $observer->close();
        }
    }
})->with([
    'ordinary error' => ['ERR', 'ERR', false],
    'script reports READONLY' => ['READONLY', 'READONLY', false],
    'script reports NOSCRIPT' => ['NOSCRIPT', 'NOSCRIPT', false],
    'invalid ordinary code' => ['invalid', null, false],
    'lowercase cached code' => ['invalid', null, true],
    'punctuation in cached code' => ['BAD-CODE', null, true],
    'maximum cached code' => [str_repeat('A', 30) . '_1', str_repeat('A', 30) . '_1', true],
    'oversized cached code' => [str_repeat('B', 33), null, true],
])->group('redis-integration', 'socket-integration');

test('explicit trusted-script cache recovery executes the actual mutation exactly once per call', function (): void {
    $executor = new RedisSocketExecutor(componentaSocketEndpoint());
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));
    $script = new RedisScript('return {redis.call("INCR", KEYS[1])} -- ' . bin2hex(random_bytes(16)), reservesTransportErrors: true);
    try {
        expect($executor->executeScript($script, [$key], [], RedisOperationEffect::MayMutate))->toBe([1])
            ->and($executor->executeScript($script, [$key], [], RedisOperationEffect::MayMutate))->toBe([2]);
    } finally {
        try {
            $executor->executeScript(new RedisScript('return {redis.call("DEL", KEYS[1])}'), [$key], [], RedisOperationEffect::MayMutate);
        } finally {
            $executor->close();
        }
    }
})->group('redis-integration', 'socket-integration');
