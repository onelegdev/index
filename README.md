<div align="center">
    <h1>Rubric</h1>
</div>

<p align="center">
    <a href="https://packagist.org/packages/onelegdev/rubric"><img src="https://img.shields.io/packagist/v/onelegdev/rubric.svg?style=flat-square" alt="Packagist"></a>
    <a href="https://packagist.org/packages/onelegdev/rubric"><img src="https://img.shields.io/packagist/php-v/onelegdev/rubric.svg?style=flat-square" alt="PHP from Packagist"></a>
    <a href="https://packagist.org/packages/onelegdev/rubric"><img src="https://badge.laravel.cloud/badge/onelegdev/rubric?style=flat" alt="Laravel versions"></a>
    <a href="https://github.com/onelegdev/rubric/actions"><img alt="GitHub Workflow Status (main)" src="https://img.shields.io/github/actions/workflow/status/onelegdev/rubric/tests.yml?branch=main&label=Tests&style=flat-square"></a>
    <a href="https://packagist.org/packages/onelegdev/rubric"><img src="https://img.shields.io/packagist/dt/onelegdev/rubric.svg?style=flat-square" alt="Total Downloads"></a>
</p>

Beautiful documentation for Livewire/Laravel.

Rubric is a Livewire-native documentation engine. It renders Markdown docs inside your Laravel app, in your app's own layout, with runnable Blade and Livewire examples, several versions per project and several projects per site.

- **Pages from files.** Folders become a sidebar, numeric prefixes set the order, and frontmatter is validated.
- **Your layout.** Pages render inside `layouts::app` when it exists, or a standalone layout with a prebuilt stylesheet.
- **Live code.** Examples run beside their highlighted source, props playgrounds let readers try a component, and older versions show static snapshots.
- **Versions.** `0.x`, `1.3.x`, `2.x` and `3.0.0-beta.2` side by side, ordered as Composer orders them, with banners, aliases and a version menu that keeps the reader on the same page.
- **Kits.** Every component renders through the default Tailwind kit, Flux, or a kit of your own.
- **Search and agents.** A ⌘K search with no service to run, a Markdown twin of every page, `llms.txt`, sitemaps and an optional MCP server.
- **Docs sites.** Packages publish their docs from CI to a docs site that serves many projects, or the site pulls them from git.

Rubric requires PHP 8.3+, Laravel 12 or 13 and Livewire 4.

## Quick start

These steps give a Laravel app a page of docs at `/handbook`. Documenting a package instead? See [previewing a package's docs](#previewing-a-packages-docs).

**1. Install Rubric**

```bash
composer require onelegdev/rubric
php artisan rubric:install
```

**2. Add a project** to `config/rubric.php`:

```php
'projects' => [
    'handbook' => [
        'title' => 'Handbook',
        'prefix' => 'handbook',
        'layout' => 'rubric::layouts.standalone',
        'source' => ['driver' => 'path', 'path' => resource_path('docs/handbook')],
    ],
],
```

**3. Write a page** in `resources/docs/handbook/index.md`:

```markdown
# Handbook

Welcome.
```

Open `/handbook`. Every other `.md` file in the folder becomes a page too:

```text
resources/docs/handbook/
├── index.md                     /handbook
└── 01-getting-started/
    ├── 01-installation.md       /handbook/getting-started/installation
    └── 02-configuration.md      /handbook/getting-started/configuration
```

**4. Use your own design.** The standalone layout above works without a Node build, but has none of your app's header, footer or theme. For docs that match your site, which we recommend, [create a docs layout](docs/01-getting-started/01-installation.md#step-4-use-your-apps-design) and let your Tailwind build scan Rubric's views.

**5. Check and deploy.** Run `php artisan rubric:check` in CI to fail the build on broken links, invalid frontmatter and examples that throw. Run `php artisan optimize` on every deploy to build Rubric's caches.

The [installation guide](docs/01-getting-started/01-installation.md) explains each step and what to do when something looks wrong.

## Previewing a package's docs

A package's docs live in its `docs/` folder and are previewed in its Testbench workbench:

1. Run `composer require --dev onelegdev/rubric orchestra/testbench`, and `vendor/bin/testbench workbench:install` if the package has no workbench.
2. Write `docs/index.md`.
3. Set `workbench.start` to `/docs` in `testbench.yaml` and run `composer serve`.

The page reloads when you save. The [workbench guide](docs/01-getting-started/03-workbench-preview.md) covers the details, and [delivering docs](docs/04-serving/03-delivering-docs.md) shows how to publish them to a docs site.

## Documentation

Rubric's documentation is written with Rubric, in [`docs/`](docs). Run `composer serve` in this repository to read it rendered, with its live examples.

- [Installation](docs/01-getting-started/01-installation.md), [configuration](docs/01-getting-started/02-configuration.md) and [workbench preview](docs/01-getting-started/03-workbench-preview.md)
- [Pages and navigation](docs/02-writing-docs/01-pages-and-navigation.md), [frontmatter](docs/02-writing-docs/02-frontmatter.md), [Markdown](docs/02-writing-docs/03-markdown.md) and [versions](docs/02-writing-docs/04-versions.md)
- [Live code](docs/02-writing-docs/05-live-code.md), [playgrounds](docs/02-writing-docs/06-playgrounds.md) and [components](docs/02-writing-docs/07-components.md)
- [Kits](docs/03-customizing/01-kits.md)
- [Search](docs/04-serving/01-search.md), [agents and SEO](docs/04-serving/02-agents-and-seo.md), [delivering docs](docs/04-serving/03-delivering-docs.md) and the [package workflow](docs/04-serving/04-package-workflow.md)
- [Commands](docs/05-reference/01-commands.md)

## Testing

```bash
composer test
```

Line coverage needs PCOV or Xdebug, and fails below 94%:

```bash
composer test:coverage
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for the release notes.

## Contributing

Thank you for considering contributing to Rubric! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Oneleggedswede](https://github.com/onelegdev)
- [All Contributors](../../contributors)

## License

Rubric is open-sourced software licensed under the [MIT license](LICENSE.md).
