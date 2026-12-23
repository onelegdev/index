# Oneleg Rubric: to do

What the code doesn't yet do that [design.md](design.md) describes, and what still needs checking. Tick an item when it lands and remove it at the next clean-up; the PR that closed it keeps the details. Bigger choices go in [decisions.md](decisions.md).

Last checked against the code on 22 December 2026 (open work first listed on 16 December, after M7).

## Release

- [x] Tag `v0.1.0` and publish a GitHub release named after the tag, so `update-changelog` writes the first heading (M7). Released on 22 December 2026.

## Promised but not built

- [x] `rubric:install` (§12): publish config, detect the app layout and print the Tailwind `@source` line, explaining a layout without `$title` or head tags.
- [x] Components from §7: `breadcrumbs`, `card`, `link-card`, `table`, `tabs`, `code-group`, `steps` and `file-tree`.
- [x] `::: code-group` (§5).
- [x] The Flux kit's search in a `flux:modal` (§7).
- [x] `flux:command` for the Flux kit's search, when Flux Pro is installed (§7). Blocked: the command palette filters its items in the browser, and its documentation shows no way to turn that off or to give an item an `href`, so it can't show Rubric's server-side results yet. Needs Flux Pro to test.
- [x] Folder bundles in `rubric:publish` ([D6](decisions.md#d6--version-folders-in-a-package-repo)), deferred in M6 and M7.
- [x] The `laravel/mcp` server with `search-docs` and `read-page` tools (§11), deferred in M5.

## Open decisions

- [ ] D2, static export, and D5, translated docs, are still only recommendations ([decisions.md](decisions.md#decisions)).

## Risks and checks

- [x] Hosting details, checked against current documentation on 22 December 2026; the facts and sources are in [design.md](design.md#hosting-the-docs-site). `rubric:publish` names the web server's and PHP's limits when one of them answers `413`.
- [x] Laravel Cloud, tested in a real environment on 22 December 2026: bundles up to 20 MB with `rubric:publish --url`, `git`, `rubric:pull` into the bucket and a redeploy ([results](design.md#hosting-the-docs-site)).
- [x] Forge: whether a new Laravel site gets `storage` as a shared path. It appears to, according to a Laracasts course and a blog post; answered from sources on 22 December 2026, not tested on Forge ([sources](design.md#hosting-the-docs-site)). The docs still ask readers to check, since a site's shared paths can be changed.
- [ ] Phiki 2.2.1 calls `mb_ereg_*`, which PHP 8.6 deprecates. Highlighting works, but each call raises deprecation notices that Laravel logs. [tests/Unit/PhikiDeprecationsTest.php](../tests/Unit/PhikiDeprecationsTest.php) fails on PHP 8.6 once a Phiki release drops `mb_ereg`. Then raise `phiki/phiki` to it and delete the test.
- [x] App layouts vary. Some have no `title` slot or `head` stack; `rubric:install` now detects that and explains the fix.
- [x] Tailwind in host apps. `npm test` ([tests/tailwind.test.mjs](../tests/tailwind.test.mjs)) builds the kit's views as a host app does, and CI runs it. A prefix leaves the kit unstyled, so `rubric:install` warns about one; the docs on kits list the colour families a theme must keep.
