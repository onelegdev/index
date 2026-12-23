<?php

declare(strict_types=1);

use Onelegdev\Rubric\Delivery\Puller;
use Onelegdev\Rubric\Delivery\Signature;
use Onelegdev\Rubric\Delivery\VersionLabel;
use Onelegdev\Rubric\Sources\Bundle;
use Onelegdev\Rubric\Sources\BundleFiles;
use Onelegdev\Rubric\Sources\BundleSource;
use Onelegdev\Rubric\Sources\BundleTooLargeException;
use Onelegdev\Rubric\Sources\PathSource;
use Onelegdev\Rubric\Tests\TestCase;

it('packs a docs folder into a bundle and back', function () {
    $bundle = Bundle::fromSource(new PathSource(TestCase::fixture('widgets/2.x')), 'widgets', '2.x', ['.snapshots/extra.html' => '<p>Extra</p>']);
    $decoded = Bundle::decode($bundle->encode());

    expect($decoded->project)->toBe('widgets')
        ->and($decoded->version)->toBe('2.x')
        ->and($decoded->revision)->toBe($bundle->revision)
        ->and($decoded->files)->toBe($bundle->files)
        ->and($decoded->files)->toHaveKeys(['index.md', 'examples/counter.blade.php', '.snapshots/extra.html']);
});

it('packs version folders into one bundle and splits it into one bundle per version', function () {
    $files = ['1.x/index.md' => '# One', '2.x/index.md' => '# Two', '2.x/02-components/button.md' => '# Button'];
    $bundle = Bundle::decode((new Bundle('widgets', null, $files, Bundle::hash($files), versions: ['1.x' => ['status' => 'unmaintained'], '2.x' => []]))->encode());
    $parts = $bundle->split();

    expect($bundle->isFolders())->toBeTrue()
        ->and($bundle->label())->toBe('1.x, 2.x')
        ->and($bundle->versions)->toBe(['1.x' => ['status' => 'unmaintained'], '2.x' => []])
        ->and(array_keys($parts))->toBe(['1.x', '2.x'])
        ->and($parts['2.x']->version)->toBe('2.x')
        ->and($parts['2.x']->files)->toBe(['02-components/button.md' => '# Button', 'index.md' => '# Two'])
        ->and($parts['2.x']->revision)->toBe(Bundle::hash(['index.md' => '# Two', '02-components/button.md' => '# Button']));
});

it('refuses a bundle of version folders that is not one', function (array $files, array $versions, string $message) {
    expect(fn () => new Bundle('widgets', null, $files, 'abc', versions: $versions))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no versions' => [['1.x/index.md' => 'x'], [], 'must name the versions it holds'],
    'a file outside the versions' => [['1.x/index.md' => 'x', 'docs.yaml' => 'x'], ['1.x' => []], 'is in none of the bundle\'s versions'],
    'a folder of no version' => [['3.x/index.md' => 'x'], ['1.x' => []], 'is in none of the bundle\'s versions'],
    'an unknown option' => [['1.x/index.md' => 'x'], ['1.x' => ['path' => 'v1']], 'Unknown option [path]'],
    'a label that is no version' => [['main/index.md' => 'x'], ['main' => []], 'is not a version number'],
]);

it('gives a bundle a revision that changes with its contents', function () {
    $files = ['index.md' => '# Home'];

    expect(Bundle::hash($files))->toBe(Bundle::hash($files))
        ->not->toBe(Bundle::hash(['index.md' => '# Home!']))
        ->not->toBe(Bundle::hash(['other.md' => '# Home']));
});

it('refuses bundles with paths outside the docs folder', function (string $path) {
    new Bundle('widgets', '2.x', [$path => 'x'], 'abc');
})->throws(InvalidArgumentException::class, 'must be a relative path inside the docs folder')
    ->with([
        'parent folder' => '../escape.md',
        'absolute path' => '/etc/passwd',
        'parent folder inside' => 'a/../../b.md',
        'drive letter' => 'C:/windows.md',
        'lowercase drive letter' => 'c:/windows.md',
        'backslash' => 'a\\b.md',
        'empty segment' => 'a//b.md',
        'trailing slash' => 'a/',
        'empty path' => '',
        'null byte' => "a\0b.md",
    ]);

it('accepts nested relative paths and dots inside names', function () {
    $bundle = new Bundle('widgets', '2.x', ['02-components/button.md' => 'x', '.snapshots/a.html' => 'y', 'a..b.md' => 'z'], 'abc');

    expect(array_keys($bundle->files))->toBe(['02-components/button.md', '.snapshots/a.html', 'a..b.md']);
});

it('refuses bundles labelled with something other than a version number', function () {
    new Bundle('widgets', 'main', ['index.md' => 'x'], 'abc');
})->throws(InvalidArgumentException::class, 'is not a version number');

it('refuses payloads that are not bundles', function (string $payload) {
    Bundle::decode($payload);
})->throws(InvalidArgumentException::class)->with([
    'plain text' => 'hello',
    'gzipped JSON of another shape' => (string) gzencode('{"format": 99}'),
]);

