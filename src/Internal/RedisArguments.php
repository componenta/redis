<?php

declare(strict_types=1);

namespace Componenta\Redis\Internal;

/** @internal Shared validation of binary-safe ordered Redis request arguments. */
final class RedisArguments
{
    /**
     * @param array<array-key, mixed> $values
     * @return list<string>
     */
    public static function validate(#[\SensitiveParameter] array $values, bool $detachReferences = false): array
    {
        if (!array_is_list($values)) {
            throw new \InvalidArgumentException('Redis keys and arguments must be ordered lists.');
        }

        $copy = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Redis keys and arguments must contain only strings.');
            }
            if ($detachReferences) {
                $copy[] = $value;
            }
        }

        /** @var list<string> $values Every element and the list shape were checked above. */
        return $detachReferences ? $copy : $values;
    }

    /**
     * @param array<array-key, mixed> $arguments
     * @param array<array-key, mixed> $keys
     */
    public static function validateScriptCommand(
        #[\SensitiveParameter] array $arguments,
        #[\SensitiveParameter] array $keys,
    ): void {
        self::validate($arguments);
        self::validate($keys);

        if (count($arguments) < 2 || $arguments[1] !== (string) count($keys)
            || array_slice($arguments, 2, count($keys)) !== $keys) {
            throw new \InvalidArgumentException('Script key count and routing keys must agree.');
        }
    }
}
