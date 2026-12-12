<?php

declare(strict_types=1);

namespace Componenta\Redis;

use Componenta\Redis\Internal\RedisArguments;

/** Adapts the common raw command transport to Lua execution without implicit retries. */
final readonly class RedisScriptExecutor implements RedisScriptExecutorInterface
{
    public function __construct(
        private RedisExecutorInterface $executor,
    ) {}

    /** @inheritDoc */
    public function executeScript(
        RedisScript $script,
        array $keys,
        array $arguments,
        RedisOperationEffect $effect,
    ): string|int|array|null {
        RedisArguments::validate($keys);
        RedisArguments::validate($arguments);

        return $this->executor->execute(
            'EVAL',
            [$script->source, (string) count($keys), ...$keys, ...$arguments],
            $effect,
            $keys,
        );
    }
}
