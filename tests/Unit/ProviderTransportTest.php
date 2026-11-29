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

use PapiAI\Core\Contracts\TransportInterface;
use PapiAI\Core\Exception\ProviderException;
use PapiAI\Core\Exception\TimeoutException;
use PapiAI\Core\Exception\TransportException;
use PapiAI\Core\Http\HttpRequest;
use PapiAI\Core\Http\HttpResponse;
use PapiAI\Core\Http\ProviderTransport;

function transportThat(HttpResponse|TransportException $outcome): TransportInterface
{
    return new class ($outcome) implements TransportInterface {
        /** @var list<HttpRequest> */
        public array $sent = [];

        public function __construct(private readonly HttpResponse|TransportException $outcome)
        {
        }

        public function send(HttpRequest $request): HttpResponse
        {
            $this->sent[] = $request;

            return $this->outcome instanceof HttpResponse ? $this->outcome : throw $this->outcome;
        }
    };
}

describe('ProviderTransport', function () {
    it('passes the request on and the answer back', function () {
        $transport = transportThat(new HttpResponse(429, '{"error":"slow down"}', ['Retry-After' => '7']));
        $request = new HttpRequest('POST', 'https://api.acme.test/v1/chat', ['x-api-key: k'], '{}');

        $response = (new ProviderTransport('acme', $transport))->send($request);

        expect($transport->sent)->toBe([$request]);
        expect($response->status)->toBe(429);
        expect($response->header('retry-after'))->toBe('7');
    });

    it('tells a timeout as that provider\'s timeout', function () {
        $failure = new TransportException('Operation timed out after 1001 milliseconds', timedOut: true);

        try {
            (new ProviderTransport('acme', transportThat($failure)))->send(new HttpRequest('GET', 'https://api.acme.test'));
            $thrown = null;
        } catch (TimeoutException $thrown) {
        }

        expect($thrown?->provider)->toBe('acme');
        expect($thrown?->getMessage())->toBe('The request to provider "acme" timed out: Operation timed out after 1001 milliseconds.');
        expect($thrown?->getPrevious())->toBe($failure);
    });

    it('tells any other failure as that provider\'s failure, which is no timeout', function () {
        $failure = new TransportException('Could not resolve host: api.acme.test');

        try {
            (new ProviderTransport('acme', transportThat($failure)))->send(new HttpRequest('GET', 'https://api.acme.test'));
            $thrown = null;
        } catch (ProviderException $thrown) {
        }

        expect($thrown)->not->toBeInstanceOf(TimeoutException::class);
        expect($thrown?->provider)->toBe('acme');
        expect($thrown?->getMessage())->toBe('The request to provider "acme" failed: Could not resolve host: api.acme.test.');
        expect($thrown?->getPrevious())->toBe($failure);
    });
});

describe('HttpResponse', function () {
    it('finds a header whatever case it was sent or asked for in', function () {
        $response = new HttpResponse(200, '', ['Retry-After' => '7', 'x-request-id' => 'abc']);

        expect($response->header('retry-after'))->toBe('7');
        expect($response->header('X-Request-Id'))->toBe('abc');
        expect($response->header('missing'))->toBeNull();
        expect($response->headers())->toBe(['retry-after' => '7', 'x-request-id' => 'abc']);
    });
});
