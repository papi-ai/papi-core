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

use CurlHandle;
use PapiAI\Core\Exception\ConfigurationException;
use PapiAI\Core\Exception\TimeoutException;

/**
 * How long a provider waits on the network, in whole seconds, for the cURL transfers it makes.
 *
 * A call answered in one piece gets a limit on its total time. A stream gets none, since a healthy
 * one can last as long as the model keeps writing: it is given up on when nothing has arrived for
 * the idle time instead. Both get the limit on connecting.
 *
 * cURL judges silence by its average speed over the last few seconds, so a stream that stops is
 * given up on up to about six seconds after the idle time has passed.
 */
final class Timeouts
{
    public const MINIMUM_SECONDS = 1;

    /**
     * @param int $connect Seconds allowed to open the connection
     * @param int $total   Seconds allowed for a whole call that is not a stream
     * @param int $idle    Seconds a stream may stay silent
     *
     * @throws ConfigurationException When a timeout is shorter than a second
     */
    public function __construct(
        private readonly int $connect = 10,
        private readonly int $total = 600,
        private readonly int $idle = 300,
    ) {
        foreach (['connect' => $connect, 'total' => $total, 'idle' => $idle] as $name => $seconds) {
            if ($seconds < self::MINIMUM_SECONDS) {
                throw new ConfigurationException(sprintf('The "%s" timeout must be %d second or more; %d given.', $name, self::MINIMUM_SECONDS, $seconds));
            }
        }
    }

    /**
     * Limit a call that is answered in one piece.
     */
    public function applyTo(CurlHandle $request): void
    {
        curl_setopt_array($request, [
            CURLOPT_CONNECTTIMEOUT => $this->connect,
            CURLOPT_TIMEOUT => $this->total,
        ]);
    }

    /**
     * Limit a stream: no total, but an end to silence.
     */
    public function applyToStream(CurlHandle $stream): void
    {
        curl_setopt_array($stream, [
            CURLOPT_CONNECTTIMEOUT => $this->connect,
            CURLOPT_LOW_SPEED_LIMIT => 1,
            CURLOPT_LOW_SPEED_TIME => $this->idle,
        ]);
    }

    /**
     * @param CurlHandle $transfer A transfer that has been run
     * @param string     $provider Name of the provider it was sent to
     *
     * @throws TimeoutException When the transfer ended because one of these limits was reached
     */
    public function throwIfTimedOut(CurlHandle $transfer, string $provider): void
    {
        if (curl_errno($transfer) === CURLE_OPERATION_TIMEDOUT) {
            throw new TimeoutException($provider, curl_error($transfer));
        }
    }
}
