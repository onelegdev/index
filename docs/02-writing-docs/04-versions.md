---
description: Serve several versions of a project, each with its own banner and URLs.
---

# Versions

Skip this page if your docs have one version, as an app's or a handbook's do.

A project is unversioned until it declares its versions. A folder never becomes a version from its name alone, so a section called `2024/` stays a section.

## Choose where versions live

| Way | Choose it when | Keep in mind |
|---|---|---|
| A folder per version, declared in `config/rubric.php` | The docs live in the app that serves them. **Recommended** for an app | You copy the folder when a new version starts |
| In git, with the code | A package publishes its docs with [each release](/docs/serving/package-workflow). **Recommended** for a package | Needs a [docs site](/docs/serving/delivering-docs). The docs folder holds no version folders |
| A folder per version, declared in `docs.yaml` | A package keeps every version on `main` | A [docs site](/docs/serving/delivering-docs#version-folders-on-one-branch) receives all versions at once. You take snapshots of older versions yourself |

With folders, only one version's examples run live. The others need [snapshots](/docs/writing-docs/live-code#versions-that-arent-installed), or show their source. When versions live in git, publishing takes the snapshots for you.

## Version folders

Keep each version in a folder of its own and declare them in `config/rubric.php`:

```php title="config/rubric.php"
'widgets' => [
    'source' => ['driver' => 'path', 'path' => resource_path('docs/widgets')],
    'versions' => [
        '3.0.0-beta.2' => [],
        '2.x' => [],
        '1.3.x' => ['status' => 'maintained', 'security_until' => '2027-06-30'],
        '0.x' => ['status' => 'unmaintained'],
    ],
],
```

```text
resources/docs/widgets/
├── 0.x/
├── 1.3.x/
├── 2.x/
└── 3.0.0-beta.2/
```

Each folder is a docs folder of its own, with its own pages and `docs.yaml`.

There are two shorter ways to declare versions. Neither takes [options](#options), so you can't mark a version as unmaintained or give it an alias:

- `'versions' => ['2.x', '1.x']` names the folders.
- `'versions' => 'folders'` makes every top-level folder a version. Every folder must then be named after a version.

A package that keeps its docs in its own repository declares the same thing in the `docs.yaml` at the root of its docs folder:

```yaml title="docs/docs.yaml"
versions:
  2.x:
  1.x: { status: maintained }
```

`versions: folders` works here too, without options.

The workbench preview and `rubric:snapshot` read version folders this way, and `rubric:publish` sends them all to a docs site in one bundle, as described under [delivering docs](/docs/serving/delivering-docs#version-folders-on-one-branch). `rubric:pull` takes one version per ref, so a pulled ref can't declare them.

### Options

| Option | What it does |
|---|---|
| `path` | The folder, when it isn't named after the label |
| `status` | `maintained` or `unmaintained`, for versions older than latest |
| `security_until` | A date after which the version counts as unmaintained |
| `aliases` | Extra URL segments that redirect to this version, such as `beta` |

## Labels and order

Labels are whatever you write: branch lines such as `2.x` and `1.3.x`, or tags such as `3.0.0-beta.2`. Rubric orders them as Composer does, newest first. A label that isn't a version number, such as `main`, is rejected.

Each version gets a role:

| Role | Which version | Reader sees |
|---|---|---|
| Latest | The highest stable version, or the project's `default` | Served at unversioned URLs |
| Next | The highest version above latest | "Upcoming release" banner; also at `/next/` |
| Pre-release | Other pre-releases above latest | Listed under Pre-releases |
| Maintained | Older versions, unless declared otherwise | "Older version" banner |
| Unmaintained | Declared, or past `security_until` | "No longer maintained" banner; kept out of search engines |

Set `'default' => '2.x'` on a project to serve a version other than the highest stable one.

## URLs

```text
/docs/widgets/installation               latest
/docs/widgets/1.3.x/installation         1.3.x
/docs/widgets/next/installation          redirects to 3.0.0-beta.2
/docs/widgets/latest/installation        redirects to the unversioned URL
```

When 3.x becomes latest, 2.x URLs keep working and unversioned URLs move to 3.x.

## Links between pages

Link to another page in the reader's version with `{{version}}`. On latest the segment is dropped:

```markdown
Start with [installation](/docs/widgets/{{version}}/getting-started/installation).
```

We recommend it for every link in versioned docs. A link without it always leads to latest, so it takes readers of an older version away from the version they're reading.

From code, pass the version to the facade:

```php
Rubric::url('widgets', 'getting-started/installation', '1.3.x');
```

## The version menu

The menu lists the project's versions newest first and keeps the reader on the same page. When the page moved, it follows `redirect_from` in either version; otherwise it opens that version's landing page.

## Redirects

A page's `redirect_from` frontmatter and the `redirects` map in `docs.yaml` both redirect old paths within the same version:

```yaml title="docs.yaml"
redirects:
  components/buttons: components/button
  changelog: https://github.com/acme/widgets/releases
```
