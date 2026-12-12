<?php

declare(strict_types=1);

namespace Componenta\Redis\Transport;

use Componenta\Redis\Exception\RedisExecutionException;
use Componenta\Redis\Exception\RedisIndeterminateException;
use Componenta\Redis\Exception\RedisNotExecutedException;
use Componenta\Redis\Exception\RedisReadFailedException;
use Componenta\Redis\RedisExecutorInterface;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\Transport\Internal\PredisResp2Connection;
use InvalidArgumentException;
use LogicException;
use Predis\Client;
use Predis\Command\RawCommand;
use Predis\Connection\Factory;
use Predis\Response\ErrorInterface;
use Predis\Response\ServerException;
use Predis\Response\Status;
use RuntimeException;
use Throwable;

/** Owns one synchronous RESP2 connection, without client-level retry or redirection. */
final class PredisExecutor implements RedisExecutorInterface
{
    private readonly PredisResp2Connection $connection;
    private readonly int $pid;
    private bool $busy = false;
    private bool $failed = false;

    /** @param array<string, mixed> $parameters Trusted single-node Predis parameters. */
    public function __construct(#[\SensitiveParameter] array $parameters)
    {
        if (!class_exists(Client::class)
            || !self::supportsVersion(Client::VERSION)) {
            throw new RedisNotExecutedException('The Predis transport requires Predis 3.8 or a compatible later 3.x release.');
        }

        $pid = getmypid();
        if ($pid === false) {
            throw new RedisNotExecutedException('Cannot identify the current process.');
        }

        $this->pid = $pid;
        $parameters = self::validateParameters($parameters);

        $connection = null;
        try {
            $factory = new Factory();
            $factory->define($parameters['scheme'], PredisResp2Connection::class);
            $connection = $factory->create($parameters);
            if (!$connection instanceof PredisResp2Connection) {
                throw new RuntimeException('Unexpected Predis connection type.');
            }

            $connection->connect();
            if (!$connection->isConnected() || getmypid() !== $this->pid) {
                throw new RuntimeException('Redis connection could not be established.');
            }
            $this->connection = $connection;
        } catch (Throwable $error) {
            if ($connection instanceof PredisResp2Connection) {
                try {
                    $connection->disconnect();
                } catch (Throwable) {
                    // Preserve the original connection failure.
                }
            }

            throw new RedisNotExecutedException('Cannot establish the dedicated Predis connection.', previous: $error);
        }
    }

    /** @inheritDoc */
    public function execute(
        string $command,
        #[\SensitiveParameter] array $arguments,
        RedisOperationEffect $effect,
        #[\SensitiveParameter] array $keys = [],
    ): string|int|array|null {
        self::validateRequest($command, $arguments, $keys);
        if (getmypid() !== $this->pid || $this->busy || $this->failed || !$this->connected()) {
            throw new RedisNotExecutedException('Redis connection is inherited, busy or unusable.');
        }

        $request = new RawCommand($command, $arguments);
        $this->busy = true;
        try {
            try {
                // Execute directly against the single node, not Client::executeCommand.
                $reply = $this->connection->executeCommand($request);
                if (getmypid() !== $this->pid || !$this->connected()) {
                    throw new RuntimeException('Redis connection or process changed during execution.');
                }
            } catch (Throwable $error) {
                $this->invalidate();

                throw self::failure($effect, previous: $error);
            }

            // A complete Redis error reply does not damage the protocol stream.
            // It is still not evidence that a potentially mutating script rolled back.
            try {
                return self::normalize($reply, $effect);
            } catch (RedisExecutionException $error) {
                throw $error;
            } catch (Throwable $error) {
                $this->invalidate();

                throw self::failure($effect, previous: $error);
            }
        } finally {
            $this->busy = false;
        }
    }

    private static function supportsVersion(string $version): bool
    {
        return version_compare($version, '3.8.0', '>=') && version_compare($version, '4.0.0', '<');
    }

    /** @phpstan-impure The underlying connection may change during I/O. */
    private function connected(): bool
    {
        return $this->connection->isConnected();
    }

    public function close(): void
    {
        if (getmypid() !== $this->pid || $this->busy) {
            throw new RedisNotExecutedException('Cannot close an inherited or busy Redis executor.');
        }

        $this->failed = true;
        $this->connection->disconnect();
    }

    private function invalidate(): void
    {
        $this->failed = true;
        try {
            if (getmypid() === $this->pid) {
                $this->connection->disconnect();
            }
        } catch (Throwable) {
            // Do not replace the primary dispatch error with a cleanup error.
        }
    }

    private static function failure(
        RedisOperationEffect $effect,
        ?string $serverErrorCode = null,
        ?Throwable $previous = null,
    ): RedisExecutionException {
        return $effect === RedisOperationEffect::MayMutate
            ? new RedisIndeterminateException('Redis mutation outcome is unknown.', $serverErrorCode, $previous)
            : new RedisReadFailedException('Redis read failed.', $serverErrorCode, $previous);
    }

    /** @return string|int|list<mixed>|null */
    private static function normalize(mixed $reply, RedisOperationEffect $effect): string|int|array|null
    {
        if ($reply instanceof ErrorInterface) {
            $type = $reply->getErrorType();
            $code = preg_match('/\A[A-Z][A-Z0-9_]{0,31}\z/', $type) === 1 ? $type : null;
            throw self::failure($effect, $code, new ServerException($reply->getMessage()));
        }

        if ($reply instanceof Status) {
            return (string) $reply;
        }

        if (is_int($reply) || is_string($reply) || $reply === null) {
            return $reply;
        }

        if (!is_array($reply) || !array_is_list($reply)) {
            throw new RuntimeException('Unsupported Redis response type.');
        }

        foreach ($reply as $index => $value) {
            $reply[$index] = self::normalize($value, $effect);
        }

        return $reply;
    }

    /**
     * @param array<array-key, mixed> $arguments
     * @param array<array-key, mixed> $keys
     */
    private static function validateRequest(string $command, array $arguments, array $keys): void
    {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9_.-]*\z/', $command) !== 1) {
            throw new InvalidArgumentException('Invalid Redis command name.');
        }

