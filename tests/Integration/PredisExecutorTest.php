<?php

declare(strict_types=1);

use Componenta\Redis\Exception\RedisIndeterminateException;
use Componenta\Redis\Exception\RedisNotExecutedException;
use Componenta\Redis\Exception\RedisReadFailedException;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\RedisScriptExecutor;
use Componenta\Redis\Transport\PredisExecutor;

require_once __DIR__ . '/Support/PredisFixture.php';

test('Predis executes one real command and returns the complete status as a string', function (): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    try {
        expect($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }
})->group('redis-integration', 'predis-integration');

test('Predis preserves binary key and value bytes and distinguishes empty from missing', function (): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16)) . "\x00\xff";
    $empty = $key . ':empty';
    $missing = $key . ':missing';
    $value = "\x00\xff\x80\r\n";

    try {
        expect($executor->execute('SET', [$key, $value], RedisOperationEffect::MayMutate, [$key]))->toBe('OK')
            ->and($executor->execute('SET', [$empty, ''], RedisOperationEffect::MayMutate, [$empty]))->toBe('OK')
            ->and($executor->execute('MGET', [$key, $empty, $missing], RedisOperationEffect::ReadOnly, [$key, $empty, $missing]))
            ->toBe([$value, '', null]);
    } finally {
        try {
            $executor->execute('DEL', [$key, $empty], RedisOperationEffect::MayMutate, [$key, $empty]);
        } finally {
            $executor->close();
        }
    }
})->group('redis-integration', 'predis-integration');

test('Predis returns real RESP2 integer, string, null and nested list replies without coercion', function (
    string $source,
    string|int|array|null $expected,
): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    try {
        $scripts = new RedisScriptExecutor($executor);
        expect($scripts->executeScript(new RedisScript($source), [], [], RedisOperationEffect::ReadOnly))->toBe($expected);
    } finally {
        $executor->close();
    }
})->with([
    'negative integer' => ['return -123', -123],
    'string digits' => ['return "003"', '003'],
    'missing value' => ['return false', null],
    'empty array' => ['return {}', []],
    'nested responses' => ['return {42, "42", false, {"", redis.status_reply("OK")}}', [42, '42', null, ['', 'OK']]],
])->group('redis-integration', 'predis-integration');

test('Predis transports Redis Streams consumer-group replies without restructuring them', function (): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));
    try {
        expect($executor->execute('XADD', [$key, '1-0', 'body', "\x00\xff"], RedisOperationEffect::MayMutate, [$key]))
            ->toBe('1-0')
            ->and($executor->execute('XGROUP', ['CREATE', $key, 'group', '0'], RedisOperationEffect::MayMutate, [$key]))
            ->toBe('OK')
            ->and($executor->execute('XREADGROUP', ['GROUP', 'group', 'consumer', 'COUNT', '1', 'STREAMS', $key, '>'], RedisOperationEffect::MayMutate, [$key]))
            ->toBe([[$key, [['1-0', ['body', "\x00\xff"]]]]])
            ->and($executor->execute('XACK', [$key, 'group', '1-0'], RedisOperationEffect::MayMutate, [$key]))
            ->toBe(1);
    } finally {
        try {
            $executor->execute('DEL', [$key], RedisOperationEffect::MayMutate, [$key]);
        } finally {
            $executor->close();
        }
    }
})->group('redis-integration', 'predis-integration');

test('a complete Redis error preserves its code and leaves the transport synchronized', function (): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));
    try {
        $create = fn () => $executor->execute('XGROUP', ['CREATE', $key, 'group', '0', 'MKSTREAM'], RedisOperationEffect::MayMutate, [$key]);
        expect($create())->toBe('OK');

        $observed = null;
        try {
            $create();
        } catch (RedisIndeterminateException $error) {
            $observed = $error;
        }

        expect($observed)->toBeInstanceOf(RedisIndeterminateException::class)
            ->and($observed->serverErrorCode)->toBe('BUSYGROUP')
            ->and($observed->getPrevious())->toBeInstanceOf(Predis\Response\ServerException::class)
            ->and($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        try {
            $executor->execute('DEL', [$key], RedisOperationEffect::MayMutate, [$key]);
        } finally {
            $executor->close();
        }
    }
})->group('redis-integration', 'predis-integration');