it('stops unpacking a payload as soon as it passes the size limit', function () {
    // 2 MiB of spaces packs into about 2 KiB: a small gzip bomb.
    $bomb = (string) gzencode(str_repeat(' ', 2 * 1024 * 1024), 9);

    expect(strlen($bomb))->toBeLessThan(8 * 1024);

    Bundle::decode($bomb, 1024 * 1024);
})->throws(BundleTooLargeException::class, 'larger than 1 MiB');

it('refuses a packed payload larger than the size limit without unpacking it', function () {
    Bundle::decode(str_repeat('x', 2048), 1024);
})->throws(BundleTooLargeException::class, 'larger than 1,024 bytes');

it('unpacks a bundle that fits the size limit', function () {
    $bundle = new Bundle('widgets', '2.x', ['index.md' => str_repeat('# Home ', 1000)], 'rev1');
    $payload = $bundle->encode();
    $size = strlen((string) gzdecode($payload));

    expect(Bundle::decode($payload, $size)->files)->toBe($bundle->files)
        ->and(fn () => Bundle::decode($payload, $size - 1))->toThrow(BundleTooLargeException::class);
});

it('refuses truncated or trailing gzip as not a bundle', function (string $payload) {
    Bundle::decode($payload);
})->throws(InvalidArgumentException::class, 'is not a Rubric bundle')->with([
    'truncated' => fn () => substr((new Bundle('widgets', '2.x', ['index.md' => '# Home'], 'rev1'))->encode(), 0, -12),
    'empty' => '',
]);

it('reads a bundle as a docs folder', function () {
    $source = new BundleSource(BundleFiles::of(new Bundle('widgets', '2.x', [
        'index.md' => '# Home',
        'guide/intro.md' => '# Intro',
        '_partials/x.md' => 'x',
    ], 'rev1')));

    expect($source->files())->toBe(['_partials/x.md', 'guide/intro.md', 'index.md'])
        ->and($source->folders())->toBe(['guide'])
        ->and($source->get('guide/intro.md'))->toBe('# Intro')
        ->and($source->folder('guide')->files())->toBe(['intro.md'])
        ->and($source->folder('guide')->exists('intro.md'))->toBeTrue()
        ->and($source->fingerprint())->toBe('rev1')
        ->and($source->folder('guide')->fingerprint())->not->toBe('rev1');
});

it('writes a folder of a bundle to disk once per revision, without leaving staging folders', function () {
    $parent = docsFolder([]);
    $source = new BundleSource(BundleFiles::of(new Bundle('widgets', '2.x', [
        'examples/counter.blade.php' => '<div>Counter</div>',
        'examples/nested/button.blade.php' => '<button>Button</button>',
        'index.md' => '# Home',
    ], 'rev1')));

    $directory = $source->materialize('examples', $parent);

    expect($directory)->toBe(str_replace('\\', '/', $parent).'/rev1')
        ->and(file_get_contents($directory.'/counter.blade.php'))->toBe('<div>Counter</div>')
        ->and(file_get_contents($directory.'/nested/button.blade.php'))->toBe('<button>Button</button>')
        ->and(file_exists($directory.'/index.md'))->toBeFalse()
        ->and(array_values(array_diff(scandir($parent), ['.', '..'])))->toBe(['rev1']);

    // A written revision is never touched again.
    file_put_contents($directory.'/counter.blade.php', 'kept');

    expect($source->materialize('examples', $parent))->toBe($directory)
        ->and(file_get_contents($directory.'/counter.blade.php'))->toBe('kept');
});

it('keeps the revision before the current one for requests still reading it', function () {
    $parent = docsFolder([]);
    $write = fn (string $revision) => (new BundleSource(BundleFiles::of(new Bundle('widgets', '2.x', [
        'examples/counter.blade.php' => $revision,
    ], $revision))))->materialize('examples', $parent);

    $write('rev1');
    touch($parent.'/rev1/.complete', time() - 120);
    $write('rev2');
    touch($parent.'/rev2/.complete', time() - 60);

    expect(is_dir($parent.'/rev1'))->toBeTrue();

    $write('rev3');

    expect(is_dir($parent.'/rev1'))->toBeFalse()
        ->and(file_get_contents($parent.'/rev2/counter.blade.php'))->toBe('rev2')
        ->and(file_get_contents($parent.'/rev3/counter.blade.php'))->toBe('rev3');
});

it('removes staging folders left by a worker that died, but not ones still being written', function () {
    $parent = docsFolder([
        '.staging-rev0-dead/counter.blade.php' => 'partial',
        '.staging-rev2-busy/counter.blade.php' => 'partial',
    ]);
    touch($parent.'/.staging-rev0-dead', time() - BundleSource::STALE_STAGING - 60);

    (new BundleSource(BundleFiles::of(new Bundle('widgets', '2.x', ['examples/a.blade.php' => 'a'], 'rev1'))))->materialize('examples', $parent);

    expect(is_dir($parent.'/.staging-rev0-dead'))->toBeFalse()
        ->and(is_dir($parent.'/.staging-rev2-busy'))->toBeTrue();
});

