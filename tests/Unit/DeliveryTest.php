<?php

declare(strict_types=1);

use Onelegdev\Index\Delivery\Puller;
use Onelegdev\Index\Delivery\Signature;
use Onelegdev\Index\Delivery\VersionLabel;
use Onelegdev\Index\Sources\Bundle;
use Onelegdev\Index\Sources\BundleSource;
use Onelegdev\Index\Sources\BundleTooLargeException;
use Onelegdev\Index\Sources\PathSource;
use Onelegdev\Index\Tests\TestCase;

it('packs a docs folder into a bundle and back', function () {
    $bundle = Bundle::fromSource(new PathSource(TestCase::fixture('widgets/2.x')), 'widgets', '2.x', ['.snapshots/extra.html' => '<p>Extra</p>']);
    $decoded = Bundle::decode($bundle->encode());

    expect($decoded->project)->toBe('widgets')
        ->and($decoded->version)->toBe('2.x')
        ->and($decoded->revision)->toBe($bundle->revision)
        ->and($decoded->files)->toBe($bundle->files)
        ->and($decoded->files)->toHaveKeys(['index.md', 'examples/counter.blade.php', '.snapshots/extra.html']);
});

it('gives a bundle a revision that changes with its contents', function () {
    $files = ['index.md' => '# Home'];

    expect(Bundle::hash($files))->toBe(Bundle::hash($files))
        ->not->toBe(Bundle::hash(['index.md' => '# Home!']))
        ->not->toBe(Bundle::hash(['other.md' => '# Home']));
});

it('refuses bundles with paths outside the docs folder', function (string $path) {
    new Bundle('widgets', '2.x', [$path => 'x'], 'abc');
})->throws(InvalidArgumentException::class, 'must be a relative path inside the docs folder')
    ->with(['../escape.md', '/etc/passwd', 'a/../../b.md', 'C:/windows.md', 'a\\b.md', 'a//b.md']);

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
})->throws(InvalidArgumentException::class, 'is not an Index bundle')->with([
    'truncated' => fn () => substr((new Bundle('widgets', '2.x', ['index.md' => '# Home'], 'rev1'))->encode(), 0, -12),
    'empty' => '',
]);

it('reads a bundle as a docs folder', function () {
    $source = new BundleSource(new Bundle('widgets', '2.x', [
        'index.md' => '# Home',
        'guide/intro.md' => '# Intro',
        '_partials/x.md' => 'x',
    ], 'rev1'));

    expect($source->files())->toBe(['_partials/x.md', 'guide/intro.md', 'index.md'])
        ->and($source->folders())->toBe(['guide'])
        ->and($source->get('guide/intro.md'))->toBe('# Intro')
        ->and($source->folder('guide')->files())->toBe(['intro.md'])
        ->and($source->folder('guide')->exists('intro.md'))->toBeTrue()
        ->and($source->fingerprint())->toBe('rev1')
        ->and($source->folder('guide')->fingerprint())->not->toBe('rev1');
});

it('signs webhook requests with a timestamp', function () {
    $header = Signature::sign('body', 'secret', 1_000);

    expect(Signature::verify($header, 'body', 'secret', 1_100))->toBeTrue()
        ->and(Signature::verify($header, 'other', 'secret', 1_100))->toBeFalse()
        ->and(Signature::verify($header, 'body', 'wrong', 1_100))->toBeFalse()
        ->and(Signature::verify($header, 'body', 'secret', 1_000 + Signature::TOLERANCE + 1))->toBeFalse()
        ->and(Signature::verify('garbage', 'body', 'secret', 1_000))->toBeFalse();
});

it('verifies GitHub webhook signatures', function () {
    $header = 'sha256='.hash_hmac('sha256', '{"ref":"refs/heads/main"}', 'secret');

    expect(Signature::verifyGitHub($header, '{"ref":"refs/heads/main"}', 'secret'))->toBeTrue()
        ->and(Signature::verifyGitHub($header, '{}', 'secret'))->toBeFalse();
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
