#!/usr/bin/env python3
"""Disposable loopback RESP2 proxy: truncate a request or lose its confirmed reply."""
import socket
import sys
import time


def frame(stream, depth=0):
    if depth > 8:
        raise ValueError("RESP nesting limit")
    line = stream.readline(131073)
    if not line:
        return None, None
    if not line.endswith(b"\r\n"):
        raise ValueError("Incomplete RESP line")
    tag, body = line[:1], line[1:-2]
    if tag in (b"+", b"-", b":"):
        return line, body
    if tag not in (b"$", b"*"):
        raise ValueError("Expected RESP2")
    n = int(body)
    if n == -1:
        return line, None
    if n < 0:
        raise ValueError("Invalid RESP length")
    if tag == b"$":
        if n > 131072:
            raise ValueError("RESP bulk limit")
        payload = stream.read(n + 2)
        if len(payload) != n + 2 or not payload.endswith(b"\r\n"):
            raise ValueError("Incomplete RESP bulk")
        return line + payload, payload[:-2]
    if n > 256:
        raise ValueError("RESP array limit")
    result, values = bytearray(line), []
    for _ in range(n):
        raw, value = frame(stream, depth + 1)
        if raw is None:
            raise ValueError("Incomplete RESP array")
        result.extend(raw)
        values.append(value)
    return bytes(result), values


def main():
    port = int(sys.argv[1])
    if not 1 <= port <= 65535:
        raise ValueError("Invalid test arguments")
    fault = sys.argv[2]
    shape = sys.argv[3] if len(sys.argv) > 3 else "integer"
    if shape not in ("integer", "bulk", "array"):
        raise ValueError("Invalid expected reply shape")
    if fault not in ("drop", "partial-close", "partial-timeout", "request-close", "request-timeout", "reply-timeout"):
        raise ValueError("Invalid network fault")
    dropped = False
    with socket.socket() as listener:
        listener.bind(("127.0.0.1", 0))
        listener.listen(4)
        print(listener.getsockname()[1], flush=True)
        # Keep accepting after the drop: an automatic reconnect/replay is observable.
        while True:
            client, _ = listener.accept()
            with client, socket.create_connection(("127.0.0.1", port), timeout=5) as server:
                client.settimeout(10)
                server.settimeout(5)
                with client.makefile("rb") as requests, server.makefile("rb") as replies:
                    while True:
                        raw, args = frame(requests)
                        if raw is None:
                            break
                        if not isinstance(args, list) or not args or not isinstance(args[0], bytes):
                            raise ValueError("Expected command array")
                        operation = args[0].upper() == b"EVAL"
                        if operation:
                            print("EVAL", flush=True)
                        if not dropped and operation and fault.startswith("request-"):
                            # Forward the request except its final argument byte and CRLF.
                            # The server cannot execute an incomplete RESP bulk argument.
                            server.sendall(raw[:-3])
                            dropped = True
                            print("TRUNCATE", flush=True)
                            if fault == "request-timeout":
                                time.sleep(2.0)
                            break
                        server.sendall(raw)
                        response, value = frame(replies)
                        if response is None:
                            raise ValueError("Redis closed before replying")
                        if not dropped and operation:
                            expected = {"integer": b"1", "bulk": b"1", "array": [b"1", [b"done"]]}[shape]
                            if value != expected:
                                raise ValueError("Target mutation/inspection was not confirmed")
                            dropped = True
                            print("DROP", flush=True)
                            # In both partial cases deliver the real integer but no CRLF.
                            if fault in ("partial-close", "partial-timeout"):
                                client.sendall(response[:-2])
                            if fault in ("partial-timeout", "reply-timeout"):
                                # Keep the socket open beyond the client's read timeout.
                                time.sleep(2.0)
                            # Close only after the actual Redis success reply was read.
                            break
                        client.sendall(response)


if __name__ == "__main__":
    main()
