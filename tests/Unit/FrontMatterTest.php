<?php

declare(strict_types=1);

use Onelegdev\Rubric\Content\FrontMatter;
use Onelegdev\Rubric\Content\InvalidContent;

it('reads every documented key into typed properties', function () {
    $frontMatter = FrontMatter::fromArray([
        'title' => 'Button',
        'description' => 'Primary, secondary and destructive actions.',
        'since' => 1.3,
        'badge' => 'Updated',
        'sidebar_label' => 'Buttons',
        'hidden' => true,
        'redirect_from' => ['components/buttons'],
    ], 'button.md');

    expect($frontMatter)
        ->title->toBe('Button')
        ->description->toBe('Primary, secondary and destructive actions.')
        ->since->toBe('1.3')
        ->badge->toBe('Updated')
        ->sidebarLabel->toBe('Buttons')
        ->hidden->toBeTrue()
        ->redirectFrom->toBe(['components/buttons']);
});

it('defaults every key', function () {
    expect(FrontMatter::fromArray([], 'page.md'))->toEqual(new FrontMatter);
});

it('accepts a single redirect as a string', function () {
    expect(FrontMatter::fromArray(['redirect_from' => 'old'], 'page.md')->redirectFrom)->toBe(['old']);
});

it('rejects an unknown key and suggests the closest one', function () {
    FrontMatter::fromArray(['titel' => 'Button'], 'components/button.md');
})->throws(InvalidContent::class, 'Unknown key [titel] in [components/button.md]. Did you mean [title]?');

it('rejects values of the wrong type', function (array $data, string $message) {
    expect(fn () => FrontMatter::fromArray($data, 'page.md'))->toThrow(InvalidContent::class, $message);
})->with([
    'title as a list' => [['title' => ['a']], 'The [title] key in [page.md] must be a string.'],
    'redirects as a map' => [['redirect_from' => ['a' => 'b']], 'The [redirect_from] key in [page.md] must be a string or a list of strings.'],
    'hidden as a string' => [['hidden' => 'yes'], 'The [hidden] key in [page.md] must be true or false.'],
    'redirects with numbers' => [['redirect_from' => [1]], 'The [redirect_from] key in [page.md] must be a string or a list of strings.'],
]);
