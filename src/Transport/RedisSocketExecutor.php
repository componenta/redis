<?php

declare(strict_types=1);

namespace Componenta\Redis\Transport;

use Componenta\Redis\Exception\{RedisIndeterminateException, RedisNotExecutedException, RedisReadFailedException};
use Componenta\Redis\RedisHashSlot;
use Componenta\Redis\RedisOperationEffect;
use Componenta\Redis\RedisScript;
use Componenta\Redis\RedisScriptExecutorInterface;
use Componenta\Redis\Transport\Internal\{DnsName, RedisError, RespConnection};

/**
 * Primary-only bounded script executor. Reuses connections per process;
 * replay after proven non-execution requires an explicit script error contract.
 * never share a live instance across fork or concurrent/asynchronous calls.
 * Cluster redirects are accepted only to explicitly configured endpoints.
 */
final class RedisSocketExecutor implements RedisScriptExecutorInterface
{
    /** @var array<string, true> */
    private array $allowed = [];
    /** @var array<string, RespConnection> */
    private array $connections = [];
    /** @var array<int, string> */
    private array $slots = [];
    private bool $busy = false;
    /** @var array{string, string}|null Exact script bytes and their SHA-1. */
    private ?array $scriptDigestCache = null;
    private string $bootstrap;
    private readonly string $seed;
    private readonly int $pid;

    /** @param array<array-key, mixed> $clusterNodes Advertised host:port endpoints, including possible failover primaries. */
    public function __construct(
        string $seed = '127.0.0.1:6379',
        private readonly bool $cluster = false,
        array $clusterNodes = [],
        private readonly bool $tls = false,
        private readonly ?string $username = null,
        #[\SensitiveParameter] private readonly ?string $password = null,
        private readonly float $connectTimeout = 1.0,
        private readonly float $commandTimeout = 1.0,
        private readonly int $maxRedirects = 5,
        private readonly ?string $tlsCaFile = null,
        private readonly ?string $tlsClientCertificate = null,
        private readonly ?string $tlsClientKey = null,
    ) {
        if (!array_is_list($clusterNodes) || count($clusterNodes) > 256
            || (!$cluster && $clusterNodes !== [])
            || !is_finite($connectTimeout) || $connectTimeout <= 0 || $connectTimeout > 60
            || !is_finite($commandTimeout) || $commandTimeout <= 0 || $commandTimeout > 60
            || $maxRedirects < 0 || $maxRedirects > 16
            || ($username !== null && ($username === '' || $password === null))
            || ($password !== null && ($password === '' || strlen($password) > 4096))
            || ($username !== null && strlen($username) > 256)) {
            throw new \InvalidArgumentException('Invalid Redis transport configuration.');
        }
        if ((!$tls && ($tlsCaFile !== null || $tlsClientCertificate !== null || $tlsClientKey !== null))
            || ($tls && !extension_loaded('openssl'))
            || ($tlsClientKey !== null && $tlsClientCertificate === null)) {
            throw new \InvalidArgumentException('Invalid Redis TLS configuration.');
        }
        foreach ([$tlsCaFile, $tlsClientCertificate, $tlsClientKey] as $file) {
            if ($file !== null && (!is_file($file) || !is_readable($file))) {
                throw new \InvalidArgumentException('Redis TLS files must be readable local files.');
            }
        }
        $canonicalSeed = self::normalizeNode($seed);
        if ($canonicalSeed === null) {
            throw new \InvalidArgumentException('Invalid Redis endpoint.');
        }
        $this->seed = $canonicalSeed;
        $this->allowed[$canonicalSeed] = true;
        foreach ($clusterNodes as $node) {
            $canonical = is_string($node) ? self::normalizeNode($node) : null;
            if ($canonical === null) {
                throw new \InvalidArgumentException('Invalid Redis endpoint.');
            }
            $this->allowed[$canonical] = true;
        }
        $this->bootstrap = $canonicalSeed;
        $pid = getmypid();
        if ($pid === false) {
            throw new RedisNotExecutedException('Cannot determine Redis executor process identity.');
        }
        $this->pid = $pid;
    }

