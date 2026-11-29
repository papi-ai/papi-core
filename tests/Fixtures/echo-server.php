<?php

declare(strict_types=1);

/*
 * A server for transport tests. It prints its address, then answers every request with what it
 * received, as JSON: the method, the path, the headers, the body, and the number of the
 * connection the request came in on. A path of /status/429 is answered with that status.
 */

$server = stream_socket_server('tcp://127.0.0.1:0');
echo stream_socket_get_name($server, false), "\n";

$connections = [];
$received = [];
$numbers = [];
$told = [];
$opened = 0;

while (true) {
    $readable = [$server, ...array_values($connections)];
    $writable = $failed = null;

    if (stream_select($readable, $writable, $failed, 3600) === false) {
        continue;
    }

    foreach ($readable as $stream) {
        if ($stream === $server) {
            $connection = stream_socket_accept($server);
            $key = (int) $connection;
            $connections[$key] = $connection;
            $received[$key] = '';
            $numbers[$key] = ++$opened;
            $told[$key] = false;

            continue;
        }

        $key = (int) $stream;
        $data = fread($stream, 65536);

        if ($data === '' || $data === false) {
            fclose($stream);
            unset($connections[$key], $received[$key], $numbers[$key], $told[$key]);

            continue;
        }

        $received[$key] .= $data;

        while (($end = strpos($received[$key], "\r\n\r\n")) !== false) {
            $head = substr($received[$key], 0, $end);
            $length = preg_match('/^content-length:\s*(\d+)/mi', $head, $match) === 1 ? (int) $match[1] : 0;

            if (strlen($received[$key]) < $end + 4 + $length) {
                if (!$told[$key] && stripos($head, 'expect: 100-continue') !== false) {
                    fwrite($stream, "HTTP/1.1 100 Continue\r\n\r\n");
                    $told[$key] = true;
                }

                break;
            }

            $body = substr($received[$key], $end + 4, $length);
            $received[$key] = substr($received[$key], $end + 4 + $length);
            $told[$key] = false;

            $lines = explode("\r\n", $head);
            [$method, $path] = explode(' ', array_shift($lines));
            $headers = [];

            foreach ($lines as $line) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }

            $status = preg_match('#^/status/(\d{3})#', $path, $match) === 1 ? (int) $match[1] : 200;
            $answer = json_encode(
                ['connection' => $numbers[$key], 'method' => $method, 'path' => $path, 'headers' => $headers, 'body' => $body],
                JSON_INVALID_UTF8_SUBSTITUTE,
            );

            fwrite($stream, "HTTP/1.1 {$status} Answer\r\nContent-Type: application/json\r\nRetry-After: 7\r\nContent-Length: " . strlen($answer) . "\r\n\r\n" . $answer);
        }
    }
}
