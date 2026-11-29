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

use PapiAI\Core\Exception\TransportException;
use PapiAI\Core\Http\CurlTransport;
use PapiAI\Core\Http\HttpRequest;
use PapiAI\Core\Http\Timeouts;
use PapiAI\Core\Http\Upload;
use PapiAI\Core\Tests\Fixtures\EchoServer;
use PapiAI\Core\Tests\Fixtures\UnresponsiveServer;

describe('CurlTransport', function () {
    it('sends the method, the address, the headers and the body, and returns the answer', function () {
        $server = new EchoServer();

        $response = (new CurlTransport())->send(new HttpRequest(
            'POST',
            $server->url . '/v1/messages?beta=true',
            ['Content-Type: application/json', 'x-api-key: k'],
            '{"model":"m"}',
        ));
        $seen = json_decode($response->body, true);

        expect($response->status)->toBe(200);
        expect($response->header('Content-Type'))->toBe('application/json');
        expect($seen['method'])->toBe('POST');
        expect($seen['path'])->toBe('/v1/messages?beta=true');
        expect($seen['headers']['x-api-key'])->toBe('k');
        expect($seen['headers']['content-type'])->toBe('application/json');
        expect($seen['body'])->toBe('{"model":"m"}');
    });

    it('sends a request that has no body', function (string $method) {
        $server = new EchoServer();

        $seen = json_decode((new CurlTransport())->send(new HttpRequest($method, $server->url . '/jobs/1'))->body, true);

        expect($seen['method'])->toBe($method);
        expect($seen['body'])->toBe('');
    })->with(['GET', 'DELETE']);

    it('returns a refusal as an answer, with its headers', function () {
        $server = new EchoServer();

        $response = (new CurlTransport())->send(new HttpRequest('POST', $server->url . '/status/429', [], '{}'));

        expect($response->status)->toBe(429);
        expect($response->header('retry-after'))->toBe('7');
    });

    it('sends the fields of a form, files among them', function () {
        $server = new EchoServer();
        $file = tempnam(sys_get_temp_dir(), 'papi');
        file_put_contents($file, 'the words that were said');

        try {
            $response = (new CurlTransport())->send(new HttpRequest('POST', $server->url . '/audio', [], [
                'model' => 'transcriber',
                'file' => new Upload($file, 'audio/mpeg', 'voice.mp3'),
            ]));
        } finally {
            unlink($file);
        }
        $seen = json_decode($response->body, true);

        expect($seen['headers']['content-type'])->toStartWith('multipart/form-data');
        expect($seen['body'])->toContain('name="model"')->toContain('transcriber');
        expect($seen['body'])->toContain('filename="voice.mp3"')->toContain('audio/mpeg')->toContain('the words that were said');
    });

    it('uses one connection for the requests it sends to one server', function () {
        $server = new EchoServer();
        $transport = new CurlTransport();

        $first = json_decode($transport->send(new HttpRequest('POST', $server->url . '/a', [], '{}'))->body, true);
        $second = json_decode($transport->send(new HttpRequest('GET', $server->url . '/b'))->body, true);

        expect([$first['connection'], $second['connection']])->toBe([1, 1]);
        expect($second['headers'])->not->toHaveKey('content-length');
    });

    it('says a server it cannot reach is no timeout', function () {
        try {
            (new CurlTransport(new Timeouts(connect: 1, total: 1)))->send(new HttpRequest('GET', 'http://127.0.0.1:1'));
            $failure = null;
        } catch (TransportException $failure) {
        }

        expect($failure)->not->toBeNull();
        expect($failure->timedOut)->toBeFalse();
    });

    it('gives up on a server that never answers', function () {
        $server = new UnresponsiveServer('silent');
        $transport = new CurlTransport(new Timeouts(connect: 1, total: 1));

        try {
            $transport->send(new HttpRequest('POST', $server->url, [], '{}'));
            $failure = null;
        } catch (TransportException $failure) {
        }

        expect($failure?->timedOut)->toBeTrue();
    });

    it('carries on after a request that failed', function () {
        $silent = new UnresponsiveServer('silent');
        $server = new EchoServer();
        $transport = new CurlTransport(new Timeouts(connect: 1, total: 1));

        try {
            $transport->send(new HttpRequest('POST', $silent->url, [], '{}'));
        } catch (TransportException) {
        }

        expect($transport->send(new HttpRequest('GET', $server->url . '/after'))->status)->toBe(200);
    });
});

