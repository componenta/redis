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

test('a serialized keyspace round trips without losing binary configuration', function (): void {
    $original = new RedisKeyspace("p\x00", "\xff");
    $restored = unserialize(serialize($original), ['allowed_classes' => [RedisKeyspace::class]]);

    expect($restored)->toBeInstanceOf(RedisKeyspace::class)
        ->and($restored->key("\x80"))->toBe("p\x00:{\xff}:\x80");
});

test('reused and restored keyspaces keep each suffix independent', function (?string $tag, array $expected): void {
    $original = new RedisKeyspace("p\x00", $tag);
    $restored = unserialize(serialize($original), ['allowed_classes' => [RedisKeyspace::class]]);

    foreach ([$original, clone $original, $restored] as $keyspace) {
        foreach (['stream', '', "\x80{other}", 'stream'] as $index => $suffix) {
            expect($keyspace->key($suffix))->toBe($expected[$index]);
        }
    }
})->with([
    'untagged' => [null, ["p\x00:stream", "p\x00:", "p\x00:\x80{other}", "p\x00:stream"]],
    'tagged' => ["\xff", ["p\x00:{\xff}:stream", "p\x00:{\xff}:", "p\x00:{\xff}:\x80{other}", "p\x00:{\xff}:stream"]],
]);

test('restoring a keyspace rejects malformed or invalid persisted configuration', function (string $state): void {
    $serialized = sprintf('O:%d:"%s":%s', strlen(RedisKeyspace::class), RedisKeyspace::class, $state);

    expect(fn () => unserialize($serialized, ['allowed_classes' => [RedisKeyspace::class]]))
        ->toThrow(InvalidArgumentException::class);
})->with([
    'empty tag' => ['2:{s:6:"prefix";s:1:"p";s:7:"hashTag";s:0:"";}'],
    'preempted tag' => ['2:{s:6:"prefix";s:4:"p{x}";s:7:"hashTag";s:1:"y";}'],
    'missing hash tag' => ['1:{s:6:"prefix";s:1:"p";}'],
    'wrong tag type' => ['2:{s:6:"prefix";s:1:"p";s:7:"hashTag";i:42;}'],
    'unknown member' => ['3:{s:6:"prefix";s:1:"p";s:7:"hashTag";N;s:1:"x";N;}'],
]);
