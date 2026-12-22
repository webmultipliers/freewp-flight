# Abilities

A program can write creatives, book and stop flights, record orders and read
reports, through
WordPress's [Abilities API](https://developer.wordpress.org/apis/abilities-api/).
Adding or editing a sponsor and changing Settings are done in wp-admin only.
An ability runs the same code as wp-admin: the same checks, the same warnings,
the same change log. An MCP plugin that turns abilities into tools can offer
them to an AI assistant.

All of them need an administrator.

| Ability | What it does | |
| --- | --- | --- |
| `list-zones` | Every zone: the theme's and the ones made in wp-admin | Reads |
| `list-sponsors` | Every sponsor | Reads |
| `list-creatives`, `get-creative` | The creatives, with their problems | Reads |
| `list-flights` | The schedule, filtered by zone, target or state | Reads |
| `list-orders`, `get-order` | The orders, with their flights and problems | Reads |
| `list-packages` | What you sell: zones, term, places and price | Reads |
| `get-calendar` | Who has which places in each package, month by month | Reads |
| `get-status` | The status line | Reads |
| `get-report` | Delivery for a range of days, and order figures when asked | Reads |
| `get-change-log` | Who changed a flight or an order, when and how | Reads |
| `explain-decision` | Why a zone shows what it shows, on any page and device, at any time | Reads |
| `create-zone`, `update-zone` | Make a zone, change it, switch it on or off. A new one is off unless `on` is true | Writes |
| `create-creative`, `update-creative`, `publish-creative` | Write a creative | Writes |
| `create-flight`, `update-flight`, `publish-flight`, `end-flight` | Schedule, aim, start and stop a flight | Writes |
| `create-order`, `update-order`, `publish-order` | Record an order's terms | Writes |
| `create-package`, `update-package` | Write a package, change it, switch it off | Writes |
| `create-booking`, `renew-booking` | Book a package, or copy a booking to a new term. Both are drafts | Writes |
| `hold-booking`, `extend-booking` | Keep a draft's places until a day; move a booking's dates | Writes |
| `publish-booking` | Authorize the order and publish its flights and messages | Writes |
| `create-preview-link`, `revoke-preview-link` | A sponsor's preview link | Writes |
| `deploy` | What `wp flight deploy` does | Writes |
| `delete-creative`, `delete-flight` | Move to the trash. Off until you switch them on | Trashes |

Their full names start with `freewp-flight/`. Each describes its own input and
output: read them at
`/wp-json/wp-abilities/v1/abilities/freewp-flight/<name>`.

## Switching them off

Flight > Settings > Abilities has a switch for each one that changes
something. A switched-off ability stays listed and refuses to run.

## Over the REST API

Sign in as an administrator, for example with an
[application password](https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/#basic-authentication-with-application-passwords).
Abilities that read are GET, those that write are POST, and those that trash
are DELETE.

```sh
curl --user "admin:xxxx xxxx xxxx xxxx" \
  https://example.com/wp-json/wp-abilities/v1/abilities/freewp-flight/get-status/run

curl --user "admin:xxxx xxxx xxxx xxxx" \
  --header "Content-Type: application/json" \
  --data '{"input":{"id":123}}' \
  https://example.com/wp-json/wp-abilities/v1/abilities/freewp-flight/publish-flight/run
```

## Rules a program can rely on

- **What you send is what is saved.** Flight never fills in a value you left
  out. A booking is the one that copies: from the package you wrote, or from
  the booking it renews.
- **Read `get-calendar` before you book.** An overbooked package is saved and
  named as a problem, never refused.
- **New records are drafts.** Nothing shows until its `publish-` ability runs.
- **Problems come back as data** and never stop a save.
- **A `goal` or `cap` of 0 means none.** Leave a goal out on a Paid flight
  unless the sponsor bought a number
  ([why](hosting.md#cron-and-object-cache)).
- **An order's status change needs a `reason`,** kept in its log.
- **Order figures are internal.** Never send them to a sponsor.
