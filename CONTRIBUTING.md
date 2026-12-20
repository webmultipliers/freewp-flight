# Contributing to FreeWP Flight

Thanks for helping. Bug reports, fixes and small improvements are welcome.
For anything larger than a fix, open an issue first so we can agree on the
approach before you write it.

Security problems go through [SECURITY.md](SECURITY.md), never a public
issue.

## Before you start

- [`AGENTS.md`](AGENTS.md) is how the code is organised and the rules it
  keeps. Read "Rules that break things" first: most review comments come
  from it. It is written for people and coding agents alike.
- [`docs/spec.md`](docs/spec.md) says what Flight does and why. When a
  change would contradict it, raise that in the issue.
- [`CHANGELOG.md`](CHANGELOG.md) shows how each change is described.

## Set up

You need PHP 8.2 or later, Composer, Node 20 or later and, for the browser
checks, a WordPress 7.1 site.

```sh
composer install
composer check        # repository check, PHPCS, PHPStan, PHPUnit
npm ci
npm run test:unit     # the deciding function (Node's test runner)
```

The browser checks (`npm test`) need a WordPress site with the Blockstudio
plugin, Flight and the test theme (`tests/theme/flight-test`) active; the
README's Local development section says how. CI runs them on every pull
request, so you can rely on it if setting up a site is too much.

## The rules most changes touch

- One concern per pull request, branched from `main`, with a narrow diff.
- Every hook is added in its feature's `bootstrap()`, with a named
  function, never a closure.
- Names stored in the database (post types, meta keys, options, tables,
  zone slugs, ability names) never change, and stored data only grows.
- Problems are warnings: never make a field required in a way that stops a
  save.
- Pages stay the same for every visitor: no cookies, nothing per visitor in
  the HTML, nothing stored on the reader's device.
- Never loosen a check to get green. A `phpcs:ignore` names the sniff and
  says why.

## Versions and the changelog

A change that ships code bumps the version in three places together: the
plugin header in `freewp-flight.php`, `Freewp\Flight\VERSION` in
`inc/namespace.php`, and a new `## x.y.z` entry at the top of
`CHANGELOG.md` (`scripts/check.php` fails when they differ). The entry says
what changed for a site and why, in plain words, how it was checked, and the
commands to run after it deploys (at least `wp flight deploy`). Changes to
docs, tests or CI alone need no version.

If you'd rather not pick a version number, say so in the pull request and
the maintainer will.

## Pull requests

- Fill in the template: what changed, how you checked it, and what to run
  after it deploys.
- `composer check` and `npm run test:unit` should pass before you ask for
  review; CI runs everything again.
- A change to what visitors see includes a screenshot.

Contributions are licensed under the GPL, version 2 or later, the same as
the plugin.
