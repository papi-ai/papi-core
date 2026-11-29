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
use PapiAI\Core\Contracts\TransportInterface;
use PapiAI\Core\Exception\TransportException;

/**
 * Sends requests with ext-curl.
 *
 * It keeps its handle between requests, so a provider that lives for many calls opens one
 * connection to its API and uses it again. The body of a stream is returned whole, once the
 * stream has ended.
 */
final class CurlTransport implements TransportInterface
{
    private ?CurlHandle $handle = null;

    public function __construct(
        private readonly Timeouts $timeouts = new Timeouts(),
    ) {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $handle = $this->handle ??= curl_init();
        curl_reset($handle);

        $headers = [];
        curl_setopt_array($handle, [
            CURLOPT_URL => $request->url,
            CURLOPT_CUSTOMREQUEST => $request->method,
            CURLOPT_HTTPHEADER => $request->headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use (&$headers): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $headers = [];
                }

                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[trim($name)] = trim($value);
                }

                return strlen($line);
            },
        ]);

        if ($request->body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, $this->bodyOf($request));
        }

        $request->streamed ? $this->timeouts->applyToStream($handle) : $this->timeouts->applyTo($handle);

        $body = curl_exec($handle);

        if (curl_errno($handle) !== 0) {
            throw new TransportException(curl_error($handle), curl_errno($handle) === CURLE_OPERATION_TIMEDOUT);
        }

        return new HttpResponse((int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), (string) $body, $headers);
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
