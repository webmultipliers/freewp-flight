# FreeWP Flight

First-party sponsorships for WordPress. You sell a spot on your site to a
sponsor; Flight keeps the sponsor, the agreement and the message, shows it
where your theme says, counts it without cookies, and reports on it.

- **No ad network, no outside script, no cookies.** Everything runs on your
  own site, and nothing is stored on a visitor's device.
- **Made for cached pages.** Every visitor gets the same page. A small script
  then asks your server what each spot shows, and the server answers with
  that one message.
- **Free and open source,** under the GPL, version 2 or later. Built for
  [FreeWP](https://freewp.com), where it runs today.

![Flight's Overview in wp-admin, listing problems in plain words: a zone with no House cover, a flight whose order isn't Authorized, a creative whose link isn't a web address.](docs/images/overview-problems.png)

## Is it for you?

Flight fits a site that sells sponsorships directly to sponsors and has a
theme you can edit. It serves no ad-network code, takes no payments and has
no sign-up for sponsors: you enter what you agreed, and it runs it.

Flight is still at 0.x. Stored data stays compatible from one version to the
next; what a theme or program relies on may still change, and the
[changelog](CHANGELOG.md) says so when it does.

## Requirements

- WordPress 7.1 or later, and PHP 8.2 or later
- [Blockstudio](https://blockstudio.dev) 7.7.15 or later, the free, open
  source block framework Flight's blocks are built with. The bundled download
  includes it
- Any theme. You make [zones](docs/zones.md) in wp-admin, and a theme can
  [register its own](docs/themes.md)

## Install

Each [release](https://github.com/webmultipliers/freewp-flight/releases/latest)
has two downloads. They hold the same Flight:

| Download | Choose it when |
| --- | --- |
| `freewp-flight-bundled.zip` | Your site doesn't have Blockstudio. It is inside, and there is nothing else to install |
| `freewp-flight.zip` | Your site already has Blockstudio, as a plugin or in its theme |

Not sure? Take the bundled one. If your site turns out to have Blockstudio,
Flight uses that copy and leaves its own alone.

1. In wp-admin, open Plugins > Add New > Upload Plugin, upload the zip and
   activate it. The bundled zip is about 15 MB; if your host refuses it, raise
   the upload limit or unpack it into `wp-content/plugins/`.
2. Open Flight in wp-admin. "Get started" makes your first
   [zone](docs/zones.md) and puts a message of your own in it, with no code.
3. [Book your first sponsor](docs/operating.md).

### Update

A new release shows on the Plugins screen, and you update Flight there like any
other plugin. WordPress checks for one twice a day; "Check for updates" beside
Flight checks now. Then run `wp flight deploy`, or open wp-admin as an
administrator, so stored data is brought up to date. If you turn on automatic
updates, that last step waits for the next time an administrator opens wp-admin.

Versions before 0.30.0 don't check for updates. Upload a newer zip once,
choosing "Replace current with uploaded", and the next ones show by themselves.

A site keeps the download it has. To switch to the other one, upload it the
same way: they replace each other, and your data stays.

- **The bundled Blockstudio is updated only with Flight.** With the bundled
  download, new Flight releases bring new Blockstudio versions.
- **Installing the Blockstudio plugin later:** first replace the bundled
  download with `freewp-flight.zip`, then activate the plugin. While the
  bundled copy is running, WordPress refuses to activate a second one
  ("Cannot redeclare blockstudio_get_relative_path()"); the site keeps
  working.

## How it fits together

```
Sponsor ──> Creative ──> Flight ──> Zone (a place on your site)
   │                       │
   └──────> Order <────────┘
```

- **Sponsor:** the organisation behind a message.
- **Creative:** the message: a text ad, an image ad, or a custom one built in
  the block editor.
- **Order:** the terms you agreed: kind (Paid, Comp or House), amount and
  dates. It never reaches a page.
- **Flight:** one creative in one zone, between two dates, at a tier
  (Exclusive, then Paid, then House) and a weight, optionally aimed at
  pages, devices, days and hours.
- **Zone:** a named place on your site, made in wp-admin or by your theme.

## What it does

- **Decides on the server, at each visit.** Of the flights that may show, the
  highest tier wins, then a weighted draw. The answer holds the winner and
  nothing about what else could have shown.
- **Counts served and viewable impressions and clicks,** as totals per flight
  and day. Each showing carries a signed token and counts once.
- **Reports** on delivery and on orders, with a CSV you can send a sponsor.
- **Previews:** a private link a sponsor opens to see a creative in place
  before it runs.
- **Says what is wrong in plain words** and never blocks a save.
- **Explains itself:** an inspector in the admin bar shows administrators why
  each zone shows what it shows.
- **Works with programs:** nearly every job is also a WordPress
  [ability](docs/abilities.md), for the REST API and MCP clients.

Not yet: spreading a flight evenly toward its goal (it stops when the goal is
reached), and a frequency cap across pages, which would need storage on the
visitor's device.

## Privacy

Flight counts totals per flight, zone and day. It sets no cookie, stores
nothing on the visitor's device, and keeps nothing that identifies a visitor.
So that a showing counts once, a scrambled form of its random token is kept
for about a day; it says nothing about who saw it. With a persistent object
cache, a shortened, scrambled form of the sender's network address is held in
memory for a few minutes to limit repeats, and never written down. The same
form is kept for up to five minutes when someone opens a sponsor's preview
link. Suggested
text for your privacy policy is added to Settings > Privacy.

## Documentation

| Guide | For |
| --- | --- |
| [Running Flight](docs/operating.md) | Whoever books sponsors in wp-admin |
| [Zones](docs/zones.md) | Whoever makes zones in wp-admin |
| [Zones in your theme](docs/themes.md) | Theme developers |
| [Hosting and caching](docs/hosting.md) | Whoever runs the site: page caches, CDNs, optimisers, cron, commands |
| [Abilities](docs/abilities.md) | Programs, the REST API and MCP clients |
| [The spec](docs/spec.md) | What Flight does and why, in full |
| [Changelog](CHANGELOG.md) | What changed in each version |

## Help and contributing

Bug reports, ideas and pull requests are welcome. Questions and bugs go to
the [issues](https://github.com/webmultipliers/freewp-flight/issues), and
[`CONTRIBUTING.md`](CONTRIBUTING.md) says how to set up, test and send a
change. Report security problems privately, as [`SECURITY.md`](SECURITY.md)
says.

## License

GPL-2.0-or-later: see [`LICENSE`](LICENSE). The bundled download also holds
[Blockstudio](https://github.com/inline0/blockstudio), GPL-2.0-or-later, with
its own license file.
