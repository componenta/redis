<?php

declare(strict_types=1);

use Componenta\Redis\RedisKeyspace;

// Run this identical workload in separate processes against either source file.
$source = $argv[1] ?? dirname(__DIR__) . '/src/RedisKeyspace.php';
$iterations = isset($argv[2]) ? filter_var($argv[2], FILTER_VALIDATE_INT) : 200_000;
$samples = isset($argv[3]) ? filter_var($argv[3], FILTER_VALIDATE_INT) : 9;
if (!is_file($source) || $iterations === false || $iterations < 1
    || $samples === false || $samples < 3) {
    fwrite(STDERR, "Usage: php benchmarks/keyspace.php [source.php] [iterations>=1] [samples>=3]\n");
    exit(1);
}
require $source;

/** @param callable(int): int $operation */
function measure(callable $operation, int $iterations, int $samples, int $expectedBytes): array
{
    $operation(min($iterations, 10_000));
    $times = [];
    for ($sample = 0; $sample < $samples; ++$sample) {
        $start = hrtime(true);
        $bytes = $operation($iterations);
        $times[] = (hrtime(true) - $start) / $iterations;
        if ($bytes !== $expectedBytes * $iterations) {
            throw new RuntimeException('Unexpected benchmark output length.');
        }
    }
    $ordered = $times;
    sort($ordered);
    $middle = intdiv($samples, 2);
    $median = $samples % 2 === 0
        ? ($ordered[$middle - 1] + $ordered[$middle]) / 2
        : $ordered[$middle];

    return ['median_ns' => $median, 'min_ns' => $ordered[0],
        'max_ns' => $ordered[$samples - 1], 'samples_ns' => $times];
}

$results = [];
foreach ([
    'untagged' => ['componenta:lock:v1:orders', null, '6f72646572', 'componenta:lock:v1:orders:6f72646572'],
    'tagged' => ['componenta:rl:v1', 'auth', 'abcd', 'componenta:rl:v1:{auth}:abcd'],
] as $name => [$prefix, $tag, $suffix, $expected]) {
    $keyspace = new RedisKeyspace($prefix, $tag);
    if ($keyspace->key($suffix) !== $expected) {
        throw new RuntimeException('Unexpected benchmark key bytes.');
    }

    $results[$name . '_reused'] = measure(
        static function (int $count) use ($keyspace, $suffix): int {
            $bytes = 0;
            for ($i = 0; $i < $count; ++$i) {
                $bytes += strlen($keyspace->key($suffix));
            }
            return $bytes;
        },
        $iterations, $samples, strlen($expected),
    );
    $results[$name . '_constructed'] = measure(
        static function (int $count) use ($prefix, $tag, $suffix): int {
            $bytes = 0;
            for ($i = 0; $i < $count; ++$i) {
                $bytes += strlen((new RedisKeyspace($prefix, $tag))->key($suffix));
            }
            return $bytes;
        },
        $iterations, $samples, strlen($expected),
    );

    // Keep objects alive to measure retained allocation, separately from timing.
    $objects = [];
    $before = memory_get_usage();
    for ($i = 0; $i < 10_000; ++$i) {
        $objects[] = new RedisKeyspace($prefix, $tag);
    }
    $results[$name . '_retained_bytes_per_object'] = (memory_get_usage() - $before) / count($objects);
    unset($objects);
}

echo json_encode([
    'php' => PHP_VERSION,
    'source_sha256' => hash_file('sha256', $source),
    'opcache_cli' => ini_get('opcache.enable_cli'),
    'jit' => ini_get('opcache.jit'),
    'iterations' => $iterations,
    'samples' => $samples,
    'results' => $results,
], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), "\n";
