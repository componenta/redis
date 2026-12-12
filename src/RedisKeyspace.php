<?php

declare(strict_types=1);

namespace Componenta\Redis;

/** Explicit byte-preserving composition of a Redis keyspace. */
final readonly class RedisKeyspace
{
    public function __construct(
        public string $prefix,
        public ?string $hashTag = null,
    ) {
        if ($hashTag !== null && ($hashTag === '' || str_contains($prefix, '{') || str_contains($hashTag, '}'))) {
            throw new \InvalidArgumentException('The explicit Redis hash tag must be nonempty and cannot be preempted or closed early.');
        }
    }

    public function key(string $suffix): string
    {
        return $this->prefix . ':' . ($this->hashTag === null ? '' : '{' . $this->hashTag . '}:') . $suffix;
    }
}