it('replaces a revision directory that a worker left unfinished', function () {
    $parent = docsFolder(['rev1/counter.blade.php' => '<div>Cou']);

    $directory = (new BundleSource(BundleFiles::of(new Bundle('widgets', '2.x', [
        'examples/counter.blade.php' => '<div>Counter</div>',
        'examples/button.blade.php' => '<button>Button</button>',
    ], 'rev1'))))->materialize('examples', $parent);

    expect(file_get_contents($directory.'/counter.blade.php'))->toBe('<div>Counter</div>')
        ->and(file_get_contents($directory.'/button.blade.php'))->toBe('<button>Button</button>')
        ->and(is_file($directory.'/.complete'))->toBeTrue();
});

it('signs webhook requests with a timestamp', function () {
    $header = Signature::sign('body', 'secret', 1_000);

    expect(Signature::verify($header, 'body', 'secret', 1_100))->toBeTrue()
        ->and(Signature::verify($header, 'other', 'secret', 1_100))->toBeFalse()
        ->and(Signature::verify($header, 'body', 'wrong', 1_100))->toBeFalse()
        ->and(Signature::verify($header, 'body', 'secret', 1_000 + Signature::TOLERANCE + 1))->toBeFalse()
        ->and(Signature::verify('garbage', 'body', 'secret', 1_000))->toBeFalse();
});

it('accepts a signature up to the tolerance on either side of now', function () {
    $header = Signature::sign('body', 'secret', 1_000);

    expect(Signature::verify($header, 'body', 'secret', 1_000 + Signature::TOLERANCE))->toBeTrue()
        ->and(Signature::verify($header, 'body', 'secret', 1_000 - Signature::TOLERANCE))->toBeTrue()
        ->and(Signature::verify($header, 'body', 'secret', 1_000 - Signature::TOLERANCE - 1))->toBeFalse()
        ->and(Signature::verify(" {$header}\n", 'body', 'secret', 1_000))->toBeTrue()
        ->and(Signature::verify($header.'0', 'body', 'secret', 1_000))->toBeFalse()
        ->and(Signature::verify('x'.$header, 'body', 'secret', 1_000))->toBeFalse();
});

it('signs with the current time when no timestamp is given', function () {
    $this->freezeTime();

    $header = Signature::sign('body', 'secret');

    expect($header)->toStartWith('t='.now()->getTimestamp().',v1=')
        ->and(Signature::verify($header, 'body', 'secret'))->toBeTrue();

    $this->travel(Signature::TOLERANCE + 1)->seconds();

    expect(Signature::verify($header, 'body', 'secret'))->toBeFalse();
});

it('verifies GitHub webhook signatures', function () {
    $header = 'sha256='.hash_hmac('sha256', '{"ref":"refs/heads/main"}', 'secret');

    expect(Signature::verifyGitHub($header, '{"ref":"refs/heads/main"}', 'secret'))->toBeTrue()
        ->and(Signature::verifyGitHub(" {$header}\n", '{"ref":"refs/heads/main"}', 'secret'))->toBeTrue()
        ->and(Signature::verifyGitHub($header, '{}', 'secret'))->toBeFalse()
        ->and(Signature::verifyGitHub($header, '{"ref":"refs/heads/main"}', 'wrong'))->toBeFalse()
        ->and(Signature::verifyGitHub(substr($header, 7), '{"ref":"refs/heads/main"}', 'secret'))->toBeFalse()
        ->and(Signature::verifyGitHub($header.'0', '{"ref":"refs/heads/main"}', 'secret'))->toBeFalse();
});

it('labels a checkout as Composer names it', function (?array $composer, ?string $branch, ?string $tag, string $label) {
    expect(VersionLabel::resolve($composer, $branch, $tag))->toBe($label);
})->with([
    'branch alias of main' => [['extra' => ['branch-alias' => ['dev-main' => '1.x-dev']]], 'main', null, '1.x'],
    'branch named after a line' => [null, '1.3.x', null, '1.3.x'],
    'tag with a v' => [null, null, 'v3.0.0-beta.2', '3.0.0-beta.2'],
    'tag without a v' => [null, null, '2.1.0', '2.1.0'],
]);

it('asks for a label when the checkout has none', function () {
    VersionLabel::resolve(['extra' => ['branch-alias' => ['dev-main' => '1.x-dev']]], 'feature', null);
})->throws(InvalidArgumentException::class, "Can't tell which version branch [feature] publishes");

it('hides credentials in repository URLs', function () {
    expect(Puller::mask('fatal: could not read https://ghp_secret@github.com/acme/widgets.git'))
        ->toBe('fatal: could not read https://***@github.com/acme/widgets.git')
        ->and(Puller::mask('https://user:pass@example.com/repo.git'))->toBe('https://***@example.com/repo.git');
});
