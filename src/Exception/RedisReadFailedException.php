<?php

declare(strict_types=1);

namespace Componenta\Redis\Exception;

/** No successful reply to an operation classified as read-only was established. */
final class RedisReadFailedException extends RedisExecutionException {}
