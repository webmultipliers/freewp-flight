# Hosting and caching

What a site's host, cache and optimising plugins need to know about Flight.

## Page caches and CDNs

Cache pages as you do now. A page holds only empty zones, so it never needs
clearing when a flight starts, ends or changes. Clear it after changing the
label's wording in Settings, after making a zone, or after an update whose
[changelog](../CHANGELOG.md) entry says so.

Each page names itself in its head (`<meta name="flight-page">`), the same for
every visitor, and the script sends that name so a flight can be aimed at it. A
cached page from before 0.32.0 has no name: a flight aimed at pages, or kept off
some, doesn't show there until the page is cached again.

Once a page has loaded, the script posts to these addresses on your own site:

| Address, under `/wp-json/blockstudio/v1/fn/freewp-flight/zone/` | What it does |
| --- | --- |
| `decide` | Answers what each zone near the screen shows |
| `count` | Counts a showing served, viewed or clicked |
| `read` | Answers a sponsor's preview link |

- **Never cache them.** They are POST and answer `no-store`; make sure no rule
  of yours caches `/wp-json/` regardless.
- **They must work for signed-out visitors.** A security plugin that closes the
  REST API to visitors closes every zone.
- **Each page view with a zone costs one small uncached request** to decide,
  and about two more to count each creative shown. Watch your server's load
  when you start, and set a rate limit on these addresses at the CDN.

## Optimising plugins

- **Delaying JavaScript** until the visitor's first touch holds sponsored
  messages back too. Exclude Flight's script: its tag contains
  `freewp-flight-zone`.
- **Removing unused CSS** can strip the zones' styles, because a zone is empty
  when the page is examined. Exclude pages with zones, or the zone's
  stylesheet.

## Behind a proxy

Flight limits how many messages one sender may post, by a shortened, scrambled
form of the network address. If your proxy doesn't put the visitor's address
in `REMOTE_ADDR`, everyone seems to be one sender. Return the address your
host vouches for:

```php
add_filter( 'freewp_flight_sender_address', 'mysite_sender_address' );
```

## Cron and object cache

- **Cron:** an hourly job rebuilds the list of flights that may show, and
  another deletes used tokens. WordPress's visit-driven cron is enough; a real
  server cron runs them on time.
- **Object cache:** optional. Without a persistent one, the limit on messages
  from one sender is off, and the status line says so. Each showing still
  counts only once, but a script that keeps asking gets a new showing each
  time. It can fill the counts and use up a flight's goal, which ends that
  flight. Add an object cache or a rate limit before you sell by goal.

## Production, staging and local copies

Counting runs only where `wp_get_environment_type()` is `production`, which is
what WordPress assumes when nothing is set. On a staging or local copy, set
`WP_ENVIRONMENT_TYPE` to `staging` or `local`, so its visits aren't counted.

## Commands

```sh
wp flight deploy        # after every update: upgrade steps, list rebuild, status
wp flight status        # the status line, also on Flight > Overview
wp flight counting off  # stop counting on production (on starts it again)
```

`wp flight deploy` is safe to run any number of times. A site that updates by
deploying files should run it after each deploy. Without WP-CLI, an
administrator's next wp-admin visit runs the same upgrade steps.

## Updates

A site that installed a release zip asks GitHub twice a day, from WordPress's
cron, whether there is a newer release, and again when an administrator opens
the Plugins or Updates screen. It reads one public file; GitHub sees your
server's address and what WordPress sends with every request it makes (its
version and your site's address). No visitor's request ever does this, and
nothing about visitors is sent. The server must be able to reach `github.com`.

A site that deploys Flight from the repository, or keeps it as a Git checkout,
is never offered an update: its deploys bring it.

**Updating several sites with WP-CLI.** `wp plugin update` keeps each download
and uses it again for the same plugin and version, and both Flight downloads
count as the same plugin. If one account updates a site that has
`freewp-flight.zip` and then one that has `freewp-flight-bundled.zip`, the
second gets the plain copy and loses its Blockstudio. Clear the kept downloads
in between:

```sh
wp cli cache clear
```

If it has already happened, upload `freewp-flight-bundled.zip` again. The
Update button in wp-admin isn't affected.

## Which Blockstudio runs

Flight needs one copy of [Blockstudio](https://blockstudio.dev), and the
status line names its version. When a site has several, the Blockstudio plugin
comes first, then a copy in the theme, then the one inside
`freewp-flight-bundled.zip`. They never run together, and Flight says so when
the one that runs is too old for it.

## Removing Flight

Deactivating Flight changes no data. Deleting it keeps its data too, unless
you chose otherwise under Flight > Settings > Data.
