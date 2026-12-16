<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

/**
 * One Markdown file that is routed as a page.
 */
final readonly class Page
{
    /**
     * @param  string  $file  Path relative to the docs root, e.g. 01-getting-started/01-installation.md
     * @param  string  $slug  URL path below the project prefix, e.g. getting-started/installation; empty for the home page
     * @param  string  $body  The Markdown without its frontmatter
     */
    public function __construct(
        public string $file,
        public string $slug,
        public string $title,
        public FrontMatter $frontMatter,
        public string $body,
    ) {}
}
