<?php

declare(strict_types=1);

namespace Onelegdev\Index\Sources;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;
use Onelegdev\Index\Versions\Version;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * One version of a project's docs, packed for delivery to a docs site:
 * every file of the version, its example snapshots, and the label and
 * revision it was published as.
 *
 * Encoded as gzipped JSON with base64 file contents, so it needs no zip
 * extension and survives any HTTP client or object store.
 */
final readonly class Bundle
{
    public const int FORMAT = 1;

    /** The default largest bundle a docs site reads, unpacked: 32 MiB. */
    public const int MAX_SIZE = 32 * 1024 * 1024;

    /**
     * @param  array<string, string>  $files  Contents keyed by path relative to the version's docs root
     * @param  string  $revision  Changes whenever any file changes: a content hash, or the commit of a pulled ref
     * @param  string|null  $ref  The git ref a pulled version came from
     */
    public function __construct(
        public string $project,
        public string $version,
        public array $files,
        public string $revision,
        public ?string $ref = null,
        public ?DateTimeImmutable $createdAt = null,
    ) {
        foreach (array_keys($files) as $path) {
            self::assertPath((string) $path);
        }

        Version::fromLabel($version, [], 'the bundle');

        if (preg_match('/^[\w.-]{1,64}$/', $revision) !== 1) {
            throw new InvalidArgumentException("The bundle revision [{$revision}] must be up to 64 letters, digits, dots, dashes or underscores.");
        }

        if (preg_match('/^[\w.-]+$/', $project) !== 1) {
            throw new InvalidArgumentException("The bundle project [{$project}] is not a project handle.");
        }
    }

    /**
     * Packs the files of a docs folder, plus any extra files such as fresh
     * snapshots. The revision is a hash of the contents unless given.
     *
     * @param  array<string, string>  $extra  Contents keyed by path, replacing files of the same path
     */
    public static function fromSource(Source $source, string $project, string $version, array $extra = [], ?string $revision = null, ?string $ref = null): self
    {
        $files = [];

        foreach ($source->files() as $file) {
            $files[$file] = $source->get($file);
        }

        $files = [...$files, ...$extra];
        ksort($files, SORT_STRING);

        return new self($project, $version, $files, $revision ?? self::hash($files), $ref, new DateTimeImmutable);
    }

    /**
     * @param  array<string, string>  $files
     */
    public static function hash(array $files): string
    {
        ksort($files, SORT_STRING);

        $context = hash_init('xxh128');

        foreach ($files as $path => $contents) {
            hash_update($context, $path."\0".strlen($contents)."\0".$contents);
        }

        return hash_final($context);
    }

    public function encode(): string
    {
        $json = json_encode([
            'format' => self::FORMAT,
            'project' => $this->project,
            'version' => $this->version,
            'revision' => $this->revision,
            'ref' => $this->ref,
            'created_at' => ($this->createdAt ?? new DateTimeImmutable)->format(DateTimeInterface::ATOM),
            'files' => array_map(base64_encode(...), $this->files),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return (string) gzencode($json, 6);
    }

    /**
     * @param  int  $maxSize  The largest bundle to unpack, in bytes of JSON, so a small gzip bomb can't fill the memory
     *
     * @throws BundleTooLargeException when the payload, packed or unpacked, is larger than $maxSize
     * @throws InvalidArgumentException when the payload is not a bundle
     */
    public static function decode(string $payload, int $maxSize = self::MAX_SIZE): self
    {
        $json = self::inflate($payload, $maxSize);
        $data = is_string($json) ? json_decode($json, true) : null;
        unset($json);

        if (! is_array($data) || ($data['format'] ?? null) !== self::FORMAT) {
            throw new InvalidArgumentException('The payload is not an Index bundle of format '.self::FORMAT.'.');
        }

        foreach (['project', 'version', 'revision'] as $key) {
            if (! is_string($data[$key] ?? null)) {
                throw new InvalidArgumentException("The bundle has no [{$key}].");
            }
        }

        $files = [];

        foreach (is_array($data['files'] ?? null) ? $data['files'] : [] as $path => $contents) {
            $decoded = is_string($contents) ? base64_decode($contents, true) : false;

            if ($decoded === false) {
                throw new InvalidArgumentException("The bundle file [{$path}] is not base64 encoded.");
            }

            $files[(string) $path] = $decoded;
        }

        try {
            $createdAt = is_string($data['created_at'] ?? null) ? new DateTimeImmutable($data['created_at']) : null;
        } catch (Exception) {
            $createdAt = null;
        }

        return new self(
            $data['project'],
            $data['version'],
            $files,
            $data['revision'],
            is_string($data['ref'] ?? null) ? $data['ref'] : null,
            $createdAt,
        );
    }

    /**
     * Unpacks gzip a little at a time and stops as soon as the output
     * passes $maxSize, rather than unpacking everything first as
     * gzdecode() does.
     *
     * @throws BundleTooLargeException
     */
    private static function inflate(string $payload, int $maxSize): ?string
    {
        if (strlen($payload) > $maxSize) {
            throw BundleTooLargeException::of($maxSize);
        }

        $context = @inflate_init(ZLIB_ENCODING_GZIP);

        if ($context === false) {
            return null;
        }

        $json = '';

        // Small input chunks bound how far one call can overshoot: gzip
        // unpacks at most about 1,000 bytes per byte.
        foreach (str_split($payload, 4096) as $chunk) {
            $piece = @inflate_add($context, $chunk, ZLIB_SYNC_FLUSH);

            if ($piece === false) {
                return null;
            }

            $json .= $piece;

            if (strlen($json) > $maxSize) {
                throw BundleTooLargeException::of($maxSize);
            }
        }

        // Every byte went in with a flush, so a whole payload has ended.
        return inflate_get_status($context) === ZLIB_STREAM_END ? $json : null;
    }

    /**
     * Whether the docs.yaml at the bundle's root declares version folders,
     * so the bundle holds several versions instead of one. A docs.yaml that
     * can't be read declares nothing here: the loader reports it.
     */
    public function declaresVersions(): bool
    {
        if (! isset($this->files['docs.yaml'])) {
            return false;
        }

        try {
            $data = Yaml::parse($this->files['docs.yaml']);
        } catch (ParseException) {
            return false;
        }

        return is_array($data) && ($data['versions'] ?? null) !== null;
    }

    /**
     * Paths stay inside the docs root: relative, forward slashes, no `..`.
     */
    private static function assertPath(string $path): void
    {
        $segments = explode('/', $path);

        if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0") || str_starts_with($path, '/')
            || preg_match('/^[a-z]:/i', $path) === 1 || in_array('..', $segments, true) || in_array('', $segments, true)) {
            throw new InvalidArgumentException("The bundle file [{$path}] must be a relative path inside the docs folder.");
        }
    }
}