    /** Convert a Redis endpoint to an exact allowlist/socket identity. */
    private static function normalizeNode(string $node): ?string
    {
        $separator = strrpos($node, ':');
        if ($separator === false) {
            return null;
        }
        $host = substr($node, 0, $separator);
        $port = substr($node, $separator + 1);
        if (preg_match('/\A[1-9][0-9]{0,4}\z/', $port) !== 1 || (int) $port > 65535) {
            return null;
        }

        // Redis emits an unbracketed IPv6 endpoint followed by a colon and
        // port. PHP socket URIs require brackets. Normalize literal addresses
        // by their 128-bit representation without DNS resolution or aliasing
        // IPv4 addresses to IPv4-mapped IPv6 addresses.
        if (str_starts_with($host, '[') && str_ends_with($host, ']')) {
            $host = substr($host, 1, -1);
            if (!str_contains($host, ':')) {
                return null;
            }
        }
        if (str_contains($host, ':')) {
            if (preg_match('/\A[0-9A-Fa-f:.]{2,45}\z/', $host) !== 1) {
                return null;
            }
            $packed = inet_pton($host);
            if ($packed === false || strlen($packed) !== 16) {
                return null;
            }
            $canonical = inet_ntop($packed);
            return $canonical === false ? null : '[' . $canonical . ']:' . $port;
        }

        // Reject non-host bytes before inet_pton: PHP throws ValueError
        // for NUL input instead of returning false.
        if (preg_match('/\A[A-Za-z0-9.-]{1,254}\z/', $host) !== 1) {
            return null;
        }
        if (inet_pton($host) !== false || DnsName::isUnambiguous($host)) {
            return $host . ':' . $port;
        }
        return null;
    }

    /**
     * @param array<array-key, mixed> $keys
     * @param array<array-key, mixed> $arguments
     * @return list<mixed>
     */
    public function executeScript(
        RedisScript $script,
        #[\SensitiveParameter] array $keys,
        #[\SensitiveParameter] array $arguments,
        RedisOperationEffect $effect,
    ): array
    {
        if (getmypid() !== $this->pid) {
            throw new RedisNotExecutedException('Create a new Redis executor after fork.');
        }
        if ($this->busy) {
            throw new RedisNotExecutedException('Redis executor is already executing an operation.');
        }
        // Reject excessive cardinality before walking or copying either
        // caller-provided list. Valid lists are still copied to detach any
        // referenced elements before entering the socket/redirect path.
        if (count($keys) > 128 || count($arguments) > 1024) {
            throw new \InvalidArgumentException('Invalid Redis script arguments.');
        }
        $keys = self::strings($keys);
        if ($keys === []) {
            throw new \InvalidArgumentException('Invalid Redis script arguments.');
        }
        $arguments = self::strings($arguments);
        $slot = 0;
        if ($this->cluster) {
            $slot = RedisHashSlot::common(...$keys);
            if ($slot === null) {
                throw new \InvalidArgumentException('Atomic Redis Cluster operation requires a single hash slot.');
            }
        }
        $this->busy = true;
        try {
            return $this->run($script, $keys, $arguments, $effect, $slot);
        } finally {
            $this->busy = false;
        }
    }

