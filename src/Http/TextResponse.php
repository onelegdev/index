<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Http;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Onelegdev\Rubric\Versions\VersionStatus;

/**
 * The responses agents and crawlers fetch again and again: Markdown twins,
 * `llms.txt`, `llms-full.txt` and sitemaps. They carry no session data and
 * render the same bytes for the same reader, so each gets an ETag of its
 * content and a `304` when the client already has it. The ETag is checked
 * only after the `viewRubric` gate, and the response stays private unless
 * the app's middleware says otherwise, because `llms.txt` and sitemaps
 * leave out versions the reader may not see.
 *
 * Pages get no ETag: Livewire gives every component a new id on each
 * render, so no two renders of a page are the same bytes.
 */
final class TextResponse
{
    public static function make(Request $request, string $content, string $type, ?VersionStatus $status = null): Response
    {
        $response = response($content, 200, ['Content-Type' => $type.'; charset=utf-8'])
            ->setEtag(hash('xxh128', $content));

        if ($status?->isIndexable() === false) {
            $response->header('X-Robots-Tag', 'noindex');
        }

        $response->isNotModified($request);

        return $response;
    }
}
