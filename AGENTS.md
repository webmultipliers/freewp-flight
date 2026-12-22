# AGENTS.md

How to change FreeWP Flight, for agents and people. Read "Start here" and
"Rules that break things" first. When this file and the code disagree, the
code wins: fix this file in the same pull request.

## What this is

Flight is FreeWP's own sponsorship engine: a WordPress plugin that keeps
sponsors, creatives, orders and flights, decides on the server what fills each
zone the theme places, one request at a time, counts served and viewable impressions and clicks
first-party, and reports on them. No ad network, no outside script, no
cookies. Zones are made in wp-admin, where Flight places them (`inc/spots/`),
or registered, placed and styled by a theme (`webmultipliers/freewp-theme`).

- The guides for people who use Flight are in `docs/` (`docs/README.md`
  lists them): `operating.md` (booking to renewal), `zones.md` (zones made in
  wp-admin), `themes.md` (a theme's zones),
  `hosting.md` (caches, cron, commands), `abilities.md` (programs). They are
  written for any site, not for freewp.com. A change to what their readers see
  or do updates them, in the same pull request.
- The spec is `docs/spec.md`, a copy of the Claude Doc it names at the top.
  It says what Flight does and why; when it and the code differ, ask
  before changing either.
- Flight is open source (GPL-2.0-or-later). Outside contributors start at
  `CONTRIBUTING.md`; security reports follow `SECURITY.md`, never a public
  issue.
- Each release has two zips with the same Flight, both built by
  `scripts/package.sh`: `freewp-flight.zip`, and `freewp-flight-bundled.zip`
  with Blockstudio in `bundled/vendor/` (pinned in `bundled/composer.lock`).
  Both carry Plugin Update Checker in `vendor/` (pinned in `composer.lock`); a
  copy deployed from the repository doesn't, so it is never offered an update.
- PHP namespace `Freewp\Flight\`, text domain `freewp-flight`, hook and
  option names `freewp_flight_`, block and ability names `freewp-flight/`
  (never a bare `flight/`: the prefix keeps them from clashing), WP-CLI
  `wp flight`.
  Technical names say "flight", never "sponsor" or "ad", because blocker
  lists match those words.
- `blocks/zone/` is the zone block, with the script that
  fills it, its open addresses (`rpc.php`: decide, count, read) and the hourly
  jobs (`cron.php`) that rebuild the candidate list and delete used tokens.
- `blocks/` holds Flight's format blocks (Blockstudio folders, names
  `freewp-flight/<format>`, field names from IAB OpenRTB Native 1.2's assets);
  `inc/creative/` registers them and decides whether a creative's
  content is a standard or a custom creative.
- Requires WordPress 7.1+, PHP 8.2+ and Blockstudio 7.7.15+ (the free
  plugin, a copy a theme bundles, as freewp-theme does, or the bundled zip's
  own, which loads only when there is no other). Without Blockstudio Flight runs nothing and tells
  administrators why. No field plugin: the panels on flights and orders
  are Flight's own (`inc/fields/`), drawn with WordPress's meta box API.

## Start here

| Task | Read first | Then |
| --- | --- | --- |
| Anything | `docs/spec.md`, the section for the part you change | [Working rules](#working-rules) |
| Add a feature | `freewp-flight.php`, `inc/namespace.php`, one existing feature | [PHP](#php) |
| Change what an upgrade does to stored data | `inc/upgrade/namespace.php` | [Upgrades](#upgrades) |
| Change the record types or who can reach them | `inc/records/namespace.php` | `tests/e2e/records.spec.js` |
| Change a flight's, order's or sponsor's fields | `inc/fields/namespace.php` (the Schedule and Order panels, their save handlers, the sponsor website; `choices()`, `input_type()`, `meta_from()` and `sponsor_terms()` are pure) | `assets/schedule-panel.js` warns of an Exclusive conflict as dates are picked, mirroring `Schedule\exclusive_conflicts()`: change both; `Schedule\KEYS`, `Rules\KEYS` and `Orders\KEYS` name the meta keys; `tests/php/FieldsTest.php`, `tests/e2e/records.spec.js`, `tests/e2e/orders.spec.js`. A saved value the panel no longer offers stays chosen, so saving never drops it |
| Change a creative format (the text ad, the image ad) or its limits | `blocks/<format>/block.json`, `inc/creative/namespace.php` (`FORMATS`, `OPTIONAL`, `IMAGES`, `problems()`, `served()`) | `assets/creative-panel.js` mirrors `read()` and `problems()`: change both; `tests/php/CreativeTest.php`, `tests/e2e/creative.spec.js`, `tests/e2e/image.spec.js`; the zone block's `<template>` for the format and `placeImage()` in `blocks/zone/zone.view.js` |
| Change custom creatives (what the canvas takes, what is kept when one is prepared) | `inc/creative/custom/namespace.php` (`BLOCKS`, `ALLOWED`, `prepare()`), `CUSTOM_TAGS` and `cleanCopy()` in `blocks/zone/zone.view.js` (the same list, checked again in the browser: change both) | `tests/e2e/custom.spec.js`; `Creative\custom_problems()` in `tests/php/CreativeTest.php` |
| Change the flight change log or the order status log (what is logged, the required reason) | `inc/changes/namespace.php` (`entry()`, `status_entry()`, `rows()`, `unexplained()` are pure; the meta filters log every watched key, whoever writes it), `inc/abilities/changes/namespace.php` (get-change-log), the reason field in `inc/fields/namespace.php` | `tests/php/ChangesTest.php`, `tests/e2e/changes.spec.js`. A log row is never edited or removed; a status change without a reason is saved and listed as a problem |
| Change a flight's state or problems | `inc/schedule/namespace.php` (pure: what its own record and its order say), `Candidates\standing()` (pure: adds its creative and its goal). Every screen, the status line and the abilities read `Candidates\review()`, never `Schedule\state()` or `problems()` | `tests/php/ScheduleTest.php`, `tests/php/CandidatesTest.php` |
| Change an order's fields, problems, or what a flight needs from its order | `inc/orders/namespace.php` (`gate()` and `problems()` are pure; `KEYS` names the meta keys), `inc/fields/namespace.php` (the Order panel) | `tests/php/OrdersTest.php`, `tests/e2e/orders.spec.js`; the spec's Orders section |
| Change what a package holds, or how its term becomes a last day | `inc/packages/namespace.php` (`KEYS` names the meta keys; `last_day()`, `amount()`, `changes()`, `problems()` are pure), `inc/packages/screen/namespace.php`, `inc/abilities/packages/namespace.php` | `assets/bookings.js` mirrors `last_day()`: change both; `tests/php/BookingsTest.php`, `tests/e2e/bookings.spec.js` |
| Change what counts as booked, held or overbooked | `inc/bookings/namespace.php` (pure: `holds()`, `lapsed()`, `during()`, `taken()`, `cell()`, `problems()`, `plan()`, `standing()`) | `assets/bookings.js` mirrors `taken()`: change both; `tests/php/BookingsTest.php`, `tests/e2e/bookings.spec.js`, `docs/operating.md` |
| Change what booking, publishing, moving, ending, renewing or adding a message does | `inc/bookings/actions/namespace.php` (the one copy: the screens and the abilities both call it) | `tests/e2e/bookings.spec.js` |
| Change the Calendar or Bookings screens | `inc/bookings/calendar/namespace.php`, `inc/bookings/screen/namespace.php` (the list, the booking and its tabs), `inc/bookings/screen/form/namespace.php` (every button), `assets/bookings.css`; the panes are the Zones screen's (`assets/zones.css`) | `tests/e2e/bookings.spec.js`, which fails if a screen scrolls at 1366 by 768 |
| Change which flights are candidates, or when the list is rebuilt | `inc/candidates/namespace.php` (`window()`, `verdict()`, `reached()`, `entries()` and `content()` are pure; `fresh()` reads the winner again from its own records) | `tests/php/CandidatesTest.php`, `tests/e2e/delivery.spec.js`; the spec's The decision |
| Change how a lock is taken or a mark is left (the upgrade, the candidate list) | `inc/locks/namespace.php` | `tests/e2e/foundation.spec.js` races ten processes for one lock; `tests/php/LocksTest.php` |
| Change the deciding rules | `inc/engine/namespace.php` (`out_by()`, `explain()`, `draws()`, `pick()` and `decide()`: pure, and the only copy; the flights of one package booking are one draw) | `tests/fixtures/explain.json` (one case for each rule: change it with them), `tests/php/EngineTest.php`; a new reason needs its words in `assets/inspector.js` |
| Change a flight's rules (pages, exceptions, devices, days, hours) | `inc/rules/namespace.php` (`KEYS` names the meta keys; `read()`, `out_by()`, `meet()` and `closes_in()` are pure). A rule that can't be read stops the flight, and an exception always wins | `assets/schedule-panel.js` mirrors `spans()` and `meet()`: change both; `tests/php/RulesTest.php`, `tests/e2e/aim.spec.js`, `docs/operating.md` |
| Change how a page is named, what it counts as, or the words for pages, devices and days | `inc/pages/namespace.php` (`print_name()` prints `<meta name="flight-page">`, the same for every visitor; `keys()` looks up its type and terms), `deviceFor()` in `blocks/zone/zone.view.js` | `tests/e2e/aim.spec.js`; the page names are stored in flights, so they never change |
| Change what the decision address takes or answers | `inc/decisions/namespace.php` (`read()` and `until()` are pure), `blocks/zone/rpc.php`, `decide()` and `put()` in `blocks/zone/zone.view.js` | `tests/php/DecisionsTest.php`, `tests/e2e/delivery.spec.js`; the spec's appendix, part 3 |
| Change the tokens decisions carry, or how a showing counts only once | `inc/tokens/namespace.php` (`make()` and `open()` are pure; `spend()` settles a repeat in one statement) | `tests/php/TokensTest.php`, `tests/e2e/counting.spec.js` |
| Change when a zone is asked about, filled, asked about again or closed | `blocks/zone/zone.view.js` | `tests/js/ask.test.mjs` (`npm run test:unit`), `tests/e2e/delivery.spec.js` |
| Change the inspector or the explain-decision ability | `inc/inspector/namespace.php` (the admin bar switch, the administrators-only address; it decides with `Decisions\zone()`), `assets/inspector.js` and `assets/inspector.css` (it only prints the reasons the server gives), `inc/abilities/decisions/namespace.php` | `tests/e2e/inspector.spec.js`. It never gives out a token, nothing is counted or announced while it is on, and visitors never get it |
| Change zones made in wp-admin: their fields, problems or slugs | `inc/spots/namespace.php` (`matches()`, `problems()`, `changes()`, `new_slug()`, `page_kinds()` are pure; a spot is registered as a zone after the theme's, so everything else treats both alike), `inc/zones/screen/form/namespace.php` (the form), `inc/abilities/zones/` | `tests/php/SpotsTest.php`, `tests/e2e/zones.spec.js`, `docs/zones.md` |
| Change where Flight puts a zone in a page | `inc/spots/insert/namespace.php` (the hooks; it holds output only when a zone needs it), `inc/spots/html/namespace.php` (`place()` is pure; zones go only between top-level elements, by byte offsets from `WP_HTML_Tag_Processor`) | `tests/e2e/zones.spec.js` on Twenty Twenty-Five and Twenty Twenty-One |
| Change the zone blocks in the editor, or the switch that keeps zones off a post | `inc/spots/editor/namespace.php`, `assets/spots-panel.js` | `tests/e2e/zones.spec.js` |
| Change the first run (the Overview's Get started tab) | `inc/start/namespace.php` (it saves through the abilities' own functions) | the first run test in `tests/e2e/zones.spec.js` |
| Change what a zone prints into the page | `blocks/zone/index.php`, `inc/delivery/namespace.php` | the spec's appendix, part 2: the `data-flight-*` hooks are the contract with the theme |
| Change the Flights, Creatives, Orders or Sponsors lists, or the notes above an edit screen (`in_use()`) | `inc/lists/namespace.php` | `tests/e2e/records.spec.js` |
| Change how a theme registers zones, or what its own zone style reads (`freewp_flight_zone()`, `freewp_flight_label()`) | `inc/zones/namespace.php`, `inc/functions.php` | the spec's appendix; it is the contract with the theme |
| Change what is counted, what is refused, or the counting switch | `inc/counting/namespace.php` (`read()` and `verdict()` are pure), `blocks/zone/rpc.php` (the open `count` function), `kindsFor()` in `blocks/zone/zone.view.js` | `tests/php/CountingTest.php`, `tests/js/count.test.mjs`, `tests/e2e/counting.spec.js` (runs only on a production site); the spec's Counting |
| Add or change an ability (what a program, the MCP connector or REST can do) | `inc/abilities/namespace.php` (registration and the helpers every record shares: find, list, save as a draft, change, publish), then the area's own folder: `zones/`, `creatives/`, `flights/`, `orders/`, `packages/`, `bookings/`, `report/`, `previews/`, `decisions/`, `changes/` or `trash/` (each `changes()` is pure); `switches/` holds the ones Settings switches on or off (`SWITCHABLE`, `is_on()`) | `tests/php/AbilitiesTest.php`, `tests/e2e/abilities.spec.js`, `tests/e2e/trash.spec.js`; the spec's Abilities. Ability names are permanent |
| Change the Report screen, the CSV for a sponsor or the order report | `inc/report/namespace.php` (delivery: `dates()`, `with_rates()`, `off_hours()` are pure), `inc/report/orders/namespace.php` (money: `figures()`, `kind_totals()`, `sell_through()` are pure), `inc/report/screen/namespace.php` (the tab bar, the Delivery tab and the CSV: `csv_rows()` is pure), `inc/report/screen/orders/namespace.php` (the Orders and Sell-through tabs) | `tests/php/ReportTest.php`, `tests/e2e/report.spec.js`; the spec's Reports. A sponsor's CSV never holds a flight, tier, weight or money |
| Change the Overview (status, live now, coming up, problems) | `inc/admin/overview/namespace.php` (`live()`, `uncovered()`, `coming()`, `ending()` are pure; `tab_bar()` and `current_tab()` draw WordPress's tabs for every Flight screen) | `tests/php/ScreensTest.php`, `tests/e2e/screens.spec.js` |
| Change the Zones screen | `inc/zones/screen/namespace.php` (`months()` and `by_target()` are pure), `assets/zones.css`, `assets/zones.js` (the panes take the window's room, so the page never scrolls on a laptop) | `tests/php/ScreensTest.php`, `tests/e2e/screens.spec.js` |
| Change sponsor previews (the link, what it shows, how long it works) | `inc/preview/namespace.php` (`parse()`, `matches()`, `days()`, `answer()` are pure; `receive()` answers the zone block's open `read` function in `blocks/zone/rpc.php`), `previewToken()` and `previewCase()` in `blocks/zone/zone.view.js`, `assets/preview-panel.js` (the editor panel, which runs the preview abilities) | `tests/php/PreviewTest.php`, `tests/js/preview.test.mjs`, `tests/e2e/preview.spec.js`; the spec's Previews and the inspector. Nothing in a preview is counted or announced |
| Change Settings, or what deleting Flight removes | `inc/settings/namespace.php` (`clean()` is pure), `uninstall.php` | `tests/php/ScreensTest.php`, `tests/e2e/screens.spec.js` |
| Change the status line (wp-admin and `wp flight status`) | `inc/status/namespace.php` (`items()`, `refused_item()` are pure) | `tests/php/StatusTest.php`; a warning the Overview should list goes in its `problems()` key list |
| Change what Flight needs, or how the bundled Blockstudio loads | `inc/dependencies/namespace.php` | the versions in `.github/workflows/ci.yml`, `tests/theme/flight-test/composer.json` and `bundled/composer.json` |
| Change how a site learns of a new release | `inc/updates/namespace.php` (`feed()` is pure), `scripts/update-feed.php` (the file beside each zip), `.github/workflows/release.yml` (attaches it) | `tests/php/UpdatesTest.php`, `tests/e2e/updates.spec.js`. The two files' names and addresses never change: installed sites read them |
| Change what a release ships, or bundle a newer Blockstudio | `scripts/package.sh`, `.gitattributes`, `bundled/` | `composer package`; CONTRIBUTING, The two downloads |
| Change the text Flight suggests for the privacy policy | `inc/privacy/namespace.php` | It must match what `inc/counting/` really does |
| Change the post-deploy command | `inc/cli/class-command.php` | `docs/hosting.md`, Commands |
| Change what a browser test site has | `tests/theme/flight-test/` | `tests/e2e/` |

## Rules that break things

1. Loading a file hooks nothing. Every `add_action`/`add_filter` sits in
   its feature's `bootstrap()`, and `Freewp\Flight\bootstrap()` calls every
   feature's. `scripts/check.php` fails otherwise.
2. Hook callbacks are named functions (`__NAMESPACE__ . '\\fn'`), never
   closures, so any hook can be found and removed.
3. Upgrades never rely on activation: a deploy replaces files on an active
   plugin and never activates it. Stored data changes only in an upgrade
   step, run by `wp flight deploy` or an administrator's wp-admin visit,
   never on a visitor's request.
4. Stored data only grows. No column, option or meta key is renamed or
   removed, so the previous version still runs after a rollback.
5. Content values are what the administrator chose. Code never fills in,
   re-files or overwrites them. The only shipped default is the label
   "Sponsored", which Settings overrides.
6. Every page stays the same for every visitor: nothing per-visitor in the
   HTML, no cookies, nothing stored on a reader's device.
7. Counting happens only on production (`wp_get_environment_type()`).
8. One version everywhere: the plugin header, `Freewp\Flight\VERSION` and
   the top entry of `CHANGELOG.md`. The check fails when they differ.
9. Names stored in the database never change: post types
   `flight_creative` (creatives), `flight_placement` (flights),
   `flight_order` (orders), `flight_package` (packages) and `flight_spot` (zones made in wp-admin), taxonomy `flight_brand` (sponsors), the tables
   `flight_totals`, `flight_filtered` and `flight_used` and their columns, the options
   `freewp_flight_counting`, `freewp_flight_counting_history`,
   `freewp_flight_ceiling`, `freewp_flight_label`, `freewp_flight_showings_since`,
   `freewp_flight_preview_days`, `freewp_flight_remove_data` and
   `freewp_flight_abilities`, the meta
   keys in `Schedule\KEYS`, `Rules\KEYS`, `Spots\KEYS`, `Spots\Editor\OFF`, `Orders\KEYS`, `Orders\LINK`, `Packages\KEYS`,
   `Fields\WEBSITE`, `Creative\HTML`, `Changes\LOG`, `Changes\STATUS_LOG`, `Preview\HASH` and `Preview\EXPIRES`, the values in `Orders\KINDS`, `STATES` and
   `PAYMENTS`, `Spots\WHERE` and `RULES`, the shortcode `freewp_flight_zone`, zone slugs, and ability names (whatever calls them breaks
   silently).
10. Problems are warnings, never blocks: no field is required in a way that
    stops a save. `Schedule\problems()` names what is wrong.
11. An order holds terms, not paperwork: no checkout, payment details,
    invoices, billing addresses, contact emails, notes or links (the
    reference is a plain ID; `Orders\reference()` drops a link). Nothing
    about an order ever reaches a decision's answer, a page, an event or Fathom,
    and the payment state never decides whether a flight shows.
12. A decision answers with the creative that won and nothing else. What
    else could show, and any tier, weight, date or goal, never leaves the
    server, and no address lists it. A new key in the answer is a
    decision, not a convenience. Every answer is `no-store`.
13. The script writes a creative's fields as text, never as HTML, and
    stores nothing on the reader's device. The one exception is a custom
    creative's HTML, prepared by Flight when it is saved; the script
    rebuilds it from the allowed list (`cleanCopy()`), never as a string.
14. Never loosen a check to get green. A `phpcs:ignore` names the sniff and
   says why. PHPStan has no baseline.

## PHP

Human Made's structure with WordPress VIP's platform rules. Where they
disagree, VIP wins and `phpcs.xml.dist` says so.

- `freewp-flight.php` is the only file that runs code: it loads every file
  under `inc/` and calls `Freewp\Flight\bootstrap()`. Every other file
  declares.
- One namespace per feature: `inc/<feature>/namespace.php` is
  `Freewp\Flight\<Feature>`; a class goes in `inc/<feature>/class-<name>.php`.
  A new file needs a `require_once` in `freewp-flight.php`; a new feature's
  `bootstrap()` needs a call in `inc/namespace.php`.
- Keep the logic in pure functions that take values and return values
  (`Dependencies\problems()`, `Upgrade\pending()`, `Status\items()`), and
  test those with PHPUnit. The functions around them only read WordPress
  and print.
- Types on every parameter and return; array shapes in docblocks.
- Escape at the `echo`; sanitise input where it arrives.
- No direct SQL except Flight's own tables, totals and used tokens (spec, How it is
  built), and `inc/locks/`, the one place that writes WordPress's options
  table itself: a lock or a mark several requests write at once goes through
  it, never through `add_option()` or `update_option()`. Options Flight stores are not autoloaded unless every request
  needs them.
- No filesystem writes. No remote requests on the front end.
- A wp-admin screen with several parts uses WordPress's tab bar
  (`Admin\Overview\tab_bar()`), each tab its own page (`?tab=`), rather
  than one long page.

## Upgrades

`Upgrade\steps()` maps a version to the function that brings data up to it.
`wp flight deploy` (or an administrator opening wp-admin) runs every step
newer than the stored data version, in version order, under a lock, then
stores the new version. A step that fails stops the run, keeps the error for
the status line and leaves the version where it was, so the next run
retries. A step must be safe to run twice.

## Working rules

1. Branch from `main`, one concern per pull request, following the spec's
   releases. Merges to `main` deploy to freewp.com, so every merge must be
   safe to ship on its own.
2. A change that ships code bumps the version in the three places together
   (rule 8) with a new `## x.y.z` entry at the top of `CHANGELOG.md`: what
   changed for the site and why, in plain words, how it was checked, and
   the `wp` commands to run after it deploys. Docs-only changes need none.
3. Every pull request lists the commands to run after deploy, even when it
   is only `wp flight deploy`.
4. Each merge to `main` with a new version becomes a tagged GitHub release
   with both installable zips (`.github/workflows/release.yml`), once CI has
   passed on that commit. Sites
   that installed a zip are offered it on the Plugins screen, from the update
   file beside their zip (`inc/updates/`). The
   plugin header's `Update URI` keeps WordPress from offering a
   WordPress.org plugin of the same name in its place.

## Checks

`composer check` runs everything that needs no WordPress:

| Command | What it runs |
| --- | --- |
| `composer repo-check` | `scripts/check.php`: one version everywhere, every `inc/` file loaded, every `bootstrap()` called, hooks only in `bootstrap()`, no closures on hooks |
| `composer lint` | PHPCS: WordPress VIP plus Human Made. Warnings fail |
| `composer analyse` | PHPStan at level max with WordPress's types |
| `composer test` | PHPUnit on the pure functions, with Brain Monkey for WordPress functions |
| `npm run test:unit` | Node's test runner on the pure functions in `blocks/zone/zone.view.js`. It is not part of `composer check` |

`npm test` runs the browser checks (`tests/e2e/`) against a running site
with the test theme active: `SITE_URL` (default `http://127.0.0.1:8080`)
and `WP_CLI`, the command that runs WP-CLI against it (default `wp`). CI
(`.github/workflows/ci.yml`) builds that site from scratch twice, once for
each release zip: WordPress, the test theme and Flight as the zip ships it (no
Meta Box). With the plain zip the theme brings Blockstudio, the oldest version
Flight supports; with the bundled zip only the zip does. Each runs
`wp flight deploy` and the browser checks, and fails on any PHP notice.

The test theme (`tests/theme/flight-test/`) is the smallest block theme
that places Flight's zones, so Flight is tested without the real theme. It
never ships.
