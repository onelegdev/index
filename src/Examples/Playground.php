<?php

declare(strict_types=1);

namespace Onelegdev\Rubric\Examples;

use Onelegdev\Rubric\Content\InvalidContent;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * A component and the props a reader may change, declared in a YAML file
 * in the version's `examples/` folder:
 *
 *     component: widgets::button
 *     props:
 *       variant: { type: select, options: [primary, secondary], default: primary }
 *       disabled: { type: boolean }
 *       slot: { type: text, default: Save, max: 40 }
 *
 * A prop named `slot` fills the component's slot. Readers change values,
 * never code: every value is checked against its declaration.
 */
final readonly class Playground
{
    public const array KEYS = ['component', 'props'];

    public const string SLOT = 'slot';

    /**
     * @param  string  $name  The file name without `.yaml`
     * @param  list<PlaygroundProp>  $props
     */
    public function __construct(
        public string $name,
        public string $component,
        public array $props,
    ) {}

    /**
     * @throws InvalidContent
     */
    public static function parse(string $name, string $yaml, string $file): self
    {
        try {
            $declaration = Yaml::parse($yaml);
        } catch (ParseException $exception) {
            throw new InvalidContent("[{$file}] is not valid YAML: {$exception->getMessage()}");
        }

        if (! is_array($declaration)) {
            throw new InvalidContent("[{$file}] must declare a component and its props.");
        }

        foreach (array_keys($declaration) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                throw new InvalidContent("Unknown key [{$key}] in [{$file}]. Known keys: ".implode(', ', self::KEYS).'.');
            }
        }

        $component = $declaration['component'] ?? null;

        if (! is_string($component) || preg_match('/^[\w-]+(::[\w.-]+|[\w.:-]*)$/', $component) !== 1) {
            throw new InvalidContent("[{$file}] needs a [component], named as in <x-…>, such as widgets::button.");
        }

        $props = [];

        foreach (is_array($declaration['props'] ?? null) ? $declaration['props'] : [] as $prop => $options) {
            $props[] = PlaygroundProp::fromDeclaration((string) $prop, is_array($options) ? $options : [], $file);
        }

        return new self($name, $component, $props);
    }

    /**
     * Every prop's default value.
     *
     * @return array<string, string|bool>
     */
    public function defaults(): array
    {
        return $this->accept([]);
    }

    /**
     * The values a reader gave, each replaced by its default when it does
     * not fit the declaration. Undeclared keys are dropped.
     *
     * @param  array<array-key, mixed>  $values
     * @return array<string, string|bool>
     */
    public function accept(array $values): array
    {
        $accepted = [];

        foreach ($this->props as $prop) {
            $accepted[$prop->name] = array_key_exists($prop->name, $values) ? $prop->accept($values[$prop->name]) : $prop->default;
        }

        return $accepted;
    }

    /**
     * Blade that renders the component. Values are never written into it:
     * they are bound from `$values`, so a reader's text stays text.
     */
    public function blade(): string
    {
        $attributes = '';

        foreach ($this->props as $prop) {
            if ($prop->name !== self::SLOT) {
                $attributes .= " :{$prop->name}=\"\$values['{$prop->name}']\"";
            }
        }

        $slot = $this->prop(self::SLOT) === null ? '' : "{{ \$values['".self::SLOT."'] }}";

        return "<x-{$this->component}{$attributes}>{$slot}</x-{$this->component}>";
    }

    /**
     * How a reader would write the component with these values.
     *
     * @param  array<string, string|bool>  $values
     */
    public function usage(array $values): string
    {
        $attributes = '';
        $values = $this->accept($values);

        foreach ($this->props as $prop) {
            $value = $values[$prop->name];

            if ($prop->name === self::SLOT || $value === false || $value === '') {
                continue;
            }

            $attributes .= $value === true ? " {$prop->name}" : ' '.$prop->name.'="'.e($value).'"';
        }

        $slot = $values[self::SLOT] ?? '';

        return $slot === '' || $slot === false
            ? "<x-{$this->component}{$attributes} />"
            : "<x-{$this->component}{$attributes}>".e((string) $slot)."</x-{$this->component}>";
    }

    public function prop(string $name): ?PlaygroundProp
    {
        foreach ($this->props as $prop) {
            if ($prop->name === $name) {
                return $prop;
            }
        }

        return null;
    }
}
