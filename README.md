# FreeWP Flight

First-party sponsorships for WordPress. Flight keeps your sponsors, their
creatives and their orders, decides on your server, at the moment of each
visit, which sponsored message fills each zone your theme places, counts served and viewable
impressions and clicks, and reports on them.

It is built for sites behind a page cache: every visitor gets the same cached
page, and Flight's small script then asks your site what each zone on the
screen shows. The answer holds that one creative and nothing about what else
could have shown. There is no ad network, no outside script and no cookie, and nothing is
stored on the visitor's device.

Flight was built for [FreeWP](https://freewp.com), where it runs today, and is
open source under the GPL, version 2 or later.

**Why not an ad plugin?** Most WordPress ad plugins insert ad code into
places they choose, and make cache-safe rotation and tracking paid add-ons.
Flight is for selling sponsorships directly: zones sit wherever your theme
puts them, even inside lists, pages stay fully cached, viewable impressions
are counted without cookies, and orders, tiers, sponsor previews and a
change log are built in. It doesn't serve ad-network code at all.

![Flight's Overview in wp-admin, listing problems in plain words: a zone with no House cover, a flight whose order isn't Authorized, a creative whose link isn't a web address.](docs/images/overview-problems.png)

Flight says what is wrong in plain words and never blocks a save: the
Overview lists every problem, and each record repeats its own.

## How it fits together

```
Sponsor ──> Creative ──> Flight ──> Zone (placed by your theme)
   │                       │
   └──────> Order <────────┘
```

- **Sponsor:** the organisation behind a creative.
- **Creative:** what is shown: a text ad, an image ad, or a custom creative
  built in the block editor.
- **Order:** the terms you agreed with a sponsor: kind (Paid, Comp or House),
  amount, dates. It never reaches a page.
- **Flight:** one creative in one zone, between two dates, at a tier
  (Exclusive, then Paid, then House) and a weight, optionally aimed at one
  category. Paid and Exclusive flights run only inside their order's term.
- **Zone:** a named place your theme registers and prints. Your server
  picks which live flight fills it, at each visit.

## What it does

- **A decision for every visit.** The zone script asks once for the zones on or
  near the screen, and the server picks one flight for each: live now, not
  past its goal, highest tier first, then a weighted draw. The page cache
  can't serve the wrong one, because the page never holds one.
- **Counting without cookies.** Served, viewable and clicks, as totals per
  flight and day, only on production. Each decision comes with a signed token
  that counts once, so nothing Flight didn't decide can be counted. Suggested privacy policy text is added
  to Settings > Privacy.
- **Reports and previews.** Delivery and order reports, a CSV for a sponsor,
  and preview links a sponsor can open before a flight starts.
- **An inspector** in the admin bar that shows why each zone shows what it
  shows, for administrators only.
- **Abilities** (WordPress's Abilities API), so a program or an MCP client can
  read and schedule flights, each writing ability switchable in Settings.

A flight with a goal stops the moment it has served it. Not yet: pacing toward
a goal, and a frequency cap, which is stored but not acted on, because
enforcing one beyond a page view would need storage on the visitor's device.

What it does and why, in detail: [`docs/spec.md`](docs/spec.md). How to run it day to day: [`docs/operating.md`](docs/operating.md).

## Requirements

- WordPress 7.1 or later
- PHP 8.2 or later
- [Blockstudio](https://blockstudio.dev) 7.7.15 or later, free and open
  source: install the plugin from its
  [GitHub releases](https://github.com/inline0/blockstudio/releases), or use a
  theme that bundles it
- A theme that registers and places zones (see below)

Without Blockstudio, Flight does nothing and says why in wp-admin.

## Install

1. Install and activate the Blockstudio plugin.
2. Download `freewp-flight.zip` from the
   [latest release](https://github.com/webmultipliers/freewp-flight/releases/latest)
   and upload it under Plugins > Add New > Upload Plugin. Activate it.
3. Register and place at least one zone in your theme.
4. Open Flight in wp-admin. The Overview says what is missing, if anything.

Flight doesn't update itself. To update, download the new zip from the
[releases](https://github.com/webmultipliers/freewp-flight/releases) and
upload it the same way, choosing "Replace current with uploaded". Then run
`wp flight deploy`, or open wp-admin, so any upgrade steps run.

## Use it in your theme

Flight never decides where sponsored messages go: your theme does, in two
steps.

**1. Register each zone** on the `freewp_flight_zones` action. A zone's slug
is permanent: flights and totals are stored against it.

```php
add_action( 'freewp_flight_zones', 'mytheme_flight_zones' );

function mytheme_flight_zones(): void {
	freewp_flight_register_zone( 'sidebar', [
		'label'    => __( 'Sidebar', 'mytheme' ),   // shown in wp-admin and reports
		'target'   => 'taxonomy:category',          // what a flight may aim at, or 'none'
		'formats'  => [ 'text', 'image' ],          // 'text', 'image' and/or 'custom'
		'landmark' => true,                         // a labelled landmark; false inside lists
		'size'     => 'fills the sidebar',          // a plain description for wp-admin
	] );
}
```

**2. Place the zone block** where it should appear. In a block theme's
template:

```html
<!-- wp:freewp-flight/zone {"blockstudio":{"attributes":{"zone":"sidebar"}}} /-->
```

In a PHP template:

```php
<?php echo do_blocks( '<!-- wp:freewp-flight/zone {"blockstudio":{"attributes":{"zone":"sidebar"}}} /-->' ); ?>
```

The block prints an empty zone, the same for every visitor, and Flight's
script fills it. On a category or other term page it asks for that term's
flights; set the block's `target` attribute to a term's ID, or to `any`, to
choose. A zone Flight can't run prints nothing, so the theme keeps working
when Flight is switched off.

**Checklist for a theme.**

- [ ] Each zone registered on `freewp_flight_zones`, with a slug you will never change
- [ ] `target` matches the taxonomy your term pages use, or `none`
- [ ] `formats` lists only the formats your style can show
- [ ] One zone block per place, never inside a list's own rows
- [ ] The page has a real `<head>` with `wp_head()`, so the zone's style and script load
- [ ] Flight switched off: every page still renders and the zones print nothing

**Styling.** Flight ships a plain style. To make zones look like your site,
override the zone block from your theme with Blockstudio (`"override": true`)
and read what to print from `freewp_flight_zone( $slug, $target )`, which
returns the slug, target, decision address, label, landmark and formats, or
null. Print the label with `freewp_flight_label()`, never as typed text. The
`data-flight-*` attributes and one `<template>` per format are the contract
with the script: [`docs/spec.md`](docs/spec.md), Appendix, lists them.

**Events.** The script announces `flight:filled`, `flight:seen` and
`flight:click` on the zone (they bubble), with `detail` naming the flight,
zone, target and sponsor slug. Send them to your analytics if you like;
Flight sends nothing anywhere but your own site.

## Commands

```sh
wp flight deploy        # after every update or deploy: upgrade steps, candidate list rebuild, status
wp flight status        # the status line, also on Flight > Overview
wp flight counting off  # stop counting on production (on starts it again)
```

`wp flight deploy` is safe to run any number of times. Without WP-CLI, an
administrator's next wp-admin visit runs the same upgrade steps. Counting never runs outside production
(`wp_get_environment_type()`).

## Privacy

Flight counts totals per flight, zone and day. It sets no cookie, stores
nothing on the visitor's device, and keeps nothing that identifies a visitor.
So that a showing counts once, a scrambled form of its random token is kept
for about a day; it says nothing about who saw it.
To limit repeats from one sender it uses a shortened, scrambled form of the
network address, held in memory for a few minutes and never written down
(only with a persistent object cache). A sponsor's link is followed only when
the visitor clicks it.

## Contributing

Bug reports and pull requests are welcome: start with
[`CONTRIBUTING.md`](CONTRIBUTING.md). Report security problems privately, as
[`SECURITY.md`](SECURITY.md) says. [`AGENTS.md`](AGENTS.md) is how the code is
organised, for people and coding agents alike, and
[`CHANGELOG.md`](CHANGELOG.md) says what changed in each version.

### Local development

```sh
composer install
composer check        # repository check, PHPCS, PHPStan, PHPUnit
npm ci
npm run test:unit     # the zone script's pure functions (Node's test runner)
SITE_URL=http://127.0.0.1:8080 WP_CLI="wp --path=/path/to/wordpress" npm test
```

The browser checks need a WordPress site with Blockstudio, Flight and the
test theme (`tests/theme/flight-test`) active, and an `admin` user whose
password is `admin` (or set `WP_USER` and `WP_PASS`). Serve it with PHP's
built-in server:

```sh
php -S 127.0.0.1:8080 -t /path/to/wordpress tests/e2e/router.php
```

## How freewp.com runs it

Merges to `main` deploy to freewp.com, so every merge must be safe to ship.
Each new version also becomes a GitHub release with the installable zip.
After each deploy, the host runs `wp flight deploy` (InstaWP's post-deploy
command). FreeWP's theme,
[`freewp-theme`](https://github.com/webmultipliers/freewp-theme), bundles
Blockstudio, registers FreeWP's zones and styles them.

## License

GPL-2.0-or-later. See [`LICENSE`](LICENSE).
