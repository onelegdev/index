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

## Installation

You can install the package via Composer:

```bash
composer require onelegdev/rubric
```

Run the installer:

```bash
php artisan rubric:install
```

It publishes `config/rubric.php`, checks the layout your pages will render in and prints the Tailwind `@source` line for your stylesheet.

The views, translations and prebuilt stylesheet can be published with the `rubric-views`, `rubric-lang` and `rubric-assets` tags, or all at once with `index`.

## Usage

Add a project to `config/rubric.php` and point it at a folder of Markdown files:

```php
'projects' => [
    'handbook' => [
        'title' => 'Handbook',
        'prefix' => 'handbook',
        'source' => ['driver' => 'path', 'path' => resource_path('docs/handbook')],
    ],
],
```

Create `resources/docs/handbook/index.md`, and `/handbook` renders it inside your app's layout. Every other `.md` file in the folder becomes a page:

```text
resources/docs/handbook/
├── index.md                     /handbook
└── 01-getting-started/
    ├── 01-installation.md       /handbook/getting-started/installation
    └── 02-configuration.md      /handbook/getting-started/configuration
```

Inside your own layout, your Tailwind build must scan Rubric's views. `rubric:install` prints this line, relative to `resources/css/app.css`:

```css
@source "../../vendor/onelegdev/rubric/resources/views";
```

Link to a page from anywhere in your app:

```php
use Onelegdev\Rubric\Facades\Rubric;

Rubric::url('handbook', 'getting-started/installation');
```

Run `php artisan rubric:check` in CI to fail the build on broken links, invalid frontmatter and examples that throw. `php artisan optimize` builds Rubric's caches.

### Previewing a package's docs

Add `onelegdev/rubric` as a dev dependency of your package, keep your docs in `docs/`, set `workbench.start` to `/docs` in `testbench.yaml` and run `composer serve`. Rubric registers the folder at `/docs` and reloads the page when you save.

## Documentation

Rubric's documentation is written with Rubric, in [`docs/`](docs). Run `composer serve` in this repository to read it rendered, with its live examples.

- [Installation](docs/01-getting-started/01-installation.md) and [configuration](docs/01-getting-started/02-configuration.md)
- [Pages and navigation](docs/02-writing-docs/01-pages-and-navigation.md), [Markdown](docs/02-writing-docs/03-markdown.md) and [versions](docs/02-writing-docs/04-versions.md)
- [Live code](docs/02-writing-docs/05-live-code.md) and [playgrounds](docs/02-writing-docs/06-playgrounds.md)
- [Kits](docs/03-customizing/01-kits.md)
- [Search](docs/04-serving/01-search.md), [agents and SEO](docs/04-serving/02-agents-and-seo.md) and [delivering docs](docs/04-serving/03-delivering-docs.md)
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

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Thank you for considering contributing to Rubric! Please review our [contributing guide](.github/CONTRIBUTING.md) to get started.

## Security Vulnerabilities

Please review [our security policy](.github/SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Oneleggedswede](https://github.com/onelegdev)
- [All Contributors](../../contributors)

## License

Rubric is open-sourced software licensed under the [MIT license](LICENSE.md).
