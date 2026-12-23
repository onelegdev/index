<?php

declare(strict_types=1);

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Onelegdev\Rubric\Cache\Chunked;

/**
 * An array store that lists its keys and the size of its largest entry.
 */
function chunkedStore(): ArrayStore
{
    return new class extends ArrayStore
    {
        public int $largest = 0;

        public function put($key, $value, $seconds)
        {
            $this->largest = max($this->largest, strlen(serialize($value)));

            return parent::put($key, $value, $seconds);
        }

        /** @return list<string> */
        public function keys(): array
        {
            return array_map(strval(...), array_keys($this->storage));
        }
    };
}

it('keeps a small value in one entry', function () {
    $store = chunkedStore();
    Chunked::put(new Repository($store), 'key', ['a' => 'b']);

    expect(Chunked::get(new Repository($store), 'key'))->toBe(['a' => 'b'])
        ->and($store->keys())->toBe(['key']);
});

it('splits a large value into entries no larger than a chunk', function () {
    $store = chunkedStore();
    $value = ['text' => str_repeat('Lörem ipsum. ', 200_000), 'count' => 3, 'none' => null];

    Chunked::put(new Repository($store), 'key', $value);

    expect(Chunked::get(new Repository($store), 'key'))->toBe($value)
        ->and($store->largest)->toBeLessThan(Chunked::CHUNK_BYTES + 1024)
        ->and(count($store->keys()))->toBeGreaterThan(5);
});

it('splits text only between characters', function () {
    $pattern = 'å—⌘😀';

    // Across these offsets, a chunk boundary lands on every byte of a
    // character of two, three and four bytes.
    foreach (range(0, strlen($pattern) - 1) as $offset) {
        $text = str_repeat('x', $offset).str_repeat($pattern, 50_000);
        $pieces = Chunked::split($text);

        expect(implode('', $pieces))->toBe($text)
            ->and($pieces)->toHaveCount(3);

        foreach ($pieces as $piece) {
            expect(mb_check_encoding($piece, 'UTF-8'))->toBeTrue()
                ->and(strlen($piece))->toBeLessThanOrEqual(Chunked::CHUNK_BYTES);
        }
    }

    expect(Chunked::split(''))->toBe(['']);
});

it('writes every chunk as valid UTF-8, which a database store needs', function () {
    $store = chunkedStore();
    // The JSON starts with a quote, so a chunk of whole bytes ends inside an å.
    $value = str_repeat('å', Chunked::CHUNK_BYTES);

    Chunked::put(new Repository($store), 'key', $value);

    expect(Chunked::get(new Repository($store), 'key'))->toBe($value)
        ->and($store->keys())->toHaveCount(4);

    foreach ($store->keys() as $key) {
        expect(mb_check_encoding(serialize($store->get($key)), 'UTF-8'))->toBeTrue();
    }
});

it('has no value when the store lost one of its chunks', function () {
    $store = chunkedStore();
    Chunked::put(new Repository($store), 'key', str_repeat('x', 3 * Chunked::CHUNK_BYTES));

    $store->forget(collect($store->keys())->first(fn (string $key): bool => str_ends_with($key, ':1')));

    expect(Chunked::get(new Repository($store), 'key'))->toBeNull();
});

it('removes the chunks of the value it replaces or forgets', function () {
    $store = chunkedStore();
    $cache = new Repository($store);

    Chunked::put($cache, 'key', str_repeat('a', 3 * Chunked::CHUNK_BYTES));
    Chunked::put($cache, 'key', str_repeat('b', 2 * Chunked::CHUNK_BYTES));

    expect($store->keys())->toHaveCount(4)
        ->and(Chunked::get($cache, 'key'))->toBe(str_repeat('b', 2 * Chunked::CHUNK_BYTES));

    Chunked::put($cache, 'key', 'small');

    expect($store->keys())->toBe(['key']);

    Chunked::put($cache, 'key', str_repeat('c', 2 * Chunked::CHUNK_BYTES));
    Chunked::forget($cache, 'key');

    expect($store->keys())->toBe([]);
});

it('keeps text that is not UTF-8 in one entry', function () {
    $store = chunkedStore();
    $value = str_repeat("\xff", 2 * Chunked::CHUNK_BYTES);

    Chunked::put(new Repository($store), 'key', $value);

    expect(Chunked::get(new Repository($store), 'key'))->toBe($value)
        ->and($store->keys())->toBe(['key']);
});
