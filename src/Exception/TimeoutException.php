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

namespace PapiAI\Core\Exception;

use Throwable;

/**
 * Thrown when a provider did not answer in time: it could not be reached, took longer than the
 * request was allowed, or let a stream go quiet.
 *
 * Nothing was received in full, so the same request can be sent again.
 */
class TimeoutException extends ProviderException
{
    /**
     * @param string         $provider Name of the provider that did not answer
     * @param string         $reason   What ran out, in the transport's own words
     * @param Throwable|null $previous Previous exception for chaining
     */
    public function __construct(string $provider, string $reason, ?Throwable $previous = null)
    {
        parent::__construct(
            sprintf('The request to provider "%s" timed out: %s.', $provider, rtrim($reason, '.')),
            $provider,
            previous: $previous,
        );
    }
}
