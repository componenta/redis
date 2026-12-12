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
        self::assertStringList($keys);
        self::assertStringList($arguments);

        return $this->executor->execute(
            'EVAL',
            [$script->source, (string) count($keys), ...$keys, ...$arguments],
            $effect,
            $keys,
        );
    }

    /** @param array<array-key, mixed> $values */
    private static function assertStringList(array $values): void
    {
        if (!array_is_list($values)) {
            throw new \InvalidArgumentException('Redis keys and arguments must be ordered lists.');
        }

        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Redis keys and arguments must contain only strings.');
            }
        }
    }
}
