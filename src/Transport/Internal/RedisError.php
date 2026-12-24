<?php

declare(strict_types=1);

namespace Componenta\Redis\Transport\Internal;

/** @internal A complete top-level RESP2 error, not a transport failure. */
final readonly class RedisError
{
    public function __construct(public string $message) {}

    public static function codeFromMessage(string $message): ?string
    {
        return preg_match('/\A([A-Z][A-Z0-9_]{0,31})(?: |\z)/', $message, $matches) === 1
            ? $matches[1]
            : null;
    }
}
