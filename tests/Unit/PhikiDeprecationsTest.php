<?php

declare(strict_types=1);

use Onelegdev\Rubric\Markdown\Renderer;

/*
 * Phiki 2.2.1 searches with mb_ereg_*, which PHP 8.6 deprecates, so every
 * highlighted code block makes Laravel log deprecation notices. This test
 * records that, and fails once a Phiki release stops calling mb_ereg: then
 * tick the item in design/todo.md, raise phiki/phiki in composer.json to that
 * release and delete this file.
 */
it('still gets mb_ereg deprecations from Phiki on PHP 8.6', function () {
    $deprecations = [];

    set_error_handler(function (int $level, string $message, string $file) use (&$deprecations): bool {
        if (! str_contains($message, 'mb_ereg') || ! str_contains(str_replace('\\', '/', $file), '/phiki/')) {
            return false;
        }

        $deprecations[] = $message;

        return true;
    }, E_DEPRECATED);

    try {
        $html = app(Renderer::class)->render("```php\n<?php echo 'Hello';\n```")->html;
    } finally {
        restore_error_handler();
    }

    expect($html)->toContain('phiki')
        ->and($deprecations)->not->toBeEmpty('Phiki no longer calls mb_ereg on PHP 8.6. Tick the Phiki item in design/todo.md, raise phiki/phiki to this release and delete this test.');
})->skip(PHP_VERSION_ID < 80600, 'PHP deprecates mb_ereg from 8.6.');
