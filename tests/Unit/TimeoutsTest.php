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

use PapiAI\Core\Exception\ConfigurationException;
use PapiAI\Core\Exception\ProviderException;
use PapiAI\Core\Exception\TimeoutException;
use PapiAI\Core\Http\Timeouts;
use PapiAI\Core\Tests\Fixtures\UnresponsiveServer;

/**
 * @return array{CurlHandle, string, float} The transfer once run, what it received and how long it took
 */
function timedTransferTo(string $url, callable $limit): array
{
    $received = '';
    $transfer = curl_init($url);
    curl_setopt($transfer, CURLOPT_WRITEFUNCTION, function ($transfer, string $data) use (&$received): int {
        $received .= $data;

        return strlen($data);
    });
    $limit($transfer);

    $started = microtime(true);
    curl_exec($transfer);

    return [$transfer, $received, microtime(true) - $started];
}

describe('Timeouts', function () {
    it('refuses a timeout shorter than a second', function (array $seconds, string $message) {
        expect(fn () => new Timeouts(...$seconds))->toThrow(ConfigurationException::class, $message);
    })->with([
        'to connect' => [['connect' => 0], 'The "connect" timeout must be 1 second or more; 0 given.'],
        'in total' => [['total' => -5], 'The "total" timeout must be 1 second or more; -5 given.'],
        'of silence' => [['idle' => 0], 'The "idle" timeout must be 1 second or more; 0 given.'],
    ]);

    it('gives up on a server that never answers', function () {
        $server = new UnresponsiveServer('silent');
        $timeouts = new Timeouts(connect: 1, total: 1);

        [$transfer, , $seconds] = timedTransferTo($server->url, $timeouts->applyTo(...));

        expect($seconds)->toBeLessThan(3.0);
        expect(fn () => $timeouts->throwIfTimedOut($transfer, 'acme'))
            ->toThrow(TimeoutException::class, 'The request to provider "acme" timed out: ');
    });

    it('gives up on a stream that never starts', function () {
        $server = new UnresponsiveServer('silent');
        $timeouts = new Timeouts(connect: 1, idle: 1);

        [$transfer, , $seconds] = timedTransferTo($server->url, $timeouts->applyToStream(...));

        expect($seconds)->toBeLessThan(5.0);
        expect(fn () => $timeouts->throwIfTimedOut($transfer, 'acme'))->toThrow(TimeoutException::class);
    });

    it('gives up on a stream that goes quiet, keeping what had arrived out of the way', function () {
        $server = new UnresponsiveServer('stalls');
        $timeouts = new Timeouts(connect: 1, idle: 1);

        [$transfer, $received, $seconds] = timedTransferTo($server->url, $timeouts->applyToStream(...));

        expect($received)->toContain('data: {"n":0}');
        expect($seconds)->toBeLessThan(12.0);
        expect(fn () => $timeouts->throwIfTimedOut($transfer, 'acme'))->toThrow(TimeoutException::class);
    });

    it('lets a stream outlast the total for as long as it keeps talking', function () {
        $server = new UnresponsiveServer('drips');
        $timeouts = new Timeouts(connect: 1, total: 1, idle: 2);

        [$transfer, $received, $seconds] = timedTransferTo($server->url, $timeouts->applyToStream(...));
        $timeouts->throwIfTimedOut($transfer, 'acme');

        expect($seconds)->toBeGreaterThan(2.0);
        expect($received)->toContain('data: {"n":8}');
    });

    it('cuts the same slow answer when it is not a stream', function () {
        $server = new UnresponsiveServer('drips');
        $timeouts = new Timeouts(connect: 1, total: 1, idle: 2);

        [$transfer] = timedTransferTo($server->url, $timeouts->applyTo(...));

        expect(fn () => $timeouts->throwIfTimedOut($transfer, 'acme'))->toThrow(TimeoutException::class);
    });

    it('leaves a transfer that failed for another reason to its caller', function () {
        $timeouts = new Timeouts(connect: 1, total: 1);

        [$transfer] = timedTransferTo('http://127.0.0.1:1', $timeouts->applyTo(...));
        $timeouts->throwIfTimedOut($transfer, 'acme');

        expect(curl_errno($transfer))->not->toBe(0);
    });
});

describe('TimeoutException', function () {
    it('is a provider failure that names the provider, so existing handlers still catch it', function () {
        $timeout = new TimeoutException('acme', 'Operation timed out after 1001 milliseconds.');

        expect($timeout)->toBeInstanceOf(ProviderException::class);
        expect($timeout)->toBeInstanceOf(RuntimeException::class);
        expect($timeout->provider)->toBe('acme');
        expect($timeout->getMessage())->toBe('The request to provider "acme" timed out: Operation timed out after 1001 milliseconds.');
    });
});
