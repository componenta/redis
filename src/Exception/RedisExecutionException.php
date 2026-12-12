<?php

declare(strict_types=1);

namespace Componenta\Redis\Exception;

abstract class RedisExecutionException extends \RuntimeException
{
    /** The optional server error code is not proof of non-execution. */
    public function __construct(
        string $message,
        public readonly ?string $serverErrorCode = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