describe('CurlTransport, streaming', function () {
    it('knows the status and the headers before the body has arrived', function () {
        $server = new UnresponsiveServer('drips');
        $started = microtime(true);

        $stream = (new CurlTransport())->stream(new HttpRequest('POST', $server->url, [], '{}'));

        expect(microtime(true) - $started)->toBeLessThan(1.0);
        expect($stream->status)->toBe(200);
        expect($stream->header('Content-Type'))->toBe('text/event-stream');
    });

    it('hands the body over as it arrives', function () {
        $server = new UnresponsiveServer('drips');
        $started = microtime(true);
        $arrivals = [];

        foreach ((new CurlTransport())->stream(new HttpRequest('POST', $server->url, [], '{}')) as $piece) {
            $arrivals[] = microtime(true) - $started;
        }

        expect(count($arrivals))->toBeGreaterThan(3);
        expect($arrivals[0])->toBeLessThan(1.0);
        expect(end($arrivals))->toBeGreaterThan(2.0);
    });

    it('lets a stream outlast the total for as long as it keeps talking', function () {
        $server = new UnresponsiveServer('drips');
        $transport = new CurlTransport(new Timeouts(connect: 1, total: 1, idle: 3));

        expect($transport->stream(new HttpRequest('POST', $server->url, [], '{}'))->body())->toContain(': 8');
    });

    it('gives up on a stream that never starts', function () {
        $server = new UnresponsiveServer('silent');
        $transport = new CurlTransport(new Timeouts(connect: 1, total: 1, idle: 1));

        try {
            $transport->stream(new HttpRequest('POST', $server->url, [], '{}'));
            $failure = null;
        } catch (TransportException $failure) {
        }

        expect($failure?->timedOut)->toBeTrue();
    });

    it('gives up on a stream that stalls midway, after handing over what had arrived', function () {
        $server = new UnresponsiveServer('stalls');
        $stream = (new CurlTransport(new Timeouts(connect: 1, total: 1, idle: 1)))->stream(new HttpRequest('POST', $server->url, [], '{}'));
        $received = '';

        try {
            foreach ($stream as $piece) {
                $received .= $piece;
            }
            $failure = null;
        } catch (TransportException $failure) {
        }

        expect($received)->toContain(': 0');
        expect($failure?->timedOut)->toBeTrue();
    });

    it('returns a refused stream as an answer that can be read whole', function () {
        $server = new EchoServer();

        $stream = (new CurlTransport())->stream(new HttpRequest('POST', $server->url . '/status/429', [], '{}'));

        expect($stream->status)->toBe(429);
        expect($stream->header('retry-after'))->toBe('7');
        expect(json_decode($stream->body(), true)['path'])->toBe('/status/429');
    });

    it('uses the same connection for a stream as for the request before it', function () {
        $server = new EchoServer();
        $transport = new CurlTransport();

        $first = json_decode($transport->send(new HttpRequest('POST', $server->url . '/a', [], '{}'))->body, true);
        $second = json_decode($transport->stream(new HttpRequest('POST', $server->url . '/b', [], '{}'))->body(), true);

        expect([$first['connection'], $second['connection']])->toBe([1, 1]);
    });

    it('keeps two streams apart when they are read in turns', function () {
        $slow = new UnresponsiveServer('drips');
        $quick = new EchoServer();
        $transport = new CurlTransport();

        $dripping = $transport->stream(new HttpRequest('POST', $slow->url, [], '{}'));
        $echoed = $transport->stream(new HttpRequest('POST', $quick->url . '/quick', [], '{"q":1}'));

        expect(json_decode($echoed->body(), true)['body'])->toBe('{"q":1}');
        expect($dripping->body())->toContain(': 0')->toContain(': 8')->not->toContain('quick');
    });

    it('lets go of a stream that was left unread, or half read, and carries on', function (bool $startReading) {
        $slow = new UnresponsiveServer('drips');
        $quick = new EchoServer();
        $transport = new CurlTransport();
        $open = fn (): int => (fn (): int => count($this->arrived))->call($transport);

        $abandoned = $transport->stream(new HttpRequest('POST', $slow->url, [], '{}'));
        $pieces = $abandoned->getIterator();

        if ($startReading) {
            $pieces->current();
        }

        expect($open())->toBe(1);
        unset($pieces, $abandoned);

        expect($open())->toBe(0);
        expect($transport->send(new HttpRequest('GET', $quick->url . '/after'))->status)->toBe(200);
        expect($open())->toBe(0);
    })->with(['never read' => [false], 'half read' => [true]]);
});
