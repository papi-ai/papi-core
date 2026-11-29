<?php

declare(strict_types=1);

/*
 * A server for timeout tests. It prints its address, then misbehaves as told:
 *   silent  accepts a connection and never answers
 *   stalls  starts an event stream, sends one line and goes quiet
 *   drips   sends a line every 300 ms for about two and a half seconds, then closes
 *
 * The lines are comments, which a reader of an event stream skips, so no parser has to make
 * sense of them.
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
    fwrite($connection, ": 0\n\n");

    if ($argv[1] === 'drips') {
        for ($n = 1; $n <= 8; ++$n) {
            usleep(300_000);
            fwrite($connection, ": {$n}\n\n");
        }

        // Read what was sent before closing, or the client sees its connection reset.
        stream_set_blocking($connection, false);
        while (fread($connection, 65536)) {
        }

        fclose(array_pop($kept));
    }
}
