<?php

declare(strict_types=1);

/*
 * A server for timeout tests. It prints its address, then misbehaves as told:
 *   silent  accepts a connection and never answers
 *   stalls  starts an event stream, sends one event and goes quiet
 *   drips   sends an event every 300 ms for about two and a half seconds, then closes
 */

$server = stream_socket_server('tcp://127.0.0.1:0');
echo stream_socket_get_name($server, false), "\n";

$kept = [];

while (true) {
    $connection = @stream_socket_accept($server, 3600);

    if ($connection === false) {
        continue;
    }

    $kept[] = $connection;

    if ($argv[1] === 'silent') {
        continue;
    }

    fwrite($connection, "HTTP/1.1 200 OK\r\nContent-Type: text/event-stream\r\nConnection: close\r\n\r\n");
    fwrite($connection, "data: {\"n\":0}\n\n");

    if ($argv[1] === 'drips') {
        for ($n = 1; $n <= 8; ++$n) {
            usleep(300_000);
            fwrite($connection, "data: {\"n\":{$n}}\n\n");
        }

        fclose(array_pop($kept));
    }
}