    /**
     * @param non-empty-list<string> $keys
     * @param list<string> $arguments
     * @return list<mixed>
     */
    private function run(RedisScript $script, array $keys, array $arguments, RedisOperationEffect $effect, int $slot): array
    {
        $node = $this->cluster ? ($this->slots[$slot] ?? $this->bootstrap) : $this->seed;
        $redirects = 0;
        $asking = false;
        $sha = $script->reservesTransportErrors;
        $digest = $sha ? $this->scriptDigest($script->source) : '';
        $mutating = $effect === RedisOperationEffect::MayMutate;
        while (true) {
            // Connection/authentication/ASKING have not submitted the mutation.
            try {
                $connection = $this->connection($node);
                if ($asking && $connection->request(['ASKING']) !== 'OK') {
                    throw new \RuntimeException('Redis ASKING failed.');
                }
            } catch (\Throwable $error) {
                $this->discard($node);
                throw new RedisNotExecutedException('Cannot prepare Redis operation.', previous: $error);
            }

            try {
                $reply = $connection->request([$sha ? 'EVALSHA' : 'EVAL', $sha ? $digest : $script->source,
                    (string) count($keys), ...$keys, ...$arguments]);
            } catch (\Throwable $error) {
                $this->discard($node);
                throw $mutating
                    ? new RedisIndeterminateException('Redis operation may have committed; no automatic retry.', previous: $error)
                    : new RedisReadFailedException('Redis inspection failed.', previous: $error);
            }

            if (is_array($reply) && array_is_list($reply)) {
                return $reply;
            }
            $code = null;
            if ($reply instanceof RedisError) {
                $token = explode(' ', $reply->message, 2)[0];
                $code = preg_match('/\A[A-Z][A-Z0-9_]{0,31}\z/', $token) === 1 ? $token : null;
            }
            if ($reply instanceof RedisError && $script->reservesTransportErrors) {
                $message = $reply->message;
                // The caller guarantees reserved top-level errors cannot originate
                // in the script. NOSCRIPT is then a proven pre-execution rejection.
                if ($sha && str_starts_with($message, 'NOSCRIPT ')) {
                    $sha = false;
                    continue;
                }
                if (preg_match('/\A(MOVED|ASK) (0|[1-9][0-9]{0,4}) (\S+)\z/', $message, $parts) === 1) {
                    $target = $parts[3];
                    if (strrpos($target, ':') === 0) {
                        // Only ":port" means the current host. A literal
                        // IPv6 address may itself begin with two colons.
                        $hostEnd = strrpos($node, ':');
                        if ($hostEnd === false) {
                            throw new RedisNotExecutedException('Invalid Redis Cluster redirect.');
                        }
                        $target = substr($node, 0, $hostEnd) . $target;
                    }
                    $target = self::normalizeNode($target);
                    // Only a well-formed redirect consistent with every
                    // declared key can establish a pre-execution rejection.
                    // Standalone operations compute slots only on this error
                    // path, never during ordinary request processing.
                    $expectedSlot = $this->cluster ? $slot : RedisHashSlot::common(...$keys);
                    if ($target !== null && $expectedSlot !== null && (int) $parts[2] === $expectedSlot) {
                        if (!$this->cluster) {
                            $this->discard($node);
                            throw new RedisNotExecutedException('Redis Cluster redirect requires cluster mode.', $code);
                        }
                        if (!isset($this->allowed[$target]) || $redirects >= $this->maxRedirects) {
                            throw new RedisNotExecutedException('Redis Cluster redirect rejected.', $code);
                        }
                        ++$redirects;
                        $node = $target;
                        $asking = $parts[1] === 'ASK';
                        $sha = true;
                        if (!$asking) {
                            $this->slots[$slot] = $node;
                        }
                        continue;
                    }
                    // Malformed or slot-inconsistent metadata cannot
                    // certify a no-commit outcome in either mode.
                }
                if (str_starts_with($message, 'CROSSSLOT ')) {
                    throw new RedisNotExecutedException('Redis rejected a cross-slot operation.', $code);
                }
                if (str_starts_with($message, 'OOM ')) {
                    throw new RedisNotExecutedException('Redis memory capacity exhausted.', $code);
                }
                // These complete top-level server rejections precede execution
                // of our trusted script. Never retry them automatically.
                $code = explode(' ', $message, 2)[0];
                if (in_array($code, ['READONLY', 'MASTERDOWN', 'CLUSTERDOWN', 'TRYAGAIN',
                    'LOADING', 'BUSY', 'NOREPLICAS', 'MISCONF', 'NOAUTH', 'NOPERM', 'DENIED'], true)) {
                    if (in_array($code, ['READONLY', 'MASTERDOWN', 'CLUSTERDOWN', 'NOAUTH', 'DENIED'], true)) {
                        $this->discard($node);
                    }
                    throw new RedisNotExecutedException('Redis rejected the operation before execution.', $code);
                }
                // Do not infer no-commit from an arbitrary script error.
            }
            $this->discard($node);
            throw $mutating
                ? new RedisIndeterminateException('Unexpected Redis operation response; no automatic retry.', $code)
                : new RedisReadFailedException('Unexpected Redis inspection response.', $code);
        }
    }

