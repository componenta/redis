<?php

declare(strict_types=1);

namespace Componenta\Redis;

/** Redis Cluster CRC16/XMODEM slot calculation. */
final class RedisHashSlot
{
    /** @return int<0, 16383> */
    public static function of(string $key): int
    {
        $start = strpos($key, '{');
        if ($start !== false) {
            $end = strpos($key, '}', $start + 1);
            if ($end !== false && $end > $start + 1) {
                $key = substr($key, $start + 1, $end - $start - 1);
            }
        }

        $crc = 0;
        for ($i = 0, $length = strlen($key); $i < $length; ++$i) {
            $byte = ($crc >> 8) ^ ord($key[$i]);
            $byte ^= $byte >> 4;
            $crc = (($crc << 8) ^ ($byte << 12) ^ ($byte << 5) ^ $byte) & 0xffff;
        }

        return $crc & 0x3fff;
    }
}
