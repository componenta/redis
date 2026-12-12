<?php

declare(strict_types=1);

namespace Componenta\Redis;

/** A trusted Lua script, retaining its exact source bytes. */
final readonly class RedisScript
{
    public function __construct(
        public string $source,
        /** True only when transport-reserved errors cannot originate from the script, including propagated command errors. */
        public bool $reservesTransportErrors = false,
    ) {}
}