test('a script error after mutation is indeterminate and does not undo or repeat the mutation', function (
    string $token,
    ?string $expectedCode,
): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));
    try {
        $scripts = new RedisScriptExecutor($executor);
        $mutation = new RedisScript('redis.call("INCR", KEYS[1]); return redis.error_reply(ARGV[1])');
        $observed = null;
        try {
            $scripts->executeScript($mutation, [$key], [$token . ' test failure'], RedisOperationEffect::MayMutate);
        } catch (RedisIndeterminateException $error) {
            $observed = $error;
        }

        expect($observed)->toBeInstanceOf(RedisIndeterminateException::class)
            ->and($observed->serverErrorCode)->toBe($expectedCode)
            ->and($executor->execute('GET', [$key], RedisOperationEffect::ReadOnly, [$key]))->toBe('1');
    } finally {
        try {
            $executor->execute('DEL', [$key], RedisOperationEffect::MayMutate, [$key]);
        } finally {
            $executor->close();
        }
    }
})->with([
    'standard code' => ['ERR', 'ERR'],
    'invalid suffix' => ['BUSYGROUP-INVALID', null],
])->group('redis-integration', 'predis-integration');

test('a nested server error is not returned as a successful RESP2 value', function (): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    try {
        $scripts = new RedisScriptExecutor($executor);
        $observed = null;
        try {
            $scripts->executeScript(
                new RedisScript('return {1, {redis.error_reply("ERR test failure")}, 2}'),
                [],
                [],
                RedisOperationEffect::ReadOnly,
            );
        } catch (RedisReadFailedException $error) {
            $observed = $error;
        }

        expect($observed)->toBeInstanceOf(RedisReadFailedException::class)
            ->and($observed->serverErrorCode)->toBe('ERR')
            ->and($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }
})->group('redis-integration', 'predis-integration');

test('invalid request shape and connection-state commands are rejected before dispatch', function (
    string $command,
    array $arguments,
    array $keys,
): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    try {
        expect(fn () => $executor->execute($command, $arguments, RedisOperationEffect::MayMutate, $keys))
            ->toThrow(InvalidArgumentException::class)
            ->and($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }
})->with([
    'empty command' => ['', [], []],
    'invalid name' => ['X GROUP', [], []],
    'transaction mode' => ['MULTI', [], []],
    'protocol change' => ['hello', ['3'], []],
    'subscription' => ['SUBSCRIBE', ['test'], []],
    'integer argument' => ['GET', [1], []],
    'sparse arguments' => ['GET', [1 => 'key'], []],
    'associative routing' => ['GET', ['key'], ['key' => 'key']],
    'non-string routing' => ['GET', ['key'], [1]],
    'wrong script count' => ['EVAL', ['return 1', '1'], []],
    'wrong script routing' => ['EVAL', ['return 1', '1', 'a'], ['b']],
])->group('redis-integration', 'predis-integration');

test('Predis refuses unsafe connection configuration before opening a connection', function (array $parameters): void {
    expect(fn () => new PredisExecutor($parameters + componentaPredisParameters()))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'persistent' => [['persistent' => true]],
    'asynchronous' => [['async_connect' => true]],
    'retry parameter' => [['retry' => 1]],
    'unsupported protocol' => [['protocol' => 3]],
    'unsupported scheme' => [['scheme' => 'invalid']],
    'no read deadline' => [['read_write_timeout' => 0]],
    'unbounded connect timeout' => [['timeout' => INF]],
    'tiny timeout' => [['timeout' => 0.0000005]],
    'TLS peer verification disabled' => [['scheme' => 'tls', 'ssl' => ['verify_peer' => false]]],
    'TLS peer name verification disabled' => [['scheme' => 'tls', 'ssl' => ['verify_peer_name' => false]]],
])->group('redis-integration', 'predis-integration');

