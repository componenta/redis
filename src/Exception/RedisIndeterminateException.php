<?php

declare(strict_types=1);

namespace Componenta\Redis\Exception;

/** A requested mutation may have executed fully or partially; do not replay automatically. */
final class RedisIndeterminateException extends RedisExecutionException {}
