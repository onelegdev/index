<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Cache;

use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository;
use JsonException;

/**
 * Keeps a value of any size in a cache store by splitting it into chunks
 * of CHUNK_BYTES. Stores limit the size of one entry (memcached to 1 MB,
 * DynamoDB to 400 KB) and refuse a larger one without an error, so a large
 * manifest, search index or page would otherwise be built again on every
 * request without anything showing.
 *
 * A small value sits in its own entry. A large one is encoded as JSON and
 * its chunks are written under a hash of the whole, before the entry that
 * names them, so a reader never joins chunks of two different values.
 * Values are plain arrays and strings, so nothing is unserialized.
 *
 * Chunks end between characters, so each is valid UTF-8 on its own. The
 * database store keeps an entry in a text column and DynamoDB as a string,
 * and both refuse one that splits a character.
 */
final class Chunked
{
    /** The largest piece of a value in one cache entry, below every store's limit. */
    public const int CHUNK_BYTES = 256 * 1024;

    /**
     * @param  array<array-key, mixed>|string  $value
     * @param  DateTimeInterface|null  $until  Null keeps it until it is forgotten
     */
    public static function put(Repository $store, string $key, array|string $value, ?DateTimeInterface $until = null): void
    {
        try {
            $payload = json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            // Text that isn't UTF-8 can't be split this way; it keeps one entry.
            $payload = '';
        }

        if (strlen($payload) <= self::CHUNK_BYTES) {
            self::forgetChunks($store, $key);
            self::write($store, $key, ['value' => $value], $until);

            return;
        }

        $hash = hash('xxh128', $payload);
        $chunks = self::split($payload);
        $previous = self::head($store, $key);

        foreach (array_chunk($chunks, 4, true) as $batch) {
            $entries = [];

            foreach ($batch as $i => $chunk) {
                $entries[self::chunkKey($key, $hash, $i)] = $chunk;
            }

            $until === null ? $store->putMany($entries) : $store->putMany($entries, $until);
        }

        self::write($store, $key, ['hash' => $hash, 'chunks' => count($chunks)], $until);

        if ($previous !== null && $previous['hash'] !== $hash) {
            $store->deleteMultiple(self::chunkKeys($key, $previous['hash'], $previous['chunks']));
        }
    }

    /**
     * The value, or null when the store doesn't have all of it.
     *
     * @return array<array-key, mixed>|string|null
     */
    public static function get(Repository $store, string $key): array|string|null
    {
        $entry = $store->get($key);

        if (! is_array($entry)) {
            return null;
        }

        if (array_key_exists('value', $entry)) {
            return is_array($entry['value']) || is_string($entry['value']) ? $entry['value'] : null;
        }

        $head = self::parse($entry);

        if ($head === null) {
            return null;
        }

        $keys = self::chunkKeys($key, $head['hash'], $head['chunks']);
        $chunks = $store->many($keys);
        $payload = '';

        foreach ($keys as $chunkKey) {
            if (! is_string($chunks[$chunkKey] ?? null)) {
                return null;
            }

            $payload .= $chunks[$chunkKey];
        }

        if (hash('xxh128', $payload) !== $head['hash']) {
            return null;
        }

        $value = json_decode($payload, true);

        return is_array($value) || is_string($value) ? $value : null;
    }

    /**
     * Splits UTF-8 text into pieces of at most CHUNK_BYTES that each end
     * between two characters, so every piece is valid UTF-8 too. Empty text
     * is one empty piece.
     *
     * @return non-empty-list<string>
     */
    public static function split(string $text): array
    {
        $pieces = [];
        $offset = 0;
        $length = strlen($text);

        while ($length - $offset > self::CHUNK_BYTES) {
            $end = $offset + self::CHUNK_BYTES;

            // A character takes at most four bytes, so it starts at most
            // three bytes back from a continuation byte (10xxxxxx).
            for ($back = 0; $back < 3 && (ord($text[$end]) & 0xC0) === 0x80; $back++) {
                $end--;
            }

            $pieces[] = substr($text, $offset, $end - $offset);
            $offset = $end;
        }

        $pieces[] = substr($text, $offset);

        return $pieces;
    }

    public static function forget(Repository $store, string $key): void
    {
        self::forgetChunks($store, $key);
        $store->forget($key);
    }

    private static function forgetChunks(Repository $store, string $key): void
    {
        $head = self::head($store, $key);

        if ($head !== null) {
            $store->deleteMultiple(self::chunkKeys($key, $head['hash'], $head['chunks']));
        }
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private static function write(Repository $store, string $key, array $entry, ?DateTimeInterface $until): void
    {
        $until === null ? $store->forever($key, $entry) : $store->put($key, $entry, $until);
    }

    /**
     * @return array{hash: string, chunks: int}|null
     */
    private static function head(Repository $store, string $key): ?array
    {
        $entry = $store->get($key);

        return is_array($entry) ? self::parse($entry) : null;
    }

    /**
     * @param  array<array-key, mixed>  $entry
     * @return array{hash: string, chunks: int}|null
     */
    private static function parse(array $entry): ?array
    {
        return is_string($entry['hash'] ?? null) && is_int($entry['chunks'] ?? null) && $entry['chunks'] > 0
            ? ['hash' => $entry['hash'], 'chunks' => $entry['chunks']]
            : null;
    }

    private static function chunkKey(string $key, string $hash, int $chunk): string
    {
        return $key.':chunk:'.$hash.':'.$chunk;
    }

    /**
     * @return list<string>
     */
    private static function chunkKeys(string $key, string $hash, int $count): array
    {
        return array_map(fn (int $chunk): string => self::chunkKey($key, $hash, $chunk), range(0, $count - 1));
    }
}
