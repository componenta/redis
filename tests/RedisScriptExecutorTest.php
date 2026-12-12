<?php

declare(strict_types=1);

use Componenta\Redis\RedisExecutorInterface;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\RedisScriptExecutor;

test('script execution preserves ordered binary arguments and explicit command routing', function (): void {
    // Stand-in for the external Redis command transport, not an owned helper.
    $transport = new class implements RedisExecutorInterface {
        public array $requests = [];

        public function execute(string $command, array $arguments, RedisOperationEffect $effect, array $keys = []): string|int|array|null
        {
            $this->requests[] = [$command, $arguments, $effect, $keys];

            return [42, '42', null, ["\xff\x00", '']];
        }
    };

    $script = new RedisScript('return {42, "42"}');
    $reply = (new RedisScriptExecutor($transport))->executeScript(
        $script,
        ["p:{a}:\x00", 'p:{a}:b'],
        ["\x80\x00", '', '003'],
        RedisOperationEffect::MayMutate,
    );

    expect($reply)->toBe([42, '42', null, ["\xff\x00", '']])
        ->and($transport->requests)->toBe([
            [
                'EVAL',
                ['return {42, "42"}', '2', "p:{a}:\x00", 'p:{a}:b', "\x80\x00", '', '003'],
                RedisOperationEffect::MayMutate,
                ["p:{a}:\x00", 'p:{a}:b'],
            ],
        ]);
});

test('invalid script key or argument lists are rejected before transport dispatch', function (array $keys, array $arguments): void {
    $transport = new class implements RedisExecutorInterface {
        public int $calls = 0;

        public function execute(string $command, array $arguments, RedisOperationEffect $effect, array $keys = []): string|int|array|null
        {
            ++$this->calls;

            return 1;
        }
    };

    expect(fn () => (new RedisScriptExecutor($transport))->executeScript(
        new RedisScript('return 1'),
        $keys,
        $arguments,
        RedisOperationEffect::MayMutate,
    ))->toThrow(InvalidArgumentException::class)
        ->and($transport->calls)->toBe(0);
})->with([
    'associative keys' => [['named' => 'key'], []],
    'sparse keys' => [[1 => 'key'], []],
    'non-string key' => [[42], []],
    'associative arguments' => [[], ['named' => 'value']],
    'sparse arguments' => [[], [2 => 'value']],
    'integer argument' => [[], [42]],
    'float argument' => [[], [1.25]],
    'null argument' => [[], [null]],
    'nested argument' => [[], [['value']]],
]);

test('script execution preserves the transport failure and does not replay the operation', function (
    string $failureClass,
    RedisOperationEffect $effect,
    ?string $serverErrorCode,
): void {
    $cause = new RuntimeException('Transport diagnostic.');
    $failure = new $failureClass('Redis operation failed.', serverErrorCode: $serverErrorCode, previous: $cause);

    $transport = new class($failure) implements RedisExecutorInterface {
        public int $calls = 0;

        public function __construct(private Throwable $failure) {}

        public function execute(string $command, array $arguments, RedisOperationEffect $effect, array $keys = []): string|int|array|null
        {
            ++$this->calls;
            throw $this->failure;
        }
    };

    $observed = null;
    try {
        (new RedisScriptExecutor($transport))->executeScript(
            new RedisScript('return 1'),
            [],
            [],
            $effect,
        );
    } catch (Componenta\Redis\Exception\RedisExecutionException $error) {
        $observed = $error;
    }

    expect($observed)->toBe($failure)
        ->and($observed->getPrevious())->toBe($cause)
        ->and($observed->serverErrorCode)->toBe($serverErrorCode)
        ->and($transport->calls)->toBe(1);
})->with([
    'definitely not executed' => [Componenta\Redis\Exception\RedisNotExecutedException::class, RedisOperationEffect::MayMutate, null],
    'read failed' => [Componenta\Redis\Exception\RedisReadFailedException::class, RedisOperationEffect::ReadOnly, 'ERR'],
    'mutation outcome unknown' => [Componenta\Redis\Exception\RedisIndeterminateException::class, RedisOperationEffect::MayMutate, null],
    'server error after a possible mutation' => [Componenta\Redis\Exception\RedisIndeterminateException::class, RedisOperationEffect::MayMutate, 'ERR'],
]);


test('the general script bridge preserves scalar and null results with zero keys and does not use cache recovery', function (
    string|int|array|null $reply,
): void {
    $transport = new class($reply) implements RedisExecutorInterface {
        public array $requests = [];
        public function __construct(private string|int|array|null $reply) {}

        public function execute(string $command, array $arguments, RedisOperationEffect $effect, array $keys = []): string|int|array|null
        {
            $this->requests[] = [$command, $arguments, $effect, $keys];
            return $this->reply;
        }
    };
    $script = new RedisScript('return 1', reservesTransportErrors: true);
    expect((new RedisScriptExecutor($transport))->executeScript($script, [], [], RedisOperationEffect::ReadOnly))->toBe($reply)
        ->and($transport->requests)->toBe([
            ['EVAL', ['return 1', '0'], RedisOperationEffect::ReadOnly, []],
        ]);
})->with([[null], [0], ['0'], [''], [[]]]);
