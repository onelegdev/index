<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Mcp;

use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Onelegdev\Rubric\Mcp\Tools\ReadPage;
use Onelegdev\Rubric\Mcp\Tools\SearchDocs;

/**
 * Lets agents search and read the app's docs. Needs `laravel/mcp`, and the
 * app registers it in `routes/ai.php` with `Mcp::web()` or `Mcp::local()`.
 * Every call asks the `viewRubric` gate, as the pages do.
 */
#[Instructions('Searches and reads this documentation. Use search-docs to find the sections that answer a question, then read-page with a URL from its results, or from llms.txt, to read the whole page as Markdown, with live examples as their source.')]
class DocsServer extends Server
{
    protected array $tools = [
        SearchDocs::class,
        ReadPage::class,
    ];

    protected function boot(): void
    {
        $name = config('app.name');

        $this->name = (is_string($name) && $name !== '' ? $name.' ' : '').'docs';
    }
}
