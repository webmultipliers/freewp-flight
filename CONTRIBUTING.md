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
- [`docs/`](docs/README.md) holds the guides for people who use Flight. A
  change to what they see or do updates the guide that covers it.
- [`CHANGELOG.md`](CHANGELOG.md) shows how each change is described.

## Set up

You need PHP 8.2 or later, Composer, Node 20 or later and, for the browser
checks, a WordPress 7.1 site.

```sh
composer install
composer check        # repository check, PHPCS, PHPStan, PHPUnit
npm ci
npm run test:unit     # the zone script's pure functions (Node's test runner)
```

A checkout holds no Blockstudio. To run Flight from one, install the
Blockstudio plugin, or use the test theme below, which carries it.

### Browser checks

CI runs them on every pull request, so you can rely on it if setting up a
site is too much. To run them yourself you need a WordPress site made for it,
because they create and delete records and switch plugins off and on. It has
Flight and the test theme (`tests/theme/flight-test`) active, and an `admin`
user whose password is `admin` (or set `WP_USER` and `WP_PASS`).

```sh
cp -r tests/theme/flight-test /path/to/wordpress/wp-content/themes/
composer install --no-dev --working-dir=/path/to/wordpress/wp-content/themes/flight-test
php -S 127.0.0.1:8080 -t /path/to/wordpress tests/e2e/router.php
```

Then, in another terminal:

```sh
npx playwright install chromium
SITE_URL=http://127.0.0.1:8080 WP_CLI="wp --path=/path/to/wordpress" npm test
```

### The two downloads

`composer package` builds both release zips from your last commit into
`build/`: `freewp-flight.zip`, and `freewp-flight-bundled.zip` with
Blockstudio inside. CI and the release run the same script
(`scripts/package.sh`), and CI runs every browser check on each zip: the plain
one with the oldest Blockstudio Flight supports, the bundled one with the copy
it carries.

Beside each zip the script writes a small `.json` file. Sites with that
download read the latest release's copy to learn of an update
(`inc/updates/`), so a release without those files reaches nobody. The library
that reads them, Plugin Update Checker, is Flight's only Composer requirement
outside development; raising its minor version also means changing its
namespace in `inc/updates/namespace.php`, which PHPStan points out.

To bundle a newer Blockstudio, run
`composer update --no-install --working-dir=bundled` and commit
`bundled/composer.lock`. That changes what ships, so it needs a version.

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

Each new version on `main` becomes a GitHub release with both zips, their
checksums and their update files once CI has passed on it (`.github/workflows/release.yml`), and
`main` also deploys to freewp.com, so every merge must be safe to ship on its own.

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
