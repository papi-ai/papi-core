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

/**
 * One HTTP request a provider makes.
 */
final class HttpRequest
{
    /**
     * @param string                                   $method   "GET", "POST" or "DELETE"
     * @param string                                   $url      The full address
     * @param list<string>                             $headers  Each as "Name: value"
     * @param string|array<string, string|Upload>|null $body     The body as sent, or the fields of a multipart form
     * @param bool                                     $streamed Whether the answer is a stream, which may last as long as it keeps arriving
     */
    public function __construct(
        public readonly string $method,
        public readonly string $url,
        public readonly array $headers = [],
        public readonly string|array|null $body = null,
        public readonly bool $streamed = false,
    ) {
    }
}
