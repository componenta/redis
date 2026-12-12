<?php

declare(strict_types=1);

use Componenta\Redis\Exception\RedisIndeterminateException;
use Componenta\Redis\Exception\RedisNotExecutedException;
use Componenta\Redis\Exception\RedisReadFailedException;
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

test('PhpRedis preserves binary key and argument bytes despite client transformations', function (): void {
    $client = componentaPhpRedisClient();
    $observer = componentaPhpRedisClient();
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16)) . "\x00\xff";
    $value = "\x00\xff\x80";

    try {
        expect($client->setOption(Redis::OPT_PREFIX, 'ignored:'))->toBeTrue()
            ->and($client->setOption(Redis::OPT_SERIALIZER, Redis::SERIALIZER_PHP))->toBeTrue();

        $scripts = new RedisScriptExecutor(new PhpRedisExecutor($client));
        $reads = new RedisScriptExecutor(new PhpRedisExecutor($observer));

        expect($scripts->executeScript(
            new RedisScript('redis.call("SET", KEYS[1], ARGV[1]); return #ARGV[1]'),
            [$key],
            [$value],
            RedisOperationEffect::MayMutate,
        ))->toBe(3)
            ->and($reads->executeScript(
                new RedisScript('return redis.call("GET", KEYS[1]) == ARGV[1] and 1 or 0'),
                [$key],
                [$value],
                RedisOperationEffect::ReadOnly,
            ))->toBe(1);
    } finally {
        try {
            $observer->rawCommand('DEL', $key, 'ignored:' . $key);
        } finally {
            $client->close();
            $observer->close();
        }
    }
})->group('redis-integration');

test('unsupported or invalid raw requests are rejected without damaging the connection', function (
    string $command,
    array $arguments,
    array $keys,
): void {
    $client = componentaPhpRedisClient();

    try {
        $transport = new PhpRedisExecutor($client);
        expect(fn () => $transport->execute($command, $arguments, RedisOperationEffect::MayMutate, $keys))
            ->toThrow(InvalidArgumentException::class)
            ->and($transport->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly))->toBe(1);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->with([
    'unsupported command' => ['PING', [], []],
    'missing count' => ['EVAL', ['return 1'], []],
    'incorrect count' => ['EVAL', ['return 1', '1'], []],
    'noncanonical count' => ['EVAL', ['return 1', '00'], []],
    'missing key' => ['EVAL', ['return 1', '1'], ['a']],
    'routing mismatch' => ['EVAL', ['return 1', '1', 'a'], ['b']],
    'sparse arguments' => ['EVAL', [1 => 'return 1', 2 => '0'], []],
    'non-string argument' => ['EVAL', ['return 1', '0', 42], []],
    'associative routing' => ['EVAL', ['return 1', '1', 'a'], ['name' => 'a']],
    'non-string key' => ['EVAL', ['return 1', '1', '42'], [42]],
])->group('redis-integration');

test('PhpRedis rechecks retry and timeout configuration before every operation', function (): void {
    $client = componentaPhpRedisClient();
    try {
        $executor = new PhpRedisExecutor($client);
        $run = fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly);

        expect($client->setOption(Redis::OPT_MAX_RETRIES, 1))->toBeTrue()
            ->and($run)->toThrow(RedisNotExecutedException::class)
            ->and($client->setOption(Redis::OPT_MAX_RETRIES, 0))->toBeTrue()
            ->and($client->setOption(Redis::OPT_READ_TIMEOUT, 0.0000005))->toBeTrue()
            ->and($run)->toThrow(RedisNotExecutedException::class)
            ->and($client->setOption(Redis::OPT_READ_TIMEOUT, 1.0))->toBeTrue()
            ->and($run())->toBe(1);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->group('redis-integration');

test('PhpRedis refuses pipeline or transaction mode before dispatch', function (int $mode): void {
    $client = componentaPhpRedisClient();
    try {
        $executor = new PhpRedisExecutor($client);
        $client->multi($mode);
        expect(fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::MayMutate))
            ->toThrow(RedisNotExecutedException::class);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->with([Redis::PIPELINE, Redis::MULTI])->group('redis-integration');

test('a disconnected PhpRedis client is never implicitly reopened during preflight', function (): void {
    $client = componentaPhpRedisClient();
    $executor = new PhpRedisExecutor($client);
    $client->close();

    expect(fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::MayMutate))
        ->toThrow(RedisNotExecutedException::class)
        ->and(fn () => new PhpRedisExecutor($client))->toThrow(RedisNotExecutedException::class)
        ->and($client->isConnected())->toBeFalse();
})->group('redis-integration');

test('an unsupported reply is not reported as success and invalidates the executor', function (
    RedisOperationEffect $effect,
    string $exception,
): void {
    $client = componentaPhpRedisClient();
    try {
        $executor = new PhpRedisExecutor($client);
        expect(fn () => $executor->execute('EVAL', ['return "unexpected"', '0'], $effect))
            ->toThrow($exception)
            ->and(fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly))
            ->toThrow(RedisNotExecutedException::class);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->with([
    'read' => [RedisOperationEffect::ReadOnly, RedisReadFailedException::class],
    'possible mutation' => [RedisOperationEffect::MayMutate, RedisIndeterminateException::class],
])->group('redis-integration');

test('a Redis script error after a real mutation is indeterminate and is not replayed', function (): void {
    $client = componentaPhpRedisClient();
    $observer = componentaPhpRedisClient();
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));

    try {
        $executor = new PhpRedisExecutor($client);
        $scripts = new RedisScriptExecutor($executor);
        $reads = new RedisScriptExecutor(new PhpRedisExecutor($observer));
        $mutation = new RedisScript('redis.call("INCR", KEYS[1]); return redis.error_reply("ERR test failure")');

        expect(fn () => $scripts->executeScript($mutation, [$key], [], RedisOperationEffect::MayMutate))
            ->toThrow(RedisIndeterminateException::class)
            ->and(fn () => $scripts->executeScript($mutation, [$key], [], RedisOperationEffect::MayMutate))
            ->toThrow(RedisNotExecutedException::class)
            ->and($reads->executeScript(
                new RedisScript('return tonumber(redis.call("GET", KEYS[1]) or "0")'),
                [$key],
                [],
                RedisOperationEffect::ReadOnly,
            ))->toBe(1);
    } finally {
        try {
            $observer->rawCommand('DEL', $key);
        } finally {
            if ($client->isConnected()) {
                $client->close();
            }
            $observer->close();
        }
    }
})->group('redis-integration');

test('an executor cannot be cloned or serialized into another connection owner', function (): void {
    $client = componentaPhpRedisClient();
    try {
        $executor = new PhpRedisExecutor($client);
        $serialized = sprintf('O:%d:"%s":0:{}', strlen(PhpRedisExecutor::class), PhpRedisExecutor::class);

        expect(fn () => clone $executor)->toThrow(LogicException::class)
            ->and(fn () => serialize($executor))->toThrow(LogicException::class)
            ->and(fn () => unserialize($serialized, ['allowed_classes' => [PhpRedisExecutor::class]]))
            ->toThrow(LogicException::class)
            ->and($executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly))->toBe(1);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->group('redis-integration');
