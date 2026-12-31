<?php

declare(strict_types=1);

namespace Componenta\Redis;

use function str_contains;

/** Explicit byte-preserving composition of a Redis keyspace. */
final readonly class RedisKeyspace
{
    private string $keyPrefix;

    public function __construct(
        public string $prefix,
        public ?string $hashTag = null,
    ) {
        if ($hashTag !== null && ($hashTag === '' || str_contains($prefix, '{') || str_contains($hashTag, '}'))) {
            throw new \InvalidArgumentException('The explicit Redis hash tag must be nonempty and cannot be preempted or closed early.');
        }

        $this->keyPrefix = $prefix . ':' . ($hashTag === null ? '' : '{' . $hashTag . '}:');
    }

    public function key(string $suffix): string
    {
        return $this->keyPrefix . $suffix;
    }

    /** @return array{prefix: string, hashTag: ?string} */
    public function __serialize(): array
    {
        return ['prefix' => $this->prefix, 'hashTag' => $this->hashTag];
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        if (count($data) !== 2 || !is_string($data['prefix'] ?? null)
            || !array_key_exists('hashTag', $data)
            || ($data['hashTag'] !== null && !is_string($data['hashTag']))) {
            throw new \InvalidArgumentException('Invalid serialized Redis keyspace.');
        }

        $this->__construct($data['prefix'], $data['hashTag']);
    }
}
