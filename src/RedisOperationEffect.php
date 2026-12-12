<?php

declare(strict_types=1);

namespace Componenta\Redis;

/** The caller must classify effects conservatively; command names are not an oracle. */
enum RedisOperationEffect
{
    case ReadOnly;
    case MayMutate;
}
