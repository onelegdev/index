<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Sources;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Onelegdev\Rubric\Versions\Version;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * One version of a project's docs, packed for delivery to a docs site:
 * every file of the version, its example snapshots, and the label and
 * revision it was published as.
 *
 * A folder bundle instead holds every version of a project that keeps its
 * versions as folders: its version is null, each file sits under its
 * version's label, and $versions holds each version's options. It replaces
 * all of the project's delivered versions; split() unpacks it.
 *
 * Encoded as gzipped JSON with base64 file contents, so it needs no zip
 * extension and survives any HTTP client or object store.
 */
final readonly class Bundle
{
    public const int FORMAT = 1;

    /** The default largest bundle a docs site reads, unpacked: 32 MiB. */
    public const int MAX_SIZE = 32 * 1024 * 1024;

    /** The options of a version that a folder bundle carries to the docs site. */
    public const array OPTIONS = ['status', 'security_until', 'aliases'];

    /**
     * @param  string|null  $version  The label, or null for a folder bundle
     * @param  array<string, string>  $files  Contents keyed by path relative to the version's docs root, or in a folder bundle to the project's, under each version's label
     * @param  string  $revision  Changes whenever any file changes: a content hash, or the commit of a pulled ref
     * @param  string|null  $ref  The git ref a pulled version came from
     * @param  array<string, array<string, mixed>>  $versions  A folder bundle's versions: their options keyed by label
     */
    public function __construct(
        public string $project,
        public ?string $version,
        public array $files,
        public string $revision,
        public ?string $ref = null,
        public ?DateTimeImmutable $createdAt = null,
        public array $versions = [],
    ) {
        foreach (array_keys($files) as $path) {
            self::assertPath((string) $path);
        }

        if ($version !== null) {
            Version::fromLabel($version, [], 'the bundle');

            if ($versions !== []) {
                throw new InvalidArgumentException('A bundle of one version holds no other versions.');
            }
        } else {
            self::assertVersions($files, $versions);
        }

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
        ] + ($this->isFolders() ? ['versions' => $this->versions] : []), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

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
            throw new InvalidArgumentException('The payload is not a Rubric bundle of format '.self::FORMAT.'.');
        }

        foreach (['project', 'revision'] as $key) {
            if (! is_string($data[$key] ?? null)) {
                throw new InvalidArgumentException("The bundle has no [{$key}].");
            }
        }

        $versions = $data['versions'] ?? null;

        if (! is_string($data['version'] ?? null) && ! is_array($versions)) {
            throw new InvalidArgumentException('The bundle has no [version].');
        }

        $options = [];

        foreach (is_array($versions) ? $versions : [] as $label => $entry) {
            if (! is_array($entry)) {
                throw new InvalidArgumentException("The options of version [{$label}] in the bundle must be a map.");
            }

            $options[(string) $label] = array_combine(array_map(strval(...), array_keys($entry)), $entry);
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
            is_string($data['version'] ?? null) ? $data['version'] : null,
            $files,
            $data['revision'],
            is_string($data['ref'] ?? null) ? $data['ref'] : null,
            $createdAt,
            $options,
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
     * Whether this is a folder bundle, holding every version of a project.
     */
    public function isFolders(): bool
    {
        return $this->version === null;
    }

    /**
     * The version, or a folder bundle's versions, for messages.
     */
    public function label(): string
    {
        return $this->version ?? implode(', ', array_keys($this->versions));
    }

    /**
     * A folder bundle unpacked into one bundle per version, keyed by label;
     * a bundle of one version as it is. Each version's revision is a hash
     * of its own files, so a version that didn't change keeps its revision.
     *
     * @return array<string, self>
     */
    public function split(): array
    {
        if ($this->version !== null) {
            return [$this->version => $this];
        }

        $bundles = [];

        foreach (array_keys($this->versions) as $label) {
            $files = [];

            foreach ($this->files as $path => $contents) {
                if (str_starts_with((string) $path, $label.'/')) {
                    $files[substr((string) $path, strlen($label) + 1)] = $contents;
                }
            }

            ksort($files, SORT_STRING);

            $bundles[$label] = new self($this->project, $label, $files, self::hash($files), $this->ref, $this->createdAt);
        }

        return $bundles;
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
     * A folder bundle names at least one version, with options a docs site
     * can read, and keeps every file under one of their labels.
     *
     * @param  array<string, string>  $files
     * @param  array<string, array<string, mixed>>  $versions
     */
    private static function assertVersions(array $files, array $versions): void
    {
        if ($versions === []) {
            throw new InvalidArgumentException('A bundle without a version must name the versions it holds.');
        }

        foreach ($versions as $label => $options) {
            $label = (string) $label;

            foreach (array_keys($options) as $key) {
                if (! in_array($key, self::OPTIONS, true)) {
                    throw new InvalidArgumentException("Unknown option [{$key}] for version [{$label}] in the bundle. Known options: ".implode(', ', self::OPTIONS).'.');
                }
            }

            Version::fromLabel($label, $options, 'the bundle');

            if (str_contains($label, '/')) {
                throw new InvalidArgumentException("The bundle version [{$label}] must be a folder name.");
            }
        }

        foreach (array_keys($files) as $path) {
            if (! isset($versions[Str::before((string) $path, '/')]) || ! str_contains((string) $path, '/')) {
                throw new InvalidArgumentException("The bundle file [{$path}] is in none of the bundle's versions.");
            }
        }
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
