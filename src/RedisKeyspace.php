<?php

declare(strict_types=1);

namespace Componenta\Redis;

/** Explicit byte-preserving composition of a Redis keyspace. */
final readonly class RedisKeyspace
{
    public function __construct(
        public string $prefix,
        public ?string $hashTag = null,
    ) {}

    public function key(string $suffix): string
    {
        return $this->prefix . ':' . ($this->hashTag === null ? '' : '{' . $this->hashTag . '}:') . $suffix;
    }
}
