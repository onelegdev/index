<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Onelegdev\Rubric\Http\RateLimits;
use Onelegdev\Rubric\Search\SearchDriver;
use Onelegdev\Rubric\Search\SearchResult;

/**
 * Searches one version of a project through the configured driver, as the
 * search dialog does, and counts against the same `rubric-search` limiter.
 */
#[Description('Searches the docs for sections that match every word of a query, best match first. Returns each section\'s page, heading, URL and the text around the match. Read a whole page with read-page.')]
#[IsReadOnly]
#[IsIdempotent]
class SearchDocs extends DocsTool
{
    public const int LIMIT = 10;

    public function handle(Request $request, SearchDriver $driver, RateLimits $limits, HttpRequest $http): Response
    {
        $arguments = $request->validate([
            'query' => ['required', 'string', 'min:2', 'max:100'],
            'project' => ['nullable', 'string'],
            'version' => ['nullable', 'string'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.self::LIMIT],
        ]);

        $project = $this->project($arguments['project'] ?? null);
        $version = $this->version($project, $arguments['version'] ?? null);

        $this->authorize($project, $version);

        if (($retryAfter = $limits->availableIn(RateLimits::SEARCH, $http)) !== null) {
            return Response::error("Too many searches. Try again in {$retryAfter} seconds.");
        }

        $limits->hit(RateLimits::SEARCH, $http);

        $query = trim($arguments['query']);
        $results = $driver->search($project, $version, $query, (int) ($arguments['limit'] ?? self::LIMIT));
        $name = $this->label($project, $version);

        if ($results === []) {
            return Response::text("No sections of {$name} match \"{$query}\".");
        }

        $lines = ["Sections of {$name} that match \"{$query}\":", ''];

        foreach ($results as $i => $result) {
            $lines[] = sprintf('%d. %s', $i + 1, $this->sectionTitle($result));
            $lines[] = '   URL: '.$result->url;
            $lines[] = '   '.$this->excerpt($result);
            $lines[] = '';
        }

        return Response::text(rtrim(implode("\n", $lines))."\n");
    }

    /**
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Words to find, such as "install theme". Every word must start a word of the section.')->required(),
            'project' => $this->projectSchema($schema),
            'version' => $schema->string()->description('A version label, or an alias such as next. Latest when left out.'),
            'limit' => $schema->integer()->description('The most results to return, at most '.self::LIMIT.'. '.self::LIMIT.' when left out.'),
        ];
    }

    private function sectionTitle(SearchResult $result): string
    {
        return $result->heading === null || $result->heading === '' ? $result->title : $result->title.' › '.$result->heading;
    }

    /**
     * The excerpt as plain text: drivers return it escaped, with matches marked.
     */
    private function excerpt(SearchResult $result): string
    {
        return trim(html_entity_decode(strip_tags($result->excerpt->toHtml()), ENT_QUOTES | ENT_HTML5));
    }
}
