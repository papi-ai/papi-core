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

use PapiAI\Core\Contracts\TransportInterface;
use PapiAI\Core\Exception\ProviderException;
use PapiAI\Core\Exception\TimeoutException;
use PapiAI\Core\Exception\TransportException;

/**
 * A transport as one provider uses it: the same requests and answers, with a request that got no
 * answer told as that provider's failure.
 */
final class ProviderTransport
{
    /**
     * @param string $provider Name of the provider the requests are made for
     */
    public function __construct(
        private readonly string $provider,
        private readonly TransportInterface $transport,
    ) {
    }

    /**
     * @throws TimeoutException  When the provider could not be reached, or did not answer, in time
     * @throws ProviderException When the request got no answer for any other reason
     */
    public function send(HttpRequest $request): HttpResponse
    {
        try {
            return $this->transport->send($request);
        } catch (TransportException $failure) {
            if ($failure->timedOut) {
                throw new TimeoutException($this->provider, $failure->getMessage(), $failure);
            }

            throw new ProviderException(
                sprintf('The request to provider "%s" failed: %s.', $this->provider, rtrim($failure->getMessage(), '.')),
                $this->provider,
                previous: $failure,
            );
        }
    }
}
