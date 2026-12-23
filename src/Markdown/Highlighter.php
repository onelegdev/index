<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Markdown;

use Illuminate\Contracts\View\Factory;
use Illuminate\Support\HtmlString;
use Phiki\Adapters\CommonMark\Transformers\MetaTransformer;
use Phiki\Phiki;
use Phiki\Transformers\Meta;

/**
 * Highlights code with Phiki in a light and a dark theme, and frames it
 * through the kit with its optional title.
 */
final readonly class Highlighter
{
    public const array THEMES = ['light' => 'github-light', 'dark' => 'github-dark'];

    public function __construct(
        private Factory $views,
        private Phiki $phiki,
    ) {}

    /**
     * @param  string|null  $highlights  Lines to highlight, such as `{3-5}`
     */
    public function frame(string $code, string $language, ?string $title = null, ?string $highlights = null): HtmlString
    {
        $grammar = $language !== '' && $this->phiki->environment->grammars->has($language) ? $language : 'txt';

        $html = $this->phiki->codeToHtml(rtrim($code, "\n"), $grammar, self::THEMES)
            ->withMeta(new Meta(markdownInfo: $highlights))
            ->transformer(new MetaTransformer)
            ->toString();

        return new HtmlString($this->views->make('rubric::markdown.code', [
            'language' => $language,
            'title' => $title,
            'code' => new HtmlString($html),
        ])->render());
    }

    /**
     * Frames an example: its preview, when there is one, above its source.
     */
    public function example(?HtmlString $preview, bool $static, HtmlString $code): string
    {
        if ($preview === null) {
            return $code->toHtml();
        }

        return $this->views->make('rubric::markdown.example', [
            'preview' => $preview,
            'static' => $static,
            'code' => $code,
        ])->render();
    }

    /**
     * The Phiki grammar for a file, from its extension.
     */
    public static function language(string $file): string
    {
        return str_ends_with($file, '.blade.php') ? 'blade' : strtolower(pathinfo($file, PATHINFO_EXTENSION));
    }
}