        // Connection state, streaming and multi-command modes are not a raw
        // request/reply operation on this dedicated executor.
        if (in_array(strtoupper($command), [
            'AUTH', 'HELLO', 'SELECT', 'RESET', 'QUIT', 'CLIENT', 'MULTI', 'EXEC',
            'DISCARD', 'WATCH', 'UNWATCH', 'SUBSCRIBE', 'PSUBSCRIBE', 'SSUBSCRIBE',
            'UNSUBSCRIBE', 'PUNSUBSCRIBE', 'SUNSUBSCRIBE', 'MONITOR', 'ASKING',
            'READONLY', 'READWRITE', 'SYNC', 'PSYNC', 'REPLCONF', 'SHUTDOWN',
        ], true)) {
            throw new InvalidArgumentException('Redis connection-state commands are not supported by this executor.');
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

        if (in_array(strtoupper($command), ['EVAL', 'EVALSHA', 'EVAL_RO', 'EVALSHA_RO'], true)
            && (count($arguments) < 2 || $arguments[1] !== (string) count($keys)
                || array_slice($arguments, 2, count($keys)) !== $keys)) {
            throw new InvalidArgumentException('Script key count and routing keys must agree.');
        }
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>&array{scheme: string}
     */
    private static function validateParameters(array $parameters): array
    {
        $parameters += ['scheme' => 'tcp', 'protocol' => 2, 'timeout' => 1.0, 'read_write_timeout' => 1.0];

        $scheme = $parameters['scheme'];
        if (!is_string($scheme) || !in_array($scheme, ['tcp', 'redis', 'unix', 'tls', 'rediss'], true)
            || $parameters['protocol'] !== 2
            || ($parameters['persistent'] ?? false) !== false
            || ($parameters['async_connect'] ?? false) !== false
            || array_key_exists('retry', $parameters)) {
            throw new InvalidArgumentException('Use one synchronous, nonpersistent RESP2 connection without retry configuration.');
        }

        foreach (['timeout', 'read_write_timeout'] as $name) {
            $timeout = $parameters[$name];
            if ((!is_int($timeout) && !is_float($timeout)) || !is_finite($timeout)
                || $timeout < 0.001 || $timeout > 2_147_482.0) {
                throw new InvalidArgumentException('Redis timeouts must be finite and between 0.001 and 2147482 seconds.');
            }
        }

        if ($scheme === 'tls' || $scheme === 'rediss') {
            $ssl = $parameters['ssl'] ?? [];
            if (!is_array($ssl) || ($ssl['verify_peer'] ?? true) !== true
                || ($ssl['verify_peer_name'] ?? true) !== true || ($ssl['allow_self_signed'] ?? false) !== false) {
                throw new InvalidArgumentException('Redis TLS must verify the server certificate and peer name.');
            }

            $parameters['ssl'] = array_replace($ssl, [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ]);
        }

        $parameters['scheme'] = $scheme;

        return $parameters;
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
