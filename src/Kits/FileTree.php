<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Kits;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Reads the nested Markdown list inside `<x-rubric::file-tree>` into entries
 * a kit can draw.
 *
 * Each item's first word is its name and the rest a comment. A name that
 * ends with `/`, or an item with a nested list, is a folder. A bold name is
 * highlighted.
 */
final class FileTree
{
    /**
     * @return list<array{name: string, directory: bool, comment: string, highlighted: bool, children: list<mixed>}>
     */
    public static function parse(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $document = new DOMDocument;
        $document->loadHTML('<meta charset="utf-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);

        foreach ($document->getElementsByTagName('*') as $element) {
            if (in_array($element->tagName, ['ul', 'ol'], true)) {
                return self::entries($element);
            }
        }

        return [];
    }

    /**
     * @return list<array{name: string, directory: bool, comment: string, highlighted: bool, children: list<mixed>}>
     */
    private static function entries(DOMElement $list): array
    {
        $entries = [];

        foreach ($list->childNodes as $item) {
            if (! $item instanceof DOMElement || $item->tagName !== 'li') {
                continue;
            }

            $text = '';
            $children = null;
            $highlighted = false;

            foreach ($item->childNodes as $node) {
                if ($node instanceof DOMElement && in_array($node->tagName, ['ul', 'ol'], true)) {
                    $children ??= $node;
                } else {
                    // The name is bold when the first text of the item is.
                    if (trim($text) === '' && trim($node->textContent) !== '') {
                        $highlighted = self::isBold($node);
                    }

                    $text .= ' '.$node->textContent;
                }
            }

            $text = trim((string) preg_replace('/\s+/u', ' ', $text));

            if ($text === '') {
                continue;
            }

            [$name, $comment] = array_pad(explode(' ', $text, 2), 2, '');

            $entries[] = [
                'name' => rtrim($name, '/') === '' ? $name : rtrim($name, '/'),
                'directory' => $children !== null || str_ends_with($name, '/'),
                'comment' => $comment,
                'highlighted' => $highlighted,
                'children' => $children === null ? [] : self::entries($children),
            ];
        }

        return $entries;
    }

    /**
     * Whether a node is bold, or is the paragraph a loose list wraps an item
     * in and starts bold.
     */
    private static function isBold(DOMNode $node): bool
    {
        if (! $node instanceof DOMElement) {
            return false;
        }

        if (in_array($node->tagName, ['strong', 'b'], true)) {
            return true;
        }

        return $node->tagName === 'p' && $node->firstChild instanceof DOMElement && in_array($node->firstChild->tagName, ['strong', 'b'], true);
    }
}
