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
 * The answer to one HTTP request.
 */
final class HttpResponse
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * @param int                   $status  The HTTP status code
     * @param string                $body    The body, whole
     * @param array<string, string> $headers By name, in any letter case
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        array $headers = [],
    ) {
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    /**
     * The value of a header, whatever case it is asked for in, or null when it was not sent.
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * @return array<string, string> Every header, by lower-case name
     */
    public function headers(): array
    {
        return $this->headers;
    }
}
