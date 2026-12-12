<?php

declare(strict_types=1);

namespace Componenta\Redis;

/** Synchronous execution of one trusted raw Redis command. */
interface RedisExecutorInterface
{
    /**
     * @param list<string> $arguments Exact wire argument bytes, excluding the command name.
     * @param list<string> $keys Exact routing keys; never infer or rewrite them.
     * @return string|int|list<mixed>|null A complete successful RESP2 reply, without coercion.
     * @throws \InvalidArgumentException Invalid local input, before dispatch.
     * @throws \Componenta\Redis\Exception\RedisNotExecutedException Proven non-execution.
     * @throws \Componenta\Redis\Exception\RedisReadFailedException Unconfirmed read-only operation.
     * @throws \Componenta\Redis\Exception\RedisIndeterminateException A mutation may have executed.
     */
    public function execute(
        string $command,
        array $arguments,
        RedisOperationEffect $effect,
        array $keys = [],
    ): string|int|array|null;
}
