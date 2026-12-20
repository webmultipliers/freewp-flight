# FreeWP Flight

FreeWP's own sponsorship engine for WordPress: sponsors, creatives, orders,
zones and flights, decided in the browser so every page stays cached, counted
first-party, with no ad network, outside script or cookies.

What it does and why: [`docs/spec.md`](docs/spec.md). How to change it:
[`AGENTS.md`](AGENTS.md). What changed: [`CHANGELOG.md`](CHANGELOG.md).

## Requirements

- WordPress 7.1 or later, PHP 8.2 or later
- Blockstudio 7.7.15 or later (freewp-theme bundles it; the plugin works too)
- A theme that places Flight's zones (freewp-theme)

Without Blockstudio, Flight runs nothing and says so to administrators.
Flight needs no field plugin: the panels on flights and orders are its own.

## Install

Merges to `main` deploy to the site. Each version is also a GitHub release
with `freewp-flight.zip` (Plugins > Add New > Upload Plugin) for a site
that doesn't deploy from the repository, or to roll back.

## After a deploy

Run this after every deploy (InstaWP: the post-deploy command):

```sh
wp flight deploy
```

It brings Flight's stored data up to the new version, rebuilds the
manifest, prints the status line, and fails when something Flight needs is missing. It is safe to run
any number of times. A pull request that needs anything more lists it in
its changelog entry.

`wp flight counting off` stops counting on production (`on` starts it
again); counting never runs on other environments.

`wp flight status` prints the status line on its own; Flight > Overview in
wp-admin shows the same.

## Local development

```sh
composer install
composer check        # repository check, PHPCS, PHPStan, PHPUnit
npm ci
npm run test:unit     # the deciding function (Node's test runner)
SITE_URL=http://127.0.0.1:8080 WP_CLI="wp --path=/path/to/wordpress" npm test
```

The browser checks need a WordPress site with Blockstudio, Flight
and the test theme (`tests/theme/flight-test`) active, and an `admin` user
whose password is `admin` (or set `WP_USER` and `WP_PASS`). Serve it with
PHP's built-in server:

```sh
php -S 127.0.0.1:8080 -t /path/to/wordpress tests/e2e/router.php
```
