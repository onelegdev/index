# Contribution Guide

Thank you for considering contributing to Rubric! Please review the following guidelines before submitting a pull request.

For significant changes, please open an issue first so we can discuss the approach.

## Process

1. Fork the project
2. Create a new branch
3. Code, test, commit, and push
4. Open a pull request detailing your changes

## Guidelines

- Ensure the coding style passes by running `composer lint`.
- Send a coherent commit history, making sure each commit in your pull request is meaningful.
- You may need to [rebase](https://git-scm.com/book/en/v2/Git-Branching-Rebasing) to avoid merge conflicts.
- Please remember that we follow [SemVer](http://semver.org/).

## Branches and releases

- `main` holds the next release. Open pull requests against it, unless you're fixing a version that has a branch of its own.
- Change the docs in `docs/` in the same pull request as the code they describe.
- A release is a tag, such as `v0.1.1`. Until 1.0, a new minor version may contain breaking changes, and a patch never does.
- A major version gets a branch, such as `1.x`, only when `main` moves on to the next one. Fix its bugs on that branch, which is then merged into `main`.

When a new major version starts on `main`, the branch alias in `composer.json` changes with it. [Package workflow](../docs/04-serving/04-package-workflow.md) describes the whole flow, and why docs are published with each release.

## Setup

Clone your fork, then install the dev dependencies:

```bash
composer install
```

## Lint

Lint your code:

```bash
composer lint
```

## Tests

Run all tests:

```bash
composer test
```
