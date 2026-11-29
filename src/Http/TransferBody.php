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

use Closure;
use Generator;
use IteratorAggregate;

/**
 * The body of a transfer in progress, which lets go of the transfer when it is dropped: a stream
 * nobody reads to its end would otherwise stay open for as long as its transport lives.
 *
 * @internal
 *
 * @implements IteratorAggregate<int, string>
 */
final class TransferBody implements IteratorAggregate
{
    /**
     * @param Generator<int, string> $pieces The body, in the pieces it arrives in
     * @param Closure(): void        $letGo  Closes the transfer; safe to call more than once
     */
    public function __construct(
        private readonly Generator $pieces,
        private readonly Closure $letGo,
    ) {
    }

    public function __destruct()
    {
        ($this->letGo)();
    }

    public function getIterator(): Generator
    {
        return $this->pieces;
    }
}
