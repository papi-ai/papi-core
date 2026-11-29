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
 * Thrown by a transport when a request got no answer: the server could not be reached, the
 * connection broke, or a timeout ran out.
 *
 * It names no provider, since a transport does not know whom it is carrying for. A provider
 * turns it into a TimeoutException or a ProviderException of its own.
 */
final class TransportException extends PapiException
{
    /**
     * @param string         $reason   What went wrong, in the transport's own words
     * @param bool           $timedOut Whether it was a timeout that ended the request
     * @param Throwable|null $previous Previous exception for chaining
     */
    public function __construct(string $reason, public readonly bool $timedOut = false, ?Throwable $previous = null)
    {
        parent::__construct($reason, 0, $previous);
    }
}
