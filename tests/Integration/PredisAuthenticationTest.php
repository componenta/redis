<?php

declare(strict_types=1);

use Componenta\Redis\Exception\RedisNotExecutedException;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\Transport\PredisExecutor;

require_once __DIR__ . '/Support/PredisFixture.php';

test('Predis initializes the configured authentication and logical database before application commands', function (): void {
    $parameters = componentaPredisParameters();
    $admin = new PredisExecutor($parameters);
    $name = 'componenta-redis-fixture-' . bin2hex(random_bytes(8));
    $password = bin2hex(random_bytes(24));
    $key = $name . ':value';
    $client = null;
    $database = null;

    try {
        expect($admin->execute('ACL', [
            'SETUSER', $name, 'on', '>' . $password,
            '~' . $name . ':*', '+hello', '+client|setname', '+select', '+set', '+get',
        ], RedisOperationEffect::MayMutate))->toBe('OK');

        $client = new PredisExecutor([
            'username' => $name, 'password' => $password, 'database' => 2, 'client_info' => false,
        ] + $parameters);
        $database = new PredisExecutor(['database' => 2] + $parameters);

        expect($client->execute('SET', [$key, 'value'], RedisOperationEffect::MayMutate, [$key]))->toBe('OK')
            ->and($client->execute('GET', [$key], RedisOperationEffect::ReadOnly, [$key]))->toBe('value')
            ->and($admin->execute('GET', [$key], RedisOperationEffect::ReadOnly, [$key]))->toBeNull()
            ->and($database->execute('GET', [$key], RedisOperationEffect::ReadOnly, [$key]))->toBe('value');

        expect(fn () => new PredisExecutor([
            'username' => $name, 'password' => 'incorrect-fixture-password', 'client_info' => false,
        ] + $parameters))->toThrow(RedisNotExecutedException::class);
    } finally {
        $client?->close();
        try {
            if ($database !== null) {
                try {
                    $database->execute('DEL', [$key], RedisOperationEffect::MayMutate, [$key]);
                } finally {
                    $database->close();
                }
            }
        } finally {
            try {
                $admin->execute('ACL', ['DELUSER', $name], RedisOperationEffect::MayMutate);
            } finally {
                $admin->close();
            }
        }
    }
})->group('redis-integration', 'predis-integration');
