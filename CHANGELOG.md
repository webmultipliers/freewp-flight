# Changelog

Each version says what changed for the site, why, how it was checked, and
the commands to run after it deploys.

## 0.2.0

Records: sponsors, sponsorships and flights can be entered and audited in
wp-admin. Nothing shows on the site yet; that comes with delivery.

- **Sponsors** (Flight > Sponsors) are terms filed on sponsorships, with a
  Website field that keeps only web addresses. A sponsor that has
  sponsorships can't be deleted.
- **Sponsorships** (Flight > Sponsorships) open in the block editor. A
  sponsorship with flights can be moved to the trash, which flags its
  flights, but can't be deleted for good.
- **Flights** (Flight > Flights) are entered in a Meta Box panel:
  sponsorship (saved as the flight's parent), zone, target, start and end
  dates, tier, weight, and the stored-only frequency cap and goal. Every
  field starts empty and is saved exactly as chosen.
- **The Flights list** has a column for every key field, sortable, with
  zone and tier filters, the state worked out from the dates (Draft,
  Scheduled, Live, Ended, or Can't run), a Problems column and who changed
  it last. The Sponsorships list counts each one's flights by state.
- **Problems are warnings, never blocks**, shown in the list, above the
  edit screen and on the status line: no sponsorship, a sponsorship that is
  unpublished or in the trash, a zone the theme doesn't register, a target
  that was deleted or that the zone can't aim at, an end before the start,
  a missing end on a non-House flight, a missing tier or weight, and two
  Exclusive flights sharing a zone, target and dates. A sponsorship filed
  under other than one sponsor is flagged too.
- **Zones** are registered by the theme with
  `freewp_flight_register_zone()` on the `freewp_flight_zones` action, as
  the spec's appendix says. The status line counts them.
- **Private records.** No public pages, archives, search or sitemap
  entries. The block editor needs sponsorships and sponsors in the REST API,
  where WordPress lets anyone read what is published, so every route of
  them (records, revisions, autosaves, sponsors) answers only
  administrators. Only administrators manage any of it.

Permanent names (stored in the database): post types `flight_message`
(sponsorships) and `flight_placement` (flights), taxonomy `flight_brand`
(sponsors), meta keys `flight_zone`, `flight_target`, `flight_starts`,
`flight_ends`, `flight_tier`, `flight_weight`, `flight_cap`, `flight_goal`
and `flight_website`. They say "flight" and never "sponsor", because
blocker lists match that word and would break the editor for an
administrator with a blocker on.

Checked with `composer check` (40 unit tests) and the browser checks on
WordPress 7.1.5 with Blockstudio 7.7.15 and Meta Box 5.15.7 (13 checks): a
flight entered through its fields and saved exactly as chosen, every list
column, the Exclusive conflict in the list, the edit screen and the status
line, every REST door closed to signed-out visitors while the block editor
still reads them, the trash and delete rules, and the sponsor's website.
The PHP log stayed empty.

After deploy:

```sh
wp flight deploy
```

Nothing shows on freewp.com until the theme registers zones and places
them (a later theme pull request), so the Zones line will say none.

## 0.1.0

The foundation: Flight installs cleanly and does nothing a visitor can see.
Nothing is stored except the data version, and no page changes.

- **Dependency notices.** Without Blockstudio 7.7.15 or later, or without
  Meta Box, Flight runs nothing and tells administrators which is missing.
- **Upgrade routine.** Flight records the version its stored data was
  brought up to and runs any upgrade steps once, in order, under a lock,
  from the post-deploy command or an administrator's wp-admin visit, never
  from activation (a deploy doesn't activate) and never on a visitor's
  request. This version has no steps yet.
- **Post-deploy command.** `wp flight deploy` runs the upgrade, prints the
  status line and fails when a dependency is missing. `wp flight status`
  prints the status line.
- **Status line.** Flight > Overview in wp-admin shows the version, stored
  data, Blockstudio, Meta Box, whether Flight is running, the environment
  (only production will count) and whether an object cache is in use.
- **Standards and checks.** PHPCS (WordPress VIP plus Human Made), PHPStan
  at level max, PHPUnit, a repository check, browser checks on a small test
  theme inside this repository, CI for all of them, and a release workflow
  that tags each new version with an installable zip.
- **Docs.** `AGENTS.md`, the README and a copy of the spec.

Checked with `composer check` (23 unit tests) and the browser checks on
WordPress 7.1.5 with Blockstudio 7.7.15 and Meta Box 5.15.7: the deploy
command, the status screen, the missing Meta Box notice, the screen closed
to signed-out visitors, and an identical front page with Flight on and off.
The PHP log stayed empty.

After deploy:

```sh
wp plugin activate freewp-flight   # first time only
wp flight deploy
```
