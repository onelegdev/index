---
description: Let readers change a component's props and see the result.
---

# Playgrounds

A playground renders one of your Blade components with controls for the props you declare. Readers change values, never code: every value is checked against its declaration before the component renders.

<x-rubric::playground file="callout" />

Use a playground when a component has options worth trying. To show one particular use of it, write a [live example](/docs/writing-docs/live-code#live-examples) instead. Playgrounds need a [trusted project](/docs/getting-started/configuration#trust).

## Declaring a playground

Add a YAML file to the version's `examples/` folder:

```yaml title="examples/button.yaml"
component: widgets::button
props:
  variant:
    type: select
    options: [primary, secondary, danger]
    default: primary
    description: How prominent the action is.
  disabled:
    type: boolean
    description: Whether the button can be pressed.
  slot:
    type: text
    default: Save
    max: 40
    description: The button's label.
```

Then place it on a line of its own:

```markdown
<x-rubric::playground file="button" />
```

`component` is named as you write it in a tag, without `x-`. A prop named `slot` fills the component's slot.

| Type | Control | Keys |
|---|---|---|
| `select` | A list of options | `options`, `default` (the first option when left out) |
| `boolean` | A switch | `default` (`false` when left out) |
| `text` | A short text field | `default`, `max` (100 when left out, at most 1000) |

Every prop can also have a `description`, shown in the props table below the playground. `rubric:check` fails on a declaration with an unknown key, a missing type or a default that isn't allowed.

## Safety

The component and its props come from your docs; only the values come from the reader. Values are bound to the component rather than written into Blade, text is escaped like any `{{ }}` output, and a value that doesn't fit its declaration falls back to the default.

## Versions that aren't installed

A playground needs the version's code, so it runs live only where examples do ([live code](/docs/writing-docs/live-code)). Other versions and untrusted projects show the props table and the component's default usage instead.
