<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

/**
 * A sidebar link: either a page, addressed by slug, or a pinned URL.
 */
final readonly class NavigationItem
{
    public function __construct(
        public string $title,
        public ?string $slug = null,
        public ?string $url = null,
        public ?string $badge = null,
    ) {}

    public function isPage(): bool
    {
        return $this->slug !== null;
    }
}
