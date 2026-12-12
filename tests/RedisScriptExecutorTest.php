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
