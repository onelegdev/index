---
title: Workbench preview
description: Preview a package's docs with composer serve.
---

# Workbench preview

Package authors can preview their docs in the Testbench workbench without configuring anything:

1. Add `onelegdev/rubric` as a dev dependency of the package.
2. Set `workbench.start` to `/docs` in `testbench.yaml`.
3. Run `composer serve`.

```yaml title="testbench.yaml"
workbench:
  start: '/docs'
```

When Testbench is running and no projects are configured, Rubric registers one from the package's `docs/` folder at `/docs`, named after the package in `composer.json`, using the standalone layout.

## Live reload

In the `local` environment each page polls a fingerprint of the docs folder through Livewire. When you save a file, the page reloads through `wire:navigate`, or fully when the sidebar changed. There's no Node process or file watcher.

These docs are previewed exactly this way: run `composer serve` in Rubric's own repository.
