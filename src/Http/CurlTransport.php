<?php

/*
 * This file is part of PapiAI,
 * A simple but powerful PHP library for building AI agents.
 *
 * (c) Marcello Duarte <marcello.duarte@gmail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PapiAI\Core\Http;

use CURLFile;
use CurlHandle;
use CurlMultiHandle;
use Generator;
use PapiAI\Core\Contracts\TransportInterface;
use PapiAI\Core\Exception\TransportException;

/**
 * Sends requests with ext-curl.
 *
 * Every transfer runs on one multi handle, which keeps the connections it opened: a provider
 * that lives for many calls connects to its API once. A stream is handed over as it arrives,
 * and several can be open at a time.
 */
final class CurlTransport implements TransportInterface
{
    private ?CurlMultiHandle $transfers = null;

    /** @var array<int, list<string>> What has arrived of each open transfer and was not handed over yet */
    private array $arrived = [];

    /** @var array<int, int> The cURL result of each transfer that has ended */
    private array $ended = [];

    public function __construct(
        private readonly Timeouts $timeouts = new Timeouts(),
    ) {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $stream = $this->open($request, $this->timeouts->applyTo(...));

        return new HttpResponse($stream->status, $stream->body(), $stream->headers());
    }

    public function stream(HttpRequest $request): HttpStream
    {
        return $this->open($request, $this->timeouts->applyToStream(...));
    }

    /**
     * @param callable(CurlHandle): void $limit Sets the timeouts of the transfer
     */
    private function open(HttpRequest $request, callable $limit): HttpStream
    {
        $transfer = curl_init($request->url);
        $id = spl_object_id($transfer);
        $headers = [];
        $headersAreIn = false;

        curl_setopt_array($transfer, [
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $request->headers,
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $transfer, string $line) use (&$headers, &$headersAreIn): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $headers = [];
                } elseif (trim($line) === '') {
                    // An interim answer, such as "100 Continue", is followed by the real one.
                    $headersAreIn = curl_getinfo($transfer, CURLINFO_RESPONSE_CODE) >= 200;
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[trim($name)] = trim($value);
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function (CurlHandle $transfer, string $piece) use ($id): int {
                $this->arrived[$id][] = $piece;

                return strlen($piece);
            },
        ]);

        if ($request->body !== null) {
            curl_setopt($transfer, CURLOPT_POSTFIELDS, $this->bodyOf($request));
        }

        $limit($transfer);

        $this->arrived[$id] = [];
        curl_multi_add_handle($this->transfers ??= curl_multi_init(), $transfer);

        try {
            while (!$headersAreIn && !isset($this->ended[$id])) {
                $this->advance();
            }

            if (!$headersAreIn) {
                $this->throwUnlessItEndedWell($transfer);
            }
        } catch (TransportException $failure) {
            $this->close($transfer);

            throw $failure;
        }

        return new HttpStream((int) curl_getinfo($transfer, CURLINFO_RESPONSE_CODE), $headers, new TransferBody($this->piecesOf($transfer), fn () => $this->close($transfer)));
    }

    /**
     * @return Generator<int, string>
     */
    private function piecesOf(CurlHandle $transfer): Generator
    {
        $id = spl_object_id($transfer);

        try {
            while (true) {
                while ($this->arrived[$id] !== []) {
                    yield array_shift($this->arrived[$id]);
                }

                if (isset($this->ended[$id])) {
                    break;
                }

                $this->advance();
            }

            $this->throwUnlessItEndedWell($transfer);
        } finally {
            $this->close($transfer);
        }
    }

    /**
     * Let every open transfer move on, and note the ones that have ended.
     */
    private function advance(): void
    {
        if ($this->transfers === null) {
            return;
        }

        curl_multi_exec($this->transfers, $stillRunning);

        while (($message = curl_multi_info_read($this->transfers)) !== false) {
            $this->ended[spl_object_id($message['handle'])] = $message['result'];
        }

        if ($stillRunning > 0 && curl_multi_select($this->transfers, 1.0) === -1) {
            usleep(1000);
        }
    }

    /**
     * @throws TransportException
     */
    private function throwUnlessItEndedWell(CurlHandle $transfer): void
    {
        $result = $this->ended[spl_object_id($transfer)] ?? CURLE_OK;

        if ($result !== CURLE_OK) {
            throw new TransportException(
                curl_error($transfer) !== '' ? curl_error($transfer) : (string) curl_strerror($result),
                $result === CURLE_OPERATION_TIMEDOUT,
            );
        }
    }

    private function close(CurlHandle $transfer): void
    {
        $id = spl_object_id($transfer);

        if (!isset($this->arrived[$id])) {
            return;
        }

        if ($this->transfers !== null) {
            curl_multi_remove_handle($this->transfers, $transfer);
        }

        unset($this->arrived[$id], $this->ended[$id]);
    }

    /**
     * @return string|array<string, string|CURLFile>
     */
    private function bodyOf(HttpRequest $request): string|array
    {
        if (!is_array($request->body)) {
            return (string) $request->body;
        }

        return array_map(
            static fn (string|Upload $field): string|CURLFile => $field instanceof Upload
                ? new CURLFile($field->path, $field->mimeType, $field->filename)
                : $field,
            $request->body,
        );
    }
}
