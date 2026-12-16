<?php

declare(strict_types=1);

namespace Onelegdev\Index\Markdown\Extensions\CodeBlocks;

/**
 * The parsed info string of a fence such as
 * ```php title="config/widgets.php" {3-5}
 * or ```blade +live
 */
final readonly class CodeInfo
{
    public function __construct(
        public string $language,
        public ?string $title = null,
        public ?string $highlights = null,
        public bool $live = false,
    ) {}

    public static function parse(string $info): self
    {
        preg_match('/^([^\s{]+)/', $info, $language);
        preg_match('/(?:^|\s)title=(?:"([^"]*)"|\'([^\']*)\'|(\S+))/', $info, $title);
        preg_match('/(?:^|\s)(\{[\d,\s-]+\})/', $info, $highlights);

        $title = array_values(array_filter(array_slice($title, 1), fn (string $part): bool => $part !== ''))[0] ?? null;

        return new self(
            language: strtolower($language[1] ?? ''),
            title: $title,
            highlights: $highlights[1] ?? null,
            live: preg_match('/(?:^|\s)\+live(?:\s|$)/', $info) === 1,
        );
    }
}
