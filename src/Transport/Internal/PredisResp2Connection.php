<?php

declare(strict_types=1);

namespace Componenta\Redis\Transport\Internal;

use Predis\Connection\CompositeStreamConnection;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** @internal Retains Predis's RESP2 codec, requiring complete transport frames. */
final class PredisResp2Connection extends CompositeStreamConnection
{
    public function readLine(): string
    {
        $line = $this->stream()->read(-1);
        if (strlen($line) < 3 || !str_ends_with($line, "\r\n")) {
            throw new RuntimeException('Incomplete Redis response line.');
        }

        $header = substr($line, 0, -2);
        $type = $header[0];
        if ($type === ':' || $type === '$' || $type === '*') {
            $number = substr($header, 1);
            $value = (int) $number;
            if ((string) $value !== $number
                || ($type !== ':' && $value < -1)
                || ($type === '$' && $value > PHP_INT_MAX - 2)) {
                throw new RuntimeException('Invalid Redis response number.');
            }
        }

        return $header;
    }

    /** @param mixed $length */
    public function readBuffer($length): string
    {
        if (!is_int($length) || $length < 2) {
            throw new RuntimeException('Invalid Redis bulk frame length.');
        }

        $stream = $this->stream();
        $buffer = '';
        $remaining = $length;
        while ($remaining > 0) {
            $chunk = $stream->read(min(4096, $remaining));
            if ($chunk === '' || strlen($chunk) > $remaining) {
                throw new RuntimeException('Incomplete Redis bulk response.');
            }

            $buffer .= $chunk;
            $remaining -= strlen($chunk);
        }

        if (!str_ends_with($buffer, "\r\n")) {
            throw new RuntimeException('Invalid Redis bulk terminator.');
        }

        return $buffer;
    }

    private function stream(): StreamInterface
    {
        if (!$this->isConnected()) {
            throw new RuntimeException('Redis connection is not open.');
        }

        $stream = $this->getResource();
        if (!$stream instanceof StreamInterface) {
            throw new RuntimeException('Unexpected Predis stream resource.');
        }

        return $stream;
    }
}
