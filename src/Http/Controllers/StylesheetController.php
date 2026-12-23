<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the prebuilt stylesheet at the path `rubric-assets` publishes it
 * to, so the standalone layout works before anything is published.
 */
final class StylesheetController
{
    public const string PATH = __DIR__.'/../../../public/rubric.css';

    public function __invoke(): BinaryFileResponse
    {
        return response()->file(self::PATH, [
            'Content-Type' => 'text/css; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public static function version(): string
    {
        return substr((string) hash_file('xxh128', self::PATH), 0, 12);
    }
}
