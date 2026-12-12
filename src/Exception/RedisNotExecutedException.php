<?php

declare(strict_types=1);

namespace Componenta\Redis\Exception;

/** The transport has positive evidence that the requested operation did not execute. */
final class RedisNotExecutedException extends RedisExecutionException {}
