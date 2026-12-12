<?php

declare(strict_types=1);

use Componenta\Redis\RedisKeyspace;

test('a keyspace preserves exact consumer key bytes with or without an explicit tag', function (
    string $prefix,
    ?string $hashTag,
    string $suffix,
    string $expected,
): void {
    expect((new RedisKeyspace($prefix, $hashTag))->key($suffix))->toBe($expected);
})->with([
    'rate limiter' => ['componenta:rl:v1', 'auth', 'abcd', 'componenta:rl:v1:{auth}:abcd'],
    'untagged limiter' => ['componenta:rl:v1', null, 'abcd', 'componenta:rl:v1:abcd'],
    'queue stream' => ['componenta:queue', 'emails', 'v1:stream', 'componenta:queue:{emails}:v1:stream'],
    'queue delayed' => ['componenta:queue', 'emails', 'v1:delayed', 'componenta:queue:{emails}:v1:delayed'],
    'lock' => ['componenta:lock:v1:orders', null, '6f72646572', 'componenta:lock:v1:orders:6f72646572'],
    'empty suffix' => ['p', null, '', 'p:'],
    'no trimming or normalization' => ['p:', '0', ':s', 'p::{0}::s'],
    'binary data' => ["p\x00", "\xff\x00", "\x80{other}", "p\x00:{\xff\x00}:\x80{other}"],
    'raw suffix can contain braces' => ['p', null, '{other}', 'p:{other}'],
]);

test('an explicit hash tag cannot be empty, preempted or prematurely closed', function (string $prefix, string $hashTag): void {
    expect(fn () => new RedisKeyspace($prefix, $hashTag))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'empty tag' => ['p', ''],
    'prefix already contains a complete tag' => ['p{other}', 'auth'],
    'prefix contains an incomplete tag' => ['p{', 'auth'],
    'tag contains a closing brace' => ['p', 'au}th'],
]);
