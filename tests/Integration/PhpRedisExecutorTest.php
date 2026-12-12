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
function componentaRedisTestPort(): int
{
    $port = getenv('COMPONENTA_REDIS_TEST_PORT');
    if (!extension_loaded('redis') || !is_string($port) || !ctype_digit($port)
        || (int) $port < 1 || (int) $port > 65535) {
        throw new RuntimeException('Configure phpredis and an explicit disposable loopback Redis test port.');
    }

    return (int) $port;
}

function componentaPhpRedisClient(?int $proxyPort = null): Redis
{
    $port = $proxyPort ?? componentaRedisTestPort();
    $client = new Redis();
    if (!$client->connect('127.0.0.1', $port, 1.0, null, 0, 1.0)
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

test('PhpRedis refuses pipeline or transaction mode before dispatch', function (string $mode): void {
    $client = componentaPhpRedisClient();
    try {
        $executor = new PhpRedisExecutor($client);
        $client->multi($mode === 'pipeline' ? Redis::PIPELINE : Redis::MULTI);
        expect(fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::MayMutate))
            ->toThrow(RedisNotExecutedException::class);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->with(['pipeline', 'transaction'])->group('redis-integration');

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

test('network loss never confirms or replays an uncertain Redis mutation', function (string $fault): void {
    $port = componentaRedisTestPort();
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));
    $process = proc_open(
        ['python3', __DIR__ . '/Support/resp-fault-proxy.py', (string) $port, $fault],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start the isolated loopback fault fixture.');
    }
    fclose($pipes[0]);
    $observer = $client = null;
    $events = $errors = '';

    try {
        stream_set_timeout($pipes[1], 5);
        $ready = fgets($pipes[1]);
        if ($ready === false || !ctype_digit(trim($ready))
            || (int) trim($ready) < 1 || (int) trim($ready) > 65535) {
            throw new RuntimeException('Fault fixture did not report a valid loopback port.');
        }

        $observer = componentaPhpRedisClient();
        $client = componentaPhpRedisClient((int) trim($ready));
        $scripts = new RedisScriptExecutor(new PhpRedisExecutor($client));
        $reads = new RedisScriptExecutor(new PhpRedisExecutor($observer));
        $mutation = new RedisScript('return redis.call("INCR", KEYS[1])');

        expect(fn () => $scripts->executeScript($mutation, [$key], [], RedisOperationEffect::MayMutate))
            ->toThrow(RedisIndeterminateException::class)
            ->and(fn () => $scripts->executeScript($mutation, [$key], [], RedisOperationEffect::MayMutate))
            ->toThrow(RedisNotExecutedException::class)
            ->and($reads->executeScript(
                new RedisScript('return tonumber(redis.call("GET", KEYS[1]) or "0")'),
                [$key],
                [],
                RedisOperationEffect::ReadOnly,
            ))->toBe(str_starts_with($fault, 'request-') ? 0 : 1);
    } finally {
        try {
            if ($client !== null && $client->isConnected()) {
                $client->close();
            }
            if ($observer !== null) {
                try {
                    $observer->rawCommand('DEL', $key);
                } finally {
                    $observer->close();
                }
            }
        } finally {
            // The proxy remains available for retries until the client is finished.
            proc_terminate($process);
            $events = stream_get_contents($pipes[1]);
            $errors = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
        }
    }

    expect($errors)->toBe('')
        ->and(explode("\n", trim($events)))->toBe([
            'EVAL',
            str_starts_with($fault, 'request-') ? 'TRUNCATE' : 'DROP',
        ]);
})->with(['drop', 'partial-close', 'partial-timeout', 'request-close', 'request-timeout', 'reply-timeout'])
    ->group('redis-integration');

test('an inherited executor cannot be used by a forked process', function (): void {
    if (!function_exists('pcntl_fork')) {
        throw new RuntimeException('The process-isolation integration test requires pcntl.');
    }

    $client = componentaPhpRedisClient();
    try {
        $executor = new PhpRedisExecutor($client);
        $child = pcntl_fork();
        if ($child === -1) {
            throw new RuntimeException('Cannot start process-isolation fixture.');
        }
        if ($child === 0) {
            try {
                $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly);
                exit(2);
            } catch (RedisNotExecutedException) {
                exit(0);
            } catch (Throwable) {
                exit(3);
            }
        }

        expect(pcntl_waitpid($child, $status))->toBe($child)
            ->and(pcntl_wifexited($status))->toBeTrue()
            ->and(pcntl_wexitstatus($status))->toBe(0)
            ->and($executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly))->toBe(1);
    } finally {
        if ($client->isConnected()) {
            $client->close();
        }
    }
})->group('redis-integration');
