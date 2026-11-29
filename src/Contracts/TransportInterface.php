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

namespace PapiAI\Core\Contracts;

use PapiAI\Core\Exception\TransportException;
use PapiAI\Core\Http\HttpRequest;
use PapiAI\Core\Http\HttpResponse;
use PapiAI\Core\Http\HttpStream;

/**
 * Carries a provider's HTTP requests.
 *
 * Every provider package makes its calls through one of these, so what all calls share (timeouts,
 * the connection, how a failure is told) is decided in one place, and a test can stand in for
 * the network by handing a provider its own.
 */
interface TransportInterface
{
    /**
     * Send a request and return the answer, whatever its status.
     *
     * A refusal (a 4xx or 5xx) is an answer and is returned. Only a request that got no answer
     * throws.
     *
     * @throws TransportException When the server could not be reached, or stopped answering
     */
    public function send(HttpRequest $request): HttpResponse;

    /**
     * Send a request whose answer is a stream, and return it once its status and headers are in.
     *
     * The body is read from the stream afterwards, as it arrives. A stream has no total time: it
     * may last for as long as it keeps arriving.
     *
     * @throws TransportException When the server could not be reached, or did not start answering
     */
    public function stream(HttpRequest $request): HttpStream;
}
