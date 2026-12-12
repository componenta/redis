<?php

declare(strict_types=1);

namespace Componenta\Redis;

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
        return $this->executor->execute(
            'EVAL',
            [$script->source, (string) count($keys), ...$keys, ...$arguments],
            $effect,
            $keys,
        );
    }
}