test('a closed Predis executor cannot reopen its connection, and ownership cannot be copied', function (): void {
    $executor = new PredisExecutor(componentaPredisParameters());
    try {
        expect(fn () => clone $executor)->toThrow(LogicException::class)
            ->and(fn () => serialize($executor))->toThrow(LogicException::class)
            ->and($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }
    $executor->close();
    expect(fn () => $executor->execute('PING', [], RedisOperationEffect::ReadOnly))
        ->toThrow(RedisNotExecutedException::class);
})->group('redis-integration', 'predis-integration');

test('Predis rejects an inherited executor after fork', function (): void {
    if (!function_exists('pcntl_fork')) {
        throw new RuntimeException('The process-isolation integration test requires pcntl.');
    }

    $executor = new PredisExecutor(componentaPredisParameters());
    try {
        $child = pcntl_fork();
        if ($child === -1) {
            throw new RuntimeException('Cannot start process-isolation fixture.');
        }
        if ($child === 0) {
            try {
                $executor->execute('PING', [], RedisOperationEffect::ReadOnly);
                exit(2);
            } catch (RedisNotExecutedException) {
                try {
                    $executor->close();
                    exit(4);
                } catch (RedisNotExecutedException) {
                    exit(0);
                } catch (Throwable) {
                    exit(5);
                }
            } catch (Throwable) {
                exit(3);
            }
        }

        expect(pcntl_waitpid($child, $status))->toBe($child)
            ->and(pcntl_wifexited($status))->toBeTrue()
            ->and(pcntl_wexitstatus($status))->toBe(0)
            ->and($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }
})->group('redis-integration', 'predis-integration');

test('Predis classifies transport loss by effect and never replays the operation', function (
    string $fault,
    string $replyShape,
    string $source,
    bool $readOnly = false,
): void {
    $parameters = componentaPredisParameters();
    $key = 'componenta:redis:test:' . bin2hex(random_bytes(16));
    $process = proc_open(
        ['python3', __DIR__ . '/Support/resp-fault-proxy.py', (string) $parameters['port'], $fault, $replyShape],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes,
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start the isolated loopback fault fixture.');
    }
    fclose($pipes[0]);
    $observer = $executor = null;
    $events = $errors = '';

    try {
        stream_set_timeout($pipes[1], 5);
        $ready = fgets($pipes[1]);
        if ($ready === false || !ctype_digit(trim($ready))
            || (int) trim($ready) < 1 || (int) trim($ready) > 65535) {
            throw new RuntimeException('Fault fixture did not report a valid loopback port.');
        }

        $observer = new PredisExecutor($parameters);
        $executor = new PredisExecutor(['port' => (int) trim($ready)] + $parameters);
        $scripts = new RedisScriptExecutor($executor);
        $script = new RedisScript($source);
        $effect = $readOnly ? RedisOperationEffect::ReadOnly : RedisOperationEffect::MayMutate;

        expect(fn () => $scripts->executeScript($script, [$key], [], $effect))
            ->toThrow($readOnly ? RedisReadFailedException::class : RedisIndeterminateException::class)
            ->and(fn () => $scripts->executeScript($script, [$key], [], $effect))
            ->toThrow(RedisNotExecutedException::class)
            ->and($observer->execute('GET', [$key], RedisOperationEffect::ReadOnly, [$key]))
            ->toBe($readOnly || str_starts_with($fault, 'request-') ? null : '1');
    } finally {
        try {
            $executor?->close();
            if ($observer !== null) {
                try {
                    $observer->execute('DEL', [$key], RedisOperationEffect::MayMutate, [$key]);
                } finally {
                    $observer->close();
                }
            }
        } finally {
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
})->with([
    'lost reply' => ['drop', 'integer', 'return redis.call("INCR", KEYS[1])'],
    'partial integer' => ['partial-close', 'integer', 'return redis.call("INCR", KEYS[1])'],
    'partial integer timeout' => ['partial-timeout', 'integer', 'return redis.call("INCR", KEYS[1])'],
    'partial request' => ['request-close', 'integer', 'return redis.call("INCR", KEYS[1])'],
    'partial request timeout' => ['request-timeout', 'integer', 'return redis.call("INCR", KEYS[1])'],
    'reply timeout' => ['reply-timeout', 'integer', 'return redis.call("INCR", KEYS[1])'],
    'partial bulk reply' => ['partial-close', 'bulk', 'return tostring(redis.call("INCR", KEYS[1]))'],
    'partial nested array reply' => ['partial-close', 'array', 'return {redis.call("INCR", KEYS[1]), {"done"}}'],
    'lost inspection reply' => ['drop', 'integer', 'return 1', true],
    'incomplete inspection reply' => ['partial-close', 'bulk', 'return "1"', true],
])->group('redis-integration', 'predis-integration');


test('Predis rejects native restoration without creating another connection', function (): void {
    $payload = sprintf('O:%d:"%s":0:{}', strlen(PredisExecutor::class), PredisExecutor::class);
    expect(fn () => unserialize($payload, ['allowed_classes' => [PredisExecutor::class]]))
        ->toThrow(LogicException::class);
})->group('redis-integration', 'predis-integration');

test('Predis TCP scheme alias preserves ordinary reply semantics', function (): void {
    $executor = new PredisExecutor(['scheme' => 'redis'] + componentaPredisParameters());
    try {
        expect($executor->execute('PING', [], RedisOperationEffect::ReadOnly))->toBe('PONG');
    } finally {
        $executor->close();
    }
})->group('redis-integration', 'predis-integration');
