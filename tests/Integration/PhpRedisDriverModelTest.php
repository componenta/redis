<?php

declare(strict_types=1);

use Componenta\Redis\Exception\RedisIndeterminateException;
use Componenta\Redis\Exception\RedisNotExecutedException;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\Transport\PhpRedisExecutor;

/** External-driver test double; no network or private executor state. */
function componentaNativeDriverModel(): Redis
{
    return new class extends Redis {
        public bool $connected = true;
        public int $mode = self::ATOMIC;
        public int $retries = 0;
        public float|false $connectTimeout = 1.0;
        public float $readTimeout = 1.0;
        public int $reads = 0;
        public int $requests = 0;
        public array $counters = [0, 0];
        public ?Closure $onTimeout = null;
        public ?Closure $onCounter = null;

        public function isConnected(): bool { return $this->connected; }
        public function getMode(): int { return $this->mode; }
        public function getOption(int $option): mixed { return $this->retries; }
        public function getTimeout(): float|false
        {
            ++$this->reads;
            if ($this->onTimeout !== null) {
                ($this->onTimeout)();
            }
            return $this->connectTimeout;
        }
        public function getReadTimeout(): float { ++$this->reads; return $this->readTimeout; }
        public function getTransferredBytes(): array
        {
            if ($this->onCounter !== null) {
                ($this->onCounter)();
            }
            return $this->counters;
        }
        public function rawCommand(string $command, mixed ...$arguments): mixed
        {
            ++$this->requests;
            $this->counters[1] += 4;

            return 1;
        }
    };
}

test('native driver preflight does not consult connection-opening getters after a definite refusal', function (string $field, mixed $value): void {
    $driver = componentaNativeDriverModel();
    $driver->$field = $value;
    expect(fn () => new PhpRedisExecutor($driver))->toThrow(RedisNotExecutedException::class)
        ->and($driver->reads)->toBe(0)
        ->and($driver->requests)->toBe(0);
})->with([
    ['connected', false], ['mode', 1], ['retries', 1],
])->group('redis-integration', 'phpredis-model');

test('native driver rejects invalid finite timeout boundaries before application dispatch', function (string $field, float|false $value): void {
    $driver = componentaNativeDriverModel();
    $driver->$field = $value;
    expect(fn () => new PhpRedisExecutor($driver))->toThrow(RedisNotExecutedException::class)
        ->and($driver->requests)->toBe(0);
})->with([
    ['connectTimeout', false],
    ['connectTimeout', INF],
    ['connectTimeout', NAN],
    ['connectTimeout', 0.000999],
    ['connectTimeout', 2147482.001],
    ['readTimeout', 0.0],
    ['readTimeout', INF],
    ['readTimeout', 2147483.0],
])->group('redis-integration', 'phpredis-model');

test('native driver accepts exact timeout boundaries', function (float $seconds): void {
    $driver = componentaNativeDriverModel();
    $driver->connectTimeout = $driver->readTimeout = $seconds;
    $executor = new PhpRedisExecutor($driver);
    expect($executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly))->toBe(1)
        ->and($driver->requests)->toBe(1);
})->with([0.001, 2147482.0])->group('redis-integration', 'phpredis-model');

test('native driver reentry and configuration exceptions leave the execution guard usable', function (): void {
    $driver = componentaNativeDriverModel();
    $executor = new PhpRedisExecutor($driver);
    $operation = fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly);
    $driver->onTimeout = function () use ($operation, $driver): void {
        $driver->onTimeout = null;
        expect($operation)->toThrow(RedisNotExecutedException::class);
    };
    expect($operation())->toBe(1)->and($driver->requests)->toBe(1);
    $cause = new RuntimeException('Fixture validation failed.');
    $driver->onTimeout = static function () use ($cause): never { throw $cause; };
    try {
        $operation();
        test()->fail('Expected a pre-dispatch failure.');
    } catch (RedisNotExecutedException $error) {
        expect($error->getPrevious())->toBe($cause);
    }
    $driver->onTimeout = null;
    expect($operation())->toBe(1)->and($driver->requests)->toBe(2);
})->group('redis-integration', 'phpredis-model');

test('invalid native response counter is a pre-dispatch failure', function (array $counters): void {
    $driver = componentaNativeDriverModel();
    $executor = new PhpRedisExecutor($driver);
    $driver->counters = $counters;
    expect(fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::MayMutate))
        ->toThrow(RedisNotExecutedException::class)
        ->and($driver->requests)->toBe(0);
})->with([[[]], [[0, -1]], [[0, '1']]])->group('redis-integration', 'phpredis-model');

test('native counter regression after application dispatch does not confirm mutation', function (): void {
    $driver = componentaNativeDriverModel();
    $driver->counters = [0, 100];
    $executor = new PhpRedisExecutor($driver);
    $reads = 0;
    $driver->onCounter = static function () use ($driver, &$reads): void {
        if (++$reads === 2) {
            $driver->counters = [0, 1];
        }
    };
    $operation = fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::MayMutate);
    expect($operation)->toThrow(RedisIndeterminateException::class)
        ->and($operation)->toThrow(RedisNotExecutedException::class)
        ->and($driver->requests)->toBe(1);
})->group('redis-integration', 'phpredis-model');


test('native driver disconnect during validation does not dispatch the operation', function (): void {
    $driver = componentaNativeDriverModel();
    $executor = new PhpRedisExecutor($driver);
    $driver->onTimeout = static function () use ($driver): void { $driver->connected = false; };
    expect(fn () => $executor->execute('EVAL', ['return 1', '0'], RedisOperationEffect::MayMutate))
        ->toThrow(RedisNotExecutedException::class)
        ->and($driver->requests)->toBe(0);
})->group('redis-integration', 'phpredis-model');
