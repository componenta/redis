<?php

declare(strict_types=1);

namespace Componenta\Redis;

use function strpos;
use function substr;

/** Redis Cluster CRC16/XMODEM slot calculation. */
final class RedisHashSlot
{
    /** @return int<0, 16383> */
    public static function of(string $key): int
    {
        return self::crc(self::material($key));
    }

    /** @return int<0, 16383>|null Null if no keys or if their slots differ. */
    public static function common(string ...$keys): ?int
    {
        $material = null;
        $slot = null;

        foreach ($keys as $key) {
            $next = self::material($key);
            if ($material === null) {
                $material = $next;
                $slot = self::crc($next);
            } elseif ($next !== $material && self::crc($next) !== $slot) {
                return null;
            }
        }

        return $slot;
    }

    private static function material(string $key): string
    {
        $start = strpos($key, '{');
        if ($start !== false) {
            $end = strpos($key, '}', $start + 1);
            if ($end !== false && $end > $start + 1) {
                return substr($key, $start + 1, $end - $start - 1);
            }
        }

        return $key;
    }

    /** @return int<0, 16383> */
    private static function crc(string $key): int
    {
        $crc = 0;
        for ($i = 0, $length = strlen($key); $i < $length; ++$i) {
            $byte = ($crc >> 8) ^ ord($key[$i]);
            $byte ^= $byte >> 4;
            $crc = (($crc << 8) ^ ($byte << 12) ^ ($byte << 5) ^ $byte) & 0xffff;
        }

        return $crc & 0x3fff;
    }
}
