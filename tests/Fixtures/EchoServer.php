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

namespace PapiAI\Core\Tests\Fixtures;

use RuntimeException;

/**
 * A local server that answers every request with what it received, for as long as this object lives.
 */
final class EchoServer
{
    public readonly string $url;

    /** @var resource */
    private $process;

    public function __construct()
    {
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/echo-server.php'],
            [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );

        if (!is_resource($process)) {
            throw new RuntimeException('The test server could not be started.');
        }

        $this->process = $process;
        $this->url = 'http://' . trim((string) fgets($pipes[1]));
    }

    public function __destruct()
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }
}
