<?php

declare(strict_types=1);

use Onelegdev\Rubric\Content\InvalidContent;
use Onelegdev\Rubric\Examples\Playground;
use Onelegdev\Rubric\Examples\PropType;

function declaration(string $yaml): Playground
{
    return Playground::parse('button', $yaml, 'examples/button.yaml');
}

it('reads a component and its props', function () {
    $playground = declaration(<<<'YAML'
        component: widgets::button
        props:
          variant: { type: select, options: [primary, danger], description: How prominent. }
          disabled: { type: boolean, default: true }
          slot: { type: text, default: Save, max: 10 }
        YAML);

    expect($playground->component)->toBe('widgets::button')
        ->and(array_map(fn ($prop) => $prop->type, $playground->props))->toBe([PropType::Select, PropType::Boolean, PropType::Text])
        ->and($playground->prop('variant')?->description)->toBe('How prominent.')
        ->and($playground->defaults())->toBe(['variant' => 'primary', 'disabled' => true, 'slot' => 'Save']);
});

it('accepts only values that fit the declaration', function () {
    $playground = declaration("component: widgets::button\nprops:\n  variant: { type: select, options: [primary, danger] }\n  disabled: { type: boolean }\n  slot: { type: text, max: 5 }");

    expect($playground->accept(['variant' => 'danger', 'disabled' => '1', 'slot' => 'Hi', 'other' => 'x']))
        ->toBe(['variant' => 'danger', 'disabled' => true, 'slot' => 'Hi'])
        ->and($playground->accept(['variant' => 'ghost', 'disabled' => ['x'], 'slot' => 'Too long']))
        ->toBe(['variant' => 'primary', 'disabled' => false, 'slot' => '']);
});

it('reads booleans as a form sends them', function (mixed $value, bool $expected) {
    $on = declaration("component: widgets::button\nprops:\n  disabled: { type: boolean, default: true }");
    $off = declaration("component: widgets::button\nprops:\n  disabled: { type: boolean }");

    expect($on->accept(['disabled' => $value])['disabled'])->toBe($expected)
        ->and($off->accept(['disabled' => $value])['disabled'])->toBe($expected);
})->with([
    'true' => [true, true],
    'false' => [false, false],
    'one' => ['1', true],
    'integer one' => [1, true],
    'word true' => ['true', true],
    'zero' => ['0', false],
    'integer zero' => [0, false],
    'word false' => ['false', false],
    'empty' => ['', false],
]);

it('keeps the default for a boolean it cannot read', function (mixed $value) {
    $on = declaration("component: widgets::button\nprops:\n  disabled: { type: boolean, default: true }");
    $off = declaration("component: widgets::button\nprops:\n  disabled: { type: boolean }");

    expect($on->accept(['disabled' => $value])['disabled'])->toBeTrue()
        ->and($off->accept(['disabled' => $value])['disabled'])->toBeFalse();
})->with(['yes' => 'yes', 'two' => 2, 'null' => null, 'list' => [['1']]]);

it('counts text length in characters, up to and including the maximum', function () {
    $playground = declaration("component: widgets::button\nprops:\n  slot: { type: text, default: Hej, max: 3 }\n  variant: { type: select, options: ['1', '2'], default: '2' }");

    expect($playground->accept(['slot' => 'åäö'])['slot'])->toBe('åäö')
        ->and($playground->accept(['slot' => 'åäöx'])['slot'])->toBe('Hej')
        ->and($playground->accept(['slot' => 123])['slot'])->toBe('Hej')
        ->and($playground->accept(['variant' => 1])['variant'])->toBe('2')
        ->and($playground->accept(['variant' => '1'])['variant'])->toBe('1');
});

it('binds values instead of writing them into Blade', function () {
    $playground = declaration("component: widgets::button\nprops:\n  variant: { type: select, options: [primary] }\n  slot: { type: text }");

    expect($playground->blade())->toBe("<x-widgets::button :variant=\"\$values['variant']\">{{ \$values['slot'] }}</x-widgets::button>");
});

it('writes usage as a reader would', function () {
    $playground = declaration("component: widgets::button\nprops:\n  variant: { type: select, options: [primary, danger] }\n  disabled: { type: boolean }\n  label: { type: text }\n  slot: { type: text }");

    expect($playground->usage(['variant' => 'danger', 'disabled' => true, 'label' => 'a"b']))
        ->toBe('<x-widgets::button variant="danger" disabled label="a&quot;b" />')
        ->and($playground->usage(['slot' => 'Save']))->toBe('<x-widgets::button variant="primary">Save</x-widgets::button>');
});

it('rejects invalid declarations', function (string $yaml, string $message) {
    expect(fn () => declaration($yaml))->toThrow(InvalidContent::class, $message);
})->with([
    'bad yaml' => ['component: [', 'is not valid YAML'],
    'not a map' => ['just text', 'must declare a component'],
    'unknown key' => ["component: x\nslots: []", 'Unknown key [slots]'],
    'no component' => ['props: {}', 'needs a [component]'],
    'component with blade' => ['component: "button {{ 1 }}"', 'needs a [component]'],
    'bad prop name' => ["component: x\nprops:\n  '1a': { type: text }", 'is not a valid prop name'],
    'unknown prop key' => ["component: x\nprops:\n  a: { type: text, values: [] }", 'Unknown key [values] for the prop [a]'],
    'no type' => ["component: x\nprops:\n  a: {}", 'needs a type'],
    'select without options' => ["component: x\nprops:\n  a: { type: select }", 'needs a list of options'],
    'select default not an option' => ["component: x\nprops:\n  a: { type: select, options: [b], default: c }", 'must be one of its options'],
    'text max' => ["component: x\nprops:\n  a: { type: text, max: 0 }", 'must be a number from 1 to 1000'],
    'text default too long' => ["component: x\nprops:\n  a: { type: text, max: 2, default: abc }", 'at most 2 characters'],
]);
