<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Onelegdev\Index\Sources\PathSource;
use Onelegdev\Index\Tests\TestCase;

afterEach(function () {
    File::deleteDirectory($this->docs);
});

beforeEach(function () {
    $this->docs = docsFolder(['index.md' => '# Home', 'guide/intro.md' => '# Intro']);
});

it('lists files relative to the root with forward slashes', function () {
    expect((new PathSource($this->docs))->files())->toBe(['guide/intro.md', 'index.md']);
});

it('reads files and reports missing ones', function () {
    $source = new PathSource($this->docs);

    expect($source->get('guide/intro.md'))->toBe('# Intro')
        ->and($source->exists('guide/intro.md'))->toBeTrue()
        ->and($source->exists('missing.md'))->toBeFalse()
        ->and(fn () => $source->get('missing.md'))->toThrow(RuntimeException::class);
});

it('changes its fingerprint when a file is added, edited or removed', function () {
    $source = new PathSource($this->docs);
    $fingerprints = [$source->fingerprint()];

    file_put_contents($this->docs.'/new.md', '# New');
    $fingerprints[] = $source->fingerprint();

    file_put_contents($this->docs.'/index.md', '# Home, edited');
    $fingerprints[] = $source->fingerprint();

    unlink($this->docs.'/new.md');
    $fingerprints[] = $source->fingerprint();

    expect(array_unique($fingerprints))->toHaveCount(4)
        ->and($source->fingerprint())->toBe($fingerprints[3]);
});

it('treats a missing root as empty', function () {
    expect((new PathSource(TestCase::fixture('missing')))->files())->toBe([]);
});

it('lists its visible folders and roots itself at one', function () {
    File::ensureDirectoryExists($this->docs.'/_partials');
    File::ensureDirectoryExists($this->docs.'/.git');

    $source = new PathSource($this->docs.'/');

    expect($source->folders())->toBe(['guide'])
        ->and($source->folder('/guide/')->files())->toBe(['intro.md'])
        ->and($source->folder('guide')->root)->toBe(str_replace('\\', '/', $this->docs).'/guide');
});
