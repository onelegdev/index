<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown;

/**
 * Turns rendered HTML with live fragments into a Blade template in which
 * nothing but those fragments is ever compiled.
 *
 * Every other run of HTML is handed to the view as data and echoed raw, so
 * `{{ }}`, `@directives` and `<?php` in docs stay text however they appear:
 * in prose, code samples, attributes or snapshots.
 */
final class BladeEscaper
{
    public const string SEGMENTS = '__rubricSegments';

    /**
     * @param  list<string>  $fragments  Blade, by placeholder number
     * @return array{string, list<string>} The template, and the inert segments it echoes
     */
    public static function escape(string $html, string $nonce, array $fragments): array
    {
        $parts = preg_split('/<!--rubric-blade:'.preg_quote($nonce, '/').':(\d+)-->/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
        $template = '';
        $segments = [];

        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                $template .= $fragments[(int) $part] ?? '';

                continue;
            }

            if ($part !== '') {
                $template .= '{!! $'.self::SEGMENTS.'['.count($segments).'] !!}';
                $segments[] = $part;
            }
        }

        return [$template, $segments];
    }
}
