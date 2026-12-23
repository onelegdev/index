<?php

declare(strict_types=1);

use Onelegdev\Rubric\Content\InvalidContent;
use Onelegdev\Rubric\Examples\Example;
use Onelegdev\Rubric\Examples\ExampleMode;
use Onelegdev\Rubric\Examples\ExampleRepository;
use Onelegdev\Rubric\Examples\Region;
use Onelegdev\Rubric\Sources\PathSource;

it('extracts a region in any comment syntax and drops the markers', function (string $start, string $end) {
    $file = "<div>\n    {$start}\n    <x-button>Save</x-button>\n    {$end}\n    <x-button>Delete</x-button>\n</div>";

    expect(Region::extract($file, 'primary', 'x.blade.php'))->toBe('<x-button>Save</x-button>')
        ->and(Region::extract($file, null, 'x.blade.php'))->toBe("<div>\n    <x-button>Save</x-button>\n    <x-button>Delete</x-button>\n</div>");
})->with([
    'blade' => ['{{-- #region primary --}}', '{{-- #endregion --}}'],
    'php' => ['// #region primary', '// #endregion'],
    'html' => ['<!-- #region primary -->', '<!-- #endregion -->'],
]);

it('keeps nested regions inside the one it extracts', function () {
    $file = "// #region outer\na\n// #region inner\nb\n// #endregion\nc\n// #endregion\nd";

    expect(Region::extract($file, 'outer', 'x.php'))->toBe("a\nb\nc")
        ->and(Region::extract($file, 'inner', 'x.php'))->toBe('b');
});

it('keeps every letter of a line with Å', function () {
    expect(Region::extract("<p>Åsa</p>\n<p>Ån</p>", null, 'x.blade.php'))->toBe("<p>Åsa</p>\n<p>Ån</p>");
});

it('fails on a missing region', function () {
    Region::extract('<div></div>', 'nope', 'examples/x.blade.php');
})->throws(InvalidContent::class, '[examples/x.blade.php] has no region [nope].');

it('tells Livewire single-file components from Blade views', function (string $contents, bool $livewire) {
    expect((new Example('x', 'examples/x.blade.php', $contents))->isLivewire())->toBe($livewire);
})->with([
    'component' => ["<?php\n\nuse Livewire\\Component;\n\nnew class extends Component {};\n?>\n<div></div>", true],
    'with an attribute' => ["<?php\nnew #[Title('x')] class extends Component {};\n?>\n<div></div>", true],
    'view' => ['<div>{{ $slot }}</div>', false],
    'php in the view' => ["<div>\n<?php echo 'new class'; ?>\n</div>", false],
]);

it('finds examples by name and renders them through the version namespace', function () {
    $examples = new ExampleRepository(new PathSource(docsFolder([
        'examples/counter.blade.php' => "<?php\nnew class extends Livewire\\Component {};\n?>\n<div></div>",
        'examples/forms/input.blade.php' => '<input>',
    ])), ExampleMode::Live, 'rubric-docs');

    expect(array_map(fn (Example $example): string => $example->name, $examples->all()))->toBe(['counter', 'forms/input'])
        ->and($examples->fragment($examples->find('counter')))->toBe('<livewire:rubric-docs::counter />')
        ->and($examples->fragment($examples->find('forms/input')))->toBe("@include('rubric-docs::forms.input')");
});

it('rejects example names and snippet paths that leave the docs folder', function (Closure $call, string $message) {
    $examples = new ExampleRepository(new PathSource(docsFolder(['index.md' => '# Home'])), ExampleMode::Live, 'rubric-docs');

    expect(fn () => $call($examples))->toThrow(InvalidContent::class, $message);
})->with([
    'parent folder' => [fn (ExampleRepository $examples) => $examples->find('../secret'), 'is not a valid example name'],
    'missing example' => [fn (ExampleRepository $examples) => $examples->find('nope'), 'add [examples/nope.blade.php]'],
    'snippet outside' => [fn (ExampleRepository $examples) => $examples->file('../../composer.json'), 'must be a path inside the docs folder'],
    'missing snippet' => [fn (ExampleRepository $examples) => $examples->file('nope.php'), 'does not exist'],
]);

it('reads snapshots only for versions that show them', function () {
    $root = docsFolder(['.snapshots/counter.html' => '<div>0</div>']);

    expect((new ExampleRepository(new PathSource($root), ExampleMode::Snapshot, 'x'))->snapshot('counter'))->toBe('<div>0</div>')
        ->and((new ExampleRepository(new PathSource($root), ExampleMode::Snapshot, 'x'))->snapshot('other'))->toBeNull()
        ->and((new ExampleRepository(new PathSource($root), ExampleMode::Source, 'x'))->snapshot('counter'))->toBeNull();
});

it('strips Livewire from snapshots', function () {
    $html = '<div wire:snapshot="{&quot;a&quot;:1}" wire:effects=\'[]\' wire:id="abc"><!--[if BLOCK]><![endif]--><button wire:click="increment" class="x">0</button><!--[if ENDBLOCK]><![endif]--></div>';

    expect(ExampleRepository::clean($html))->toBe("<div><button class=\"x\">0</button></div>\n");
});

it('keys live blocks by their code', function () {
    expect(ExampleRepository::liveKey("<x-a />\n"))->toBe(ExampleRepository::liveKey('<x-a />'))
        ->toStartWith('_live/')
        ->not->toBe(ExampleRepository::liveKey('<x-b />'));
});
