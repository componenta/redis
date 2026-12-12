<?php

declare(strict_types=1);

namespace Componenta\Redis;

interface RedisScriptExecutorInterface
{
    /**
     * @param list<string> $keys Ordered KEYS.
     * @param list<string> $arguments Ordered ARGV.
     * @return string|int|list<mixed>|null A complete successful RESP2 reply, without coercion.
     * @throws \InvalidArgumentException Invalid local input, before dispatch.
     * @throws \Componenta\Redis\Exception\RedisNotExecutedException Proven non-execution.
     * @throws \Componenta\Redis\Exception\RedisReadFailedException Unconfirmed read-only operation.
     * @throws \Componenta\Redis\Exception\RedisIndeterminateException A mutation may have executed.
     */
    public function executeScript(
        RedisScript $script,
        array $keys,
        array $arguments,
        RedisOperationEffect $effect,
    ): string|int|array|null;
}
