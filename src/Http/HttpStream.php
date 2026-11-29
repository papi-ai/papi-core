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

use Generator;
use IteratorAggregate;
use PapiAI\Core\Exception\TransportException;

/**
 * The answer to a request whose body is a stream: its status and headers at once, its body as it
 * arrives.
 *
 * The body can be read once, in one of three ways: piece by piece (by iterating), line by line,
 * or whole.
 *
 * @implements IteratorAggregate<int, string>
 */
final class HttpStream implements IteratorAggregate
{
    /** @var array<string, string> */
    private readonly array $headers;

    /**
     * @param int                   $status  The HTTP status code
     * @param array<string, string> $headers By name, in any letter case
     * @param iterable<string>      $pieces  The body, in the pieces it arrives in
     */
    public function __construct(
        public readonly int $status,
        array $headers,
        private readonly iterable $pieces,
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

    /**
     * @return Generator<int, string> The body, in the pieces it arrives in
     *
     * @throws TransportException When the stream breaks, or goes quiet for too long
     */
    public function getIterator(): Generator
    {
        yield from $this->pieces;
    }

    /**
     * @return Generator<int, string> The body a line at a time, each with its line break, as soon as it is complete
     *
     * @throws TransportException When the stream breaks, or goes quiet for too long
     */
    public function lines(): Generator
    {
        $unfinished = '';

        foreach ($this->pieces as $piece) {
            $unfinished .= $piece;

            while (($end = strpos($unfinished, "\n")) !== false) {
                yield substr($unfinished, 0, $end + 1);

                $unfinished = substr($unfinished, $end + 1);
            }
        }

        if ($unfinished !== '') {
            yield $unfinished;
        }
    }

    /**
     * The whole body, read to its end.
     *
     * @throws TransportException When the stream breaks, or goes quiet for too long
     */
    public function body(): string
    {
        $body = '';

        foreach ($this->pieces as $piece) {
            $body .= $piece;
        }

        return $body;
    }
}
