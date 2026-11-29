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
use PapiAI\Core\Http\HttpStream;
use PapiAI\Core\Http\ProviderTransport;

function transportThat(HttpResponse|HttpStream|TransportException $outcome): TransportInterface
{
    return new class ($outcome) implements TransportInterface {
        /** @var list<HttpRequest> */
        public array $sent = [];

        public function __construct(private readonly HttpResponse|HttpStream|TransportException $outcome)
        {
        }

        public function send(HttpRequest $request): HttpResponse
        {
            $this->sent[] = $request;

            return $this->outcome instanceof HttpResponse ? $this->outcome : throw $this->outcome;
        }

        public function stream(HttpRequest $request): HttpStream
        {
            $this->sent[] = $request;

            return $this->outcome instanceof HttpStream ? $this->outcome : throw $this->outcome;
        }
    };
}

/**
 * @return Generator<int, string> Two pieces, then the failure
 */
function piecesThenFailure(TransportException $failure): Generator
{
    yield "data: 1\n";
    yield "data: 2\n";

    throw $failure;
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

describe('ProviderTransport, streaming', function () {
    it('passes the stream on, with its status, its headers and its body', function () {
        $transport = transportThat(new HttpStream(200, ['Content-Type' => 'text/event-stream'], ["data: 1\n", "data: 2\n"]));
        $request = new HttpRequest('POST', 'https://api.acme.test/v1/chat', [], '{}');

        $stream = (new ProviderTransport('acme', $transport))->stream($request);

        expect($transport->sent)->toBe([$request]);
        expect($stream->status)->toBe(200);
        expect($stream->header('content-type'))->toBe('text/event-stream');
        expect(iterator_to_array($stream, false))->toBe(["data: 1\n", "data: 2\n"]);
    });

    it('tells a stream that never started as that provider\'s failure', function () {
        $transport = transportThat(new TransportException('Operation too slow', timedOut: true));

        expect(fn () => (new ProviderTransport('acme', $transport))->stream(new HttpRequest('POST', 'https://api.acme.test')))
            ->toThrow(TimeoutException::class, 'The request to provider "acme" timed out: Operation too slow.');
    });

    it('tells a stream that broke midway as that provider\'s failure, after what had arrived', function (TransportException $failure, string $class, string $message) {
        $transport = transportThat(new HttpStream(200, [], piecesThenFailure($failure)));
        $stream = (new ProviderTransport('acme', $transport))->stream(new HttpRequest('POST', 'https://api.acme.test'));
        $received = [];

        try {
            foreach ($stream as $piece) {
                $received[] = $piece;
            }
            $thrown = null;
        } catch (ProviderException $thrown) {
        }

        expect($received)->toBe(["data: 1\n", "data: 2\n"]);
        expect($thrown)->toBeInstanceOf($class);
        expect($thrown?->getMessage())->toBe($message);
    })->with([
        'a timeout' => [new TransportException('Operation too slow', timedOut: true), TimeoutException::class, 'The request to provider "acme" timed out: Operation too slow.'],
        'a broken connection' => [new TransportException('Connection reset by peer'), ProviderException::class, 'The request to provider "acme" failed: Connection reset by peer.'],
    ]);
});

describe('HttpStream', function () {
    it('gives its body in whole lines, however the pieces were cut', function () {
        $stream = new HttpStream(200, [], ['data: {"a"', ":1}\n\ndata: ", "{\"b\":2}\n", 'tail']);

        expect(iterator_to_array($stream->lines(), false))->toBe(["data: {\"a\":1}\n", "\n", "data: {\"b\":2}\n", 'tail']);
    });

    it('gives its body whole when asked', function () {
        expect((new HttpStream(500, [], ['{"error":', '"down"}']))->body())->toBe('{"error":"down"}');
    });

    it('finds a header whatever case it was sent or asked for in', function () {
        $stream = new HttpStream(429, ['Retry-After' => '7'], []);

        expect($stream->header('retry-after'))->toBe('7');
        expect($stream->headers())->toBe(['retry-after' => '7']);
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
