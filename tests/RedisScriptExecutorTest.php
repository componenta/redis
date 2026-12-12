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
