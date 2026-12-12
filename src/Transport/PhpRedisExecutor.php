<?php

declare(strict_types=1);

namespace Componenta\Redis\Transport;

use Componenta\Redis\Exception\RedisIndeterminateException;
use Componenta\Redis\Exception\RedisNotExecutedException;
use Componenta\Redis\Exception\RedisReadFailedException;
use Componenta\Redis\RedisExecutorInterface;
use Componenta\Redis\RedisOperationEffect;
use InvalidArgumentException;
use LogicException;
use Redis;
use Throwable;

/**
 * Dedicated phpredis transport for trusted EVAL scripts with integer replies.
 * No retries, redirects, ownership transfer, or connection reconfiguration.
 */
final class PhpRedisExecutor implements RedisExecutorInterface
{
    // Match the native signed 32-bit millisecond poll bounds.
    private const float MIN_TIMEOUT_SECONDS = 0.001;
    private const float MAX_TIMEOUT_SECONDS = 2_147_482.0;

    private readonly int $pid;
    private bool $busy = false;
    private bool $failed = false;

    public function __construct(private readonly Redis $client)
    {
        $version = phpversion('redis');
        if ($version === false || version_compare($version, '6.1', '<') || version_compare($version, '7.0', '>=')) {
            throw new RedisNotExecutedException('Use a supported phpredis 6.x release (6.1 or later).');
        }

        $pid = getmypid();
        if ($pid === false) {
            throw new RedisNotExecutedException('Cannot identify the current process.');
        }

        $this->pid = $pid;
        $this->validateClient();
    }

    /** @inheritDoc */
    public function execute(
        string $command,
        #[\SensitiveParameter] array $arguments,
        RedisOperationEffect $effect,
        #[\SensitiveParameter] array $keys = [],
    ): int {
        self::validateRequest($command, $arguments, $keys);
        $this->assertAvailable();
        $this->busy = true;

        try {
            $this->validateClient();

            try {
                $receivedBefore = $this->receivedBytes();
            } catch (Throwable $error) {
                throw new RedisNotExecutedException('Cannot establish Redis response framing baseline.', previous: $error);
            }

            try {
                // rawCommand bypasses prefix and serializer transformations.
                $reply = $this->client->rawCommand('EVAL', ...$arguments);
                if (getmypid() !== $this->pid || !is_int($reply)) {
                    throw new \RuntimeException('Expected an integer Redis script response.');
                }

                // Preserve the original Lock transport's complete integer-line check.
                $receivedAfter = $this->receivedBytes();
                if ($receivedAfter < $receivedBefore || $receivedAfter - $receivedBefore !== strlen((string) $reply) + 3) {
                    throw new \RuntimeException('Incomplete Redis integer response.');
                }

                return $reply;
            } catch (Throwable $error) {
                $this->failed = true;

                throw $effect === RedisOperationEffect::MayMutate
                    ? new RedisIndeterminateException('Redis mutation outcome is unknown; discard the connection.', previous: $error)
                    : new RedisReadFailedException('Redis read failed; discard the connection.', previous: $error);
            }
        } finally {
            $this->busy = false;
        }
    }

    /** @param array<array-key, mixed> $arguments
     *  @param array<array-key, mixed> $keys
     */
    private static function validateRequest(string $command, array $arguments, array $keys): void
    {
        if (strcasecmp($command, 'EVAL') !== 0) {
            throw new InvalidArgumentException('This transport supports only EVAL with integer replies.');
        }

        foreach ([$arguments, $keys] as $list) {
            if (!array_is_list($list)) {
                throw new InvalidArgumentException('Redis keys and arguments must be ordered lists.');
            }

            foreach ($list as $value) {
                if (!is_string($value)) {
                    throw new InvalidArgumentException('Redis keys and arguments must contain only strings.');
                }
            }
        }

        if (count($arguments) < 2 || $arguments[1] !== (string) count($keys)
            || array_slice($arguments, 2, count($keys)) !== $keys) {
            throw new InvalidArgumentException('EVAL requires matching key count and routing keys.');
        }
    }

    private function receivedBytes(): int
    {
        return self::validateReceivedBytes($this->client->getTransferredBytes());
    }

    /** @param array<array-key, mixed> $counters */
    private static function validateReceivedBytes(array $counters): int
    {
        $received = $counters[1] ?? null;
        if (!is_int($received) || $received < 0) {
            throw new \RuntimeException('Invalid Redis received-byte counter.');
        }

        return $received;
    }

    private function assertAvailable(): void
    {
        if (getmypid() !== $this->pid || $this->busy || $this->failed) {
            throw new RedisNotExecutedException('Redis connection is inherited, busy or unusable.');
        }
    }

    private function validateClient(): void
    {
        try {
            // Timeout getters may open a disconnected socket. Check connection
            // state, mode and retry configuration first.
            if (!$this->client->isConnected() || $this->client->getMode() !== Redis::ATOMIC
                || $this->client->getOption(Redis::OPT_MAX_RETRIES) !== 0) {
                throw new RedisNotExecutedException('Use a connected, atomic phpredis client with zero retries.');
            }

            if (!self::validTimeout($this->client->getTimeout()) || !self::validTimeout($this->client->getReadTimeout())) {
                throw new RedisNotExecutedException('Redis timeouts must be finite and between 0.001 and 2147482 seconds.');
            }

            if (getmypid() !== $this->pid || !$this->client->isConnected()) {
                throw new RedisNotExecutedException('Redis connection or process changed during validation.');
            }
        } catch (RedisNotExecutedException $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new RedisNotExecutedException('Cannot validate phpredis connection.', previous: $error);
        }
    }

    private static function validTimeout(float|false $seconds): bool
    {
        return $seconds !== false && is_finite($seconds)
            && $seconds >= self::MIN_TIMEOUT_SECONDS && $seconds <= self::MAX_TIMEOUT_SECONDS;
    }

    public function __clone(): void
    {
        throw new LogicException('A Redis executor cannot be cloned.');
    }

    /** @return array<never, never> */
    public function __serialize(): array
    {
        throw new LogicException('A Redis executor cannot be serialized.');
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new LogicException('A Redis executor cannot be unserialized.');
    }
}