    private function scriptDigest(string $script): string
    {
        if ($this->scriptDigestCache !== null && $this->scriptDigestCache[0] === $script) {
            return $this->scriptDigestCache[1];
        }
        $digest = sha1($script);
        // Keep only one exact source/digest pair. Do not retain arbitrary
        // large caller-provided scripts in a long-lived executor.
        if (strlen($script) <= 65536) {
            $this->scriptDigestCache = [$script, $digest];
        }
        return $digest;
    }

    /** @param array<array-key, mixed> $values
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        if (!array_is_list($values)) {
            throw new \InvalidArgumentException('Expected an ordered Redis argument list.');
        }
        $result = [];
        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new \InvalidArgumentException('Redis arguments must be strings.');
            }
            $result[] = $value;
        }
        return $result;
    }

    private function connection(string $node): RespConnection
    {
        if (isset($this->connections[$node])) {
            return $this->connections[$node];
        }
        $tlsOptions = [];
        if ($this->tlsCaFile !== null) {
            $tlsOptions['cafile'] = $this->tlsCaFile;
        }
        if ($this->tlsClientCertificate !== null) {
            $tlsOptions['local_cert'] = $this->tlsClientCertificate;
        }
        if ($this->tlsClientKey !== null) {
            $tlsOptions['local_pk'] = $this->tlsClientKey;
        }
        $connection = new RespConnection(($this->tls ? 'tls://' : 'tcp://') . $node, $this->connectTimeout, $this->commandTimeout, $tlsOptions);
        if ($this->password !== null) {
            $auth = $this->username === null ? ['AUTH', $this->password] : ['AUTH', $this->username, $this->password];
            if ($connection->request($auth) !== 'OK') {
                $connection->close();
                throw new \RuntimeException('Redis authentication failed.');
            }
        }
        return $this->connections[$node] = $connection;
    }

    private function discard(string $node): void
    {
        if (isset($this->connections[$node])) {
            $this->connections[$node]->close();
            unset($this->connections[$node]);
        }
        if ($this->cluster) {
            // Recover on a subsequent independent operation, never replay a
            // mutation that might have executed on the failed connection.
            foreach ($this->slots as $slot => $owner) {
                if ($owner === $node) {
                    unset($this->slots[$slot]);
                }
            }
            if ($this->bootstrap === $node) {
                $nodes = array_keys($this->allowed);
                $position = array_search($node, $nodes, true);
                $this->bootstrap = $nodes[((int) $position + 1) % count($nodes)];
            }
        }
    }

    public function close(): void
    {
        if (getmypid() !== $this->pid) {
            throw new \LogicException('Cannot use an inherited Redis executor.');
        }
        if ($this->busy) {
            throw new \LogicException('Cannot close an active Redis executor.');
        }
        foreach (array_keys($this->connections) as $node) {
            $this->discard($node);
        }
        $this->slots = [];
        $this->bootstrap = $this->seed;
    }

    /** @return array<array-key, mixed> */
    public function __serialize(): array
    {
        throw new \LogicException('Live Redis executor cannot be serialized.');
    }

    /** @param array<array-key, mixed> $data */
    public function __unserialize(array $data): void
    {
        throw new \LogicException('Live Redis executor cannot be deserialized.');
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['seed' => $this->seed, 'cluster' => $this->cluster, 'tls' => $this->tls,
            'connectTimeout' => $this->connectTimeout, 'commandTimeout' => $this->commandTimeout,
            'maxRedirects' => $this->maxRedirects, 'credentialsConfigured' => $this->password !== null,
            'customCaConfigured' => $this->tlsCaFile !== null,
            'clientCertificateConfigured' => $this->tlsClientCertificate !== null];
    }

    private function __clone(): void {}
}
