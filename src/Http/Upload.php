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

/**
 * A file sent as one field of a multipart form.
 */
final class Upload
{
    /**
     * @param string      $path     Where the file is
     * @param string|null $mimeType Its type, when the server should not guess
     * @param string|null $filename The name to send it under, when not its own
     */
    public function __construct(
        public readonly string $path,
        public readonly ?string $mimeType = null,
        public readonly ?string $filename = null,
    ) {
    }
}
