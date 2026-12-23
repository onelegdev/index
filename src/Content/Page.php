<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Content;

use Closure;

/**
 * One Markdown file that is routed as a page.
 */
final readonly class Page
{
    /**
     * @param  string  $file  Path relative to the docs root, e.g. 01-getting-started/01-installation.md
     * @param  string  $slug  URL path below the project prefix, e.g. getting-started/installation; empty for the home page
     * @param  string|Closure(): string  $body  The Markdown without its frontmatter, or a function that reads it from the page's file
     */
    public function __construct(
        public string $file,
        public string $slug,
        public string $title,
        public FrontMatter $frontMatter,
        private string|Closure $body,
    ) {}

    /**
     * The Markdown without its frontmatter. A cached manifest leaves it
     * out, because it is read on every request and holds every page, so
     * it is read from the page's file only when the page is rendered.
     */
    public function body(): string
    {
        return is_string($this->body) ? $this->body : ($this->body)();
    }
}
