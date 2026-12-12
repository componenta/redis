<?php

declare(strict_types=1);

namespace Componenta\Redis;

interface RedisScriptExecutorInterface
{
    /**
     * @param list<string> $keys Ordered KEYS.
     * @param list<string> $arguments Ordered ARGV.
     * @return string|int|list<mixed>|null A complete successful RESP2 reply, without coercion.
     */
    public function executeScript(
        RedisScript $script,
        array $keys,
        array $arguments,
        RedisOperationEffect $effect,
    ): string|int|array|null;
}
