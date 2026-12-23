<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

use Onelegdev\Rubric\Content\InvalidContent;

/**
 * One declared prop of a playground, and the values a reader may give it.
 */
final readonly class PlaygroundProp
{
    public const array KEYS = ['type', 'options', 'default', 'max', 'description'];

    public const int MAX_TEXT = 100;

    /**
     * @param  list<string>  $options  The choices of a select
     */
    public function __construct(
        public string $name,
        public PropType $type,
        public string|bool $default,
        public array $options = [],
        public int $max = self::MAX_TEXT,
        public ?string $description = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $declaration
     *
     * @throws InvalidContent
     */
    public static function fromDeclaration(string $name, array $declaration, string $file): self
    {
        if (preg_match('/^[a-z][\w-]*$/i', $name) !== 1) {
            throw new InvalidContent("[{$name}] in [{$file}] is not a valid prop name.");
        }

        foreach (array_keys($declaration) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw new InvalidContent("Unknown key [{$key}] for the prop [{$name}] in [{$file}]. Known keys: ".implode(', ', self::KEYS).'.');
            }
        }

        $type = is_string($declaration['type'] ?? null) ? PropType::tryFrom($declaration['type']) : null;

        if ($type === null) {
            throw new InvalidContent("The prop [{$name}] in [{$file}] needs a type: ".implode(', ', array_column(PropType::cases(), 'value')).'.');
        }

        $description = $declaration['description'] ?? null;
        $description = is_string($description) && $description !== '' ? $description : null;

        return match ($type) {
            PropType::Select => self::select($name, $declaration, $description, $file),
            PropType::Boolean => new self($name, $type, (bool) ($declaration['default'] ?? false), description: $description),
            PropType::Text => self::text($name, $declaration, $description, $file),
        };
    }

    /**
     * The value a reader asked for when it fits the declaration, else the default.
     */
    public function accept(mixed $value): string|bool
    {
        return match ($this->type) {
            PropType::Boolean => is_bool($value) ? $value : (in_array($value, ['1', 1, 'true'], true) ? true : (in_array($value, ['0', 0, 'false', ''], true) ? false : $this->default)),
            PropType::Select => is_string($value) && in_array($value, $this->options, true) ? $value : $this->default,
            PropType::Text => is_string($value) && mb_strlen($value) <= $this->max ? $value : $this->default,
        };
    }

    /**
     * @param  array<array-key, mixed>  $declaration
     */
    private static function select(string $name, array $declaration, ?string $description, string $file): self
    {
        $options = $declaration['options'] ?? null;

        if (! is_array($options) || $options === [] || ! array_is_list($options)) {
            throw new InvalidContent("The select prop [{$name}] in [{$file}] needs a list of options.");
        }

        $options = array_map(static fn (mixed $option): string => is_scalar($option) ? (string) $option : throw new InvalidContent("The options of [{$name}] in [{$file}] must be strings."), $options);
        $default = $declaration['default'] ?? $options[0];

        if (! is_scalar($default) || ! in_array((string) $default, $options, true)) {
            throw new InvalidContent("The default of [{$name}] in [{$file}] must be one of its options.");
        }

        return new self($name, PropType::Select, (string) $default, $options, description: $description);
    }

    /**
     * @param  array<array-key, mixed>  $declaration
     */
    private static function text(string $name, array $declaration, ?string $description, string $file): self
    {
        $max = $declaration['max'] ?? self::MAX_TEXT;
        $default = $declaration['default'] ?? '';

        if (! is_int($max) || $max < 1 || $max > 1000) {
            throw new InvalidContent("The max of [{$name}] in [{$file}] must be a number from 1 to 1000.");
        }

        if (! is_scalar($default) || mb_strlen((string) $default) > $max) {
            throw new InvalidContent("The default of [{$name}] in [{$file}] must be text of at most {$max} characters.");
        }

        return new self($name, PropType::Text, (string) $default, max: $max, description: $description);
    }
}
