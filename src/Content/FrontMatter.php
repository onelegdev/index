<?php

declare(strict_types=1);

namespace Onelegdev\Index\Content;

/**
 * A page's YAML frontmatter, validated into typed properties.
 */
final readonly class FrontMatter
{
    public const array KEYS = ['title', 'description', 'since', 'badge', 'redirect_from'];

    /**
     * @param  list<string>  $redirectFrom
     */
    public function __construct(
        public ?string $title = null,
        public ?string $description = null,
        public ?string $since = null,
        public ?string $badge = null,
        public array $redirectFrom = [],
    ) {}

    /**
     * @param  array<array-key, mixed>  $data
     *
     * @throws InvalidContent
     */
    public static function fromArray(array $data, string $file): self
    {
        foreach (array_keys($data) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw InvalidContent::unknownKey($file, (string) $key, self::KEYS);
            }
        }

        return new self(
            title: self::string($data, 'title', $file),
            description: self::string($data, 'description', $file),
            since: self::string($data, 'since', $file),
            badge: self::string($data, 'badge', $file),
            redirectFrom: self::list($data, 'redirect_from', $file),
        );
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function string(array $data, string $key, string $file): ?string
    {
        $value = $data[$key] ?? null;

        return match (true) {
            $value === null => null,
            is_string($value) => $value,
            // YAML reads `since: 1.3` as a number.
            is_int($value), is_float($value) => (string) $value,
            default => throw InvalidContent::invalidValue($file, $key, 'a string'),
        };
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    private static function list(array $data, string $key, string $file): array
    {
        $value = $data[$key] ?? [];

        if (is_string($value)) {
            return [$value];
        }

        if (! is_array($value) || ! array_is_list($value) || array_filter($value, is_string(...)) !== $value) {
            throw InvalidContent::invalidValue($file, $key, 'a string or a list of strings');
        }

        /** @var list<string> $value */
        return $value;
    }
}
