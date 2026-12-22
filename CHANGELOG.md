# Changelog

Each version says what changed for the site, why, how it was checked, and
the commands to run after it deploys.

## 0.33.0

Packages and bookings. Until now a sponsorship was an order, a creative and a flight for each zone, made one by one, with nothing to say what was still open. This is Release 3 of the spec.

- **Packages.** Write down what you sell once: its zones and pages, how long it runs, how many sponsors share it, and the price. Leave the price empty for "Ask".
- **The calendar.** Packages down the side, months across. Each cell says how many places are taken and by whom, and an open one books it.
- **Book it on one screen.** Choose the sponsor, the package and the first day, and add the message now or later. Flight makes the draft order and a draft flight for each zone. "Publish everything" puts it live.
- **Hold a place** until a day you choose. It opens again by itself.
- **Renew** copies a booking to a new term as a draft. You enter the first day.
- **Change the dates, pause, resume, end, cancel, or add or swap a message** on the same screen.
- **Overbooking is a warning, never a block.** Every booking it touches says so.
- **A sponsor with two messages in a package keeps one share.** The two take turns inside it, so they don't show more often than a sponsor with one.
- **For programs:** `list-packages`, `create-package`, `update-package`, `get-calendar`, `create-booking`, `publish-booking`, `hold-booking`, `extend-booking` and `renew-booking`. `create-order` and `update-order` take `package`, `places` and `hold`. Each that writes has a switch in Settings.

**The Flight menu changes.** It gains Calendar, Bookings and Packages. Orders and Flights leave it: "All orders" and "All flights" on the Bookings screen open the same lists.

Orders and flights that exist now are untouched, run as before, and are listed under Bookings. They aren't on the calendar, because no package was chosen for them. An order's Package field puts one there.

Checked: `composer check` with new tests for terms, places, holds and overbooking, `npm run test:unit`, and the browser checks. A new set books a four-place monthly package, publishes it and renews it in under two minutes, has two people book the last place at the same moment and finds both warned, and fails if a new screen scrolls on a 1366 by 768 laptop.

After it deploys: `wp flight deploy`.

## 0.32.0

Aim a flight. Until now a flight ran in a whole zone or for one category. It can now say exactly where and when it runs. This is Release 2 of the spec.

- **Where:** any number of pages, posts, categories, tags, post types and their lists, the home page and search results. A category or tag covers its page, its posts and the categories under it.
- **But not on:** the same choices, left out. This always wins.
- **Devices:** phone, tablet or desktop, by the width of the window.
- **Days and hours:** days of the week, and a start and end time in the site's time zone. Hours can run past midnight.
- **The Flight panel is two columns now:** what runs and when on one side, where it runs on the other. Target is only there for a zone that asks for a category.
- **The closest match still wins within a tier.** A flight aimed at the page comes before one that runs anywhere.
- **The inspector says which rule kept a flight out,** and tries another device, day or hour.
- **Two Exclusive flights that can never meet no longer warn,** such as one for phones and one for desktops.
- **For programs:** `create-flight` and `update-flight` take `on`, `except`, `devices`, `days`, `opens` and `closes`; `explain-decision` takes a page and a device.

To make this work, each page names itself in its head, the same for every visitor, and the script sends that name and phone, tablet or desktop with its question. Neither is stored. The suggested privacy policy text says so: a site that copied the earlier text should update it.

Flights that exist now have no rules and run as before.

Checked: `composer check` with new tests for every rule, `npm run test:unit`, and the browser checks with a new set that aims one flight at three categories but not one post, on phones, on weekdays, and reads each reason in the inspector. Looking up a page's categories took 1.2 ms, and 2.4 ms at the 95th percentile, with nothing cached.

After it deploys: `wp flight deploy`, then clear the page cache once. A page cached before this version doesn't name itself, so a flight with page rules stays off it until it is cached again.

## 0.31.0

Zones without code. Until now a theme had to register every zone and place it. Anyone can now make one in wp-admin and see their own message on the site, on any theme. This is Release 1 of the rewritten spec.

- **Make a zone under Flight > Zones.** Give it a name, choose what it can show and where it goes: after a paragraph, before a heading, in the middle, before or after an article; after every few posts in a list; under the site's header or above its footer; or where you put it, with a block, the shortcode `[freewp_flight_zone zone="…"]` or PHP. Choose the kinds of page and the categories, or everything except some.
- **"Show me where"** opens a real page at the zone, with the inspector on.
- **The Zones screen is new.** The list of zones is beside the one you chose, with a tab for what's on in it and a tab for its settings. A theme's zone is listed too, and is still changed in the theme.
- **Get started.** A site with no zone or no flight has a first tab on the Overview that goes from nothing to a message on the site in three steps.
- **A post can keep zones off it,** with a switch in the editor's sidebar.
- **A better plain look.** Flight's own zone style uses the theme's type and colours in a thin frame and holds its room before the message comes. A theme that styles the zone itself, as freewp-theme does, looks as before.
- **Off, not gone.** A zone can be switched off: it is on no page and keeps its flights and counts. One that was never used can be deleted.
- **Two abilities,** `create-zone` and `update-zone`, do the same for a program. A zone one makes is off until it says `on`. `list-zones` now says where each zone comes from and whether it is on.

A page builder's page is one block to Flight, so a zone goes before or after it, or inside it with the shortcode, never in the middle of it. Pages your host or a plugin has cached show a new zone once they are cleared.

Nothing changes on freewp.com until someone makes a zone there: its three zones stay the theme's.

Checked: `composer check` with new tests for which pages a zone is on and where it goes, `npm run test:unit`, and the browser checks with new ones for the screen, the places and the first run. By hand on Twenty Twenty-Five, Twenty Twenty-Four, Twenty Twenty-Three, Twenty Twenty-One, Twenty Sixteen and Astra, and with Elementor and Beaver Builder: every place, no broken markup, no sideways scroll.

After it deploys: `wp flight deploy`.

## 0.30.0

Flight updates from the Plugins screen, like any other plugin.

- **New releases show in wp-admin.** A site that installed either release zip is offered the next one, with WordPress's own Update button and its automatic updates switch. It works the way Blockstudio's updates do: the same library (Plugin Update Checker) reads a small file attached to the latest GitHub release.
- **Each site keeps the download it has.** The plain and bundled zips have a file each, so a site with the bundled one gets the next bundled one, with its Blockstudio.
- **A site that deploys from the repository, as freewp.com does, is never offered an update.** The library is in the release zips only, and a Git checkout is left alone.
- **Nothing on visitors' pages changes.** The check runs twice a day from cron and in wp-admin, and Flight sends no details of the site with it beyond what WordPress adds to every request.
- **One last upload by hand.** Versions before this one don't check, so a site on 0.29.0 or older uploads this zip once.

Vinny's call, 2026-12-22; it replaces the 2026-12-20 choice of no updater.

Checked: `composer check` with a new `UpdatesTest`, `npm run test:unit` and the browser checks on both zips, with a new one for what is offered and what is asked for. On a local WordPress 7.1.5, each zip went from 0.29.0 to this version by upload, then to a made-up 0.31.0 with the Update button: the version, the stored data and the right download were in place afterwards, and the PHP log was empty.

After it deploys: `wp flight deploy`.

## 0.29.0

The docs, the spec and the code say the same thing again, after an audit found where they had drifted.

- **A note before you edit something in use.** A flight or a creative that is live, or that has counts, says so on its edit screen: what a change does to the numbers, and when to make a new one instead. The spec promised this and nothing did it.
- **The spec no longer promises what isn't built:** impressions and clicks in the Flights and Sponsors lists, previews inside the editor at set widths, an inspector link and placement on the Zones screen, a date filter on `list-flights`, ESLint, Blockstudio's PHPStan preset and a run with an ad blocker. Its list of later work names the ones worth building.
- **The guides are exact about programs.** Adding a sponsor and changing Settings are done in wp-admin only.
- **Two error codes got Flight's prefix:** `freewp_flight_reason_needed` and `freewp_flight_not_found`. A program that checks for the old ones needs the new names.
- **The suggested privacy policy text** covers sponsor preview links, which keep a scrambled sender mark for up to five minutes.
- **A release waits for its checks.** The zips are published only after every check has passed on that commit.

Checked: `composer check`, `npm run test:unit` and the browser checks, with a new one for the note.

After it deploys: `wp flight deploy`.

## 0.28.0

Two rare races closed, both when several requests do the same thing at the same moment.

- **One holder for a lock.** The upgrade and the candidate list each run under a lock, so only one request does the work. WordPress's `add_option()` replaces a row another request has just added and still reports success, so in tests two to four of four processes got the same lock. Flight now takes, takes over and releases a lock with one database statement each, and exactly one request wins.
- **A change made during a rebuild is never lost.** When the candidate list is being rebuilt, another change leaves a mark so the next request rebuilds again. That mark could be deleted or never written because of a cached copy, and the change then waited up to an hour. Now only a mark older than the rebuild is removed.

Checked: `composer check`, `npm run test:unit` and the browser checks, with a new one in which ten processes ask for one lock at the same moment, first when it is free and then when its holder died.

After it deploys: `wp flight deploy`.

## 0.27.0

Goals and sponsors, made safer.

- **A goal used up suspiciously fast is a problem you can see.** A script that loads your pages over and over can use up a flight's goal, and the flight then stops. When one day serves half of a goal or more, on a flight booked for a week or longer, the flight lists that day and the number as a problem. The Goal field and the guides now say to leave the goal empty on a Paid flight unless the sponsor bought a number.
- **Programs can set a goal and a frequency cap.** `create-flight` and `update-flight` take `goal` and `cap`, and every flight answer includes them. Before, `update-flight` ignored a goal and reported success.
- **A sponsor's slug is locked once anything is counted for it,** as the spec always said. Its edit form says so, and the REST API refuses the change. The name can still change.
- **`list-sponsors` and the Report's sponsor list are complete.** Both stopped at 200 without a word.

Checked: `composer check`, `npm run test:unit` and the browser checks, with new ones for the goal, the cap, the warning and the slug.

After it deploys: `wp flight deploy`.

## 0.26.0

Flight says when a flight can't show. A flight could be listed as Live, with no problems and counted as its zone's House cover, while the server never picked it. The screens worked out a flight's state from its own fields; the decision also looks at its creative and its goal. Now both use the same rules.

- **A flight that can't show is never Live.** When its zone has no style for its creative's format, its creative is missing something or isn't filed under exactly one sponsor, or its goal is reached, its state is "Can't run" and its problem says why. That holds in the lists, on the Overview and the Zones screen, in the status line and in the abilities.
- **House cover is real cover.** A House flight that can't show no longer counts as cover, so the Overview lists that zone.
- **The warning comes early.** A draft or scheduled flight with an unfit creative is listed before its first day.
- **An Exclusive flight that shuts out a Paid one is a warning on both.** An Exclusive flight on Any, or on the same target, takes every showing the Paid flight was booked for on the days they share. Until now nothing said so.
- **What visitors see doesn't change:** the server already refused these flights.

Checked: `composer check`, `npm run test:unit` and the browser checks, with new ones for each reason.

After it deploys: `wp flight deploy`. Then look at Flight, Overview, Problems: a flight listed there for the first time was not showing before either.

## 0.25.0

Two downloads, and guides for any site. Flight is open source, but installing it meant finding Blockstudio first, and its docs were written for freewp.com.

- **Each release has two zips.** `freewp-flight.zip` is Flight alone, as before. `freewp-flight-bundled.zip` is the same Flight with Blockstudio 7.7.16 inside, so a site without Blockstudio installs one thing. Both unpack to the same folder, so either replaces the other and nothing is lost.
- **The bundled Blockstudio gives way.** It loads after the theme, and only when neither the Blockstudio plugin nor the theme brought a copy. To install the Blockstudio plugin later, replace the bundled zip with the plain one first: WordPress refuses to activate the plugin while the bundled copy runs.
- **The notice for a missing Blockstudio** now names the bundled zip as the other way to fix it.
- **The docs start from a visitor who has never seen Flight.** A shorter README, and guides for [running Flight](https://github.com/webmultipliers/freewp-flight/blob/main/docs/operating.md), [zones in a theme](https://github.com/webmultipliers/freewp-flight/blob/main/docs/themes.md), [hosting and caching](https://github.com/webmultipliers/freewp-flight/blob/main/docs/hosting.md) and [abilities](https://github.com/webmultipliers/freewp-flight/blob/main/docs/abilities.md).
- **On freewp.com nothing changes:** its theme brings Blockstudio, as before.

Checked: `composer check`, `npm run test:unit`, and every browser check on a site made from each zip, now also in CI: the plain zip with Blockstudio 7.7.15 in the theme, the bundled zip with no other Blockstudio. By hand: installing the bundled zip over the plain one, and the theme's copy winning over the bundled one.

After it deploys: `wp flight deploy`.

## 0.24.0

The server decides. Until now Flight published a list of everything that could show, the manifest, and each visitor's browser picked from it. Vinny's call on 2026-12-21: that exposed every option, sent content before anything was decided, and wasn't a decision engine. Now the page asks, the server decides for that request, and only the creative that won is sent.

- **One request, one answer.** For the zones on the screen or within one screen of it, the script posts one request. The server applies the same rules as before (tier, exact page before Any, not yet shown on the page, weighted draw) and answers with each zone's one creative. No tier, weight, date, goal or other flight leaves the server, and the public manifest address is gone (404). Answers are never cached.
- **Changes take effect at once.** The winner is read again from its own records before it is answered, so an ended flight, a paused order or an unpublished creative can't show, even a second after the change. If the winner can't show, the next one down does. Goals are checked at every decision, so a flight no longer runs up to an hour past its goal.
- **Only what Flight decided can be counted.** Each creative comes with a signed token, and served, viewable and click each count once for it. Before, anyone could post a count for any live flight, and without an object cache nothing stopped a repeat. Used tokens are kept only as hashes, in a new table, `flight_used`, and deleted after about a day.
- **What counts as one changed.** Each creative drawn in a zone is now one showing. The same flight in two zones on a page used to count once and now counts twice, and a second click on a showing no longer counts. The Report says so for any range that includes the day of the change.
- **An open page keeps up.** It asks again every five minutes, or when a flight on it ends, while its tab is in view. What may still show stays; the rest is replaced or closed.
- **The inspector and `explain-decision` use the same code** as visitors' decisions. The rules' second copy, in JavaScript, is deleted.
- **When the server doesn't answer** within three seconds the zone closes, as it did when the manifest couldn't be read.
- **For themes:** nothing to change. `data-flight-source` now holds the decision address, and the events and `data-flight-*` hooks are the same. The `deploy` ability returns `candidates_rebuilt` in place of `manifest_rebuilt`.

A decision is a small uncached WordPress request on each page view with a zone, which the manifest avoided. Watch the server's load after this deploys, and set a rate limit on `/wp-json/blockstudio/v1/fn/freewp-flight/zone/*` at the CDN.

Checked: `composer check` (new tests for the engine, the tokens and the decision address), `npm run test:unit`, and every browser check on a local site, with no PHP notice logged. On the same local site, with 50 running flights and a year of counts, a decision for three zones took about 30 ms more than a bare WordPress request: 95% were answered within 91 ms with four requests at a time on four PHP workers. That says nothing about the live host, where it has not been measured.

After it deploys: `wp flight deploy`, then purge the page cache. Pages cached before then name the old address, and their zones stay closed until the cached copy is replaced.

## 0.23.0

Booking checks before a booking is saved. From the hardening plan Vinny approved on 2026-12-20: Flight explained an Exclusive conflict after the save; now it shows before. Problems stay warnings, so nothing is ever blocked.

- **The Schedule panel warns at once.** Choosing Exclusive with a zone, target and dates that another published Exclusive flight already has shows a warning naming that flight, as the fields are picked, before saving. Saving still works, and the conflict is then listed as a problem as before.
- **The Zones screen shows bookings by page.** Under the zone table, "Booked by page" lists each zone and page (category or Any) with a Paid or Exclusive booking in the next three months, month by month, with Exclusive named and two Exclusives marked as a conflict. Only flights their order lets run are counted, as in the zone table.
- **One rule for both.** The panel's script and the saved check use the same rule, now `Schedule\exclusive_conflicts()`.

Checked: `composer check` (new tests for `Schedule\exclusive_conflicts()`, `Zones\Screen\by_target()` and the month wording), and browser checks for the panel's warning and the Booked by page table.

After it deploys: `wp flight deploy`.

## 0.22.0

A flight stops at its goal. From the hardening plan Vinny approved on 2026-12-20: the goal field was stored and only reported, so a flight sold as a number of impressions ran on past it.

- **Reaching the goal takes a flight out.** A flight with a goal leaves the manifest once its served impressions, over its whole life, reach the goal. It happens at the next rebuild: the hourly one, or any save, so a flight may run up to an hour past its goal. A flight with no goal runs to its end date as before. The Paid or House flights under it fill the zone in its place.
- **It says so everywhere.** The flight's edit screen, the Flights list's Problems column and the Overview list "Its goal of N served impressions is reached"; raise the goal to run it on, or end it. The inspector and the `explain-decision` ability give the reason `goal`.
- **Nothing stored changes.** The goal is the same `flight_goal` field; only its help text now says what it does. Goals count served impressions, as the order report already did. Counting runs only on production, so elsewhere a goal is never reached.

Checked: `composer check` (new tests for `Manifest\reached()` and the `goal` verdict), and a browser check that a flight whose served count meets its goal leaves the manifest and comes back when the goal is raised.

After it deploys: `wp flight deploy`.

## 0.21.0

Clearer warnings, and a guide to running Flight. From the hardening plan Vinny approved on 2026-12-20: problems stay warnings and nothing here changes what shows.

- **An Authorized order marked Overdue is a problem.** Its flights still show, because payment never stops delivery, but it is now listed on the order, the Orders list and the Overview, so it isn't forgotten. Pause the order to stop its flights.
- **Order terms ending soon are on Coming up.** The Overview's Coming up tab now also lists published, Authorized orders whose term ends in the next 14 days, so a renewal, a make-good or closing the order happens before its flights stop.
- **A day with many refused messages warns.** When today's refused messages pass half of today's served impressions, with at least 100 refused, the status line (and `wp flight status`) adds a "Refused today" warning and the Overview lists it. It may mean a flood of fake counts or a broken page; the Report's Filtered table says which reason. Counting goes on as switched.
- **The Report says when the server's own checks are off.** On a site with no persistent object cache, the Delivery tab says that one count and one click per page view, a click only after an impression, and the repeat limit run in the browser only.
- **A guide for running Flight**, `docs/operating.md`: booking a sponsor, booking Exclusive, House cover, make-goods, pausing and renewing, and what each field does today (the frequency cap and the goal are stored, not enforced).

Checked: `composer check` (new tests for the Overdue problem, the orders ending soon and the refused warning).

After it deploys: `wp flight deploy`.

## 0.20.0

Getting Flight ready for sites other than freewp.com. Vinny's calls, 2026-12-20: Flight is distributed as GitHub release zips with no updater, sites get Blockstudio as a plugin, and the name stays FreeWP Flight.

- **No look-alike updates.** The plugin header now has an `Update URI` pointing at the repository. WordPress then never offers a WordPress.org plugin that happens to share Flight's folder name as an "update" to Flight. Flight has no updater of its own (Vinny's call): a site installs each new release zip by hand.
- **Suggested privacy policy text.** Settings > Privacy now has a FreeWP Flight section that says what Flight counts and keeps: totals per message and day, no cookies, nothing on the device, and the shortened, scrambled network address held in memory for minutes for the repeat limit (`inc/privacy/`). It is a suggestion for the owner's policy, not added to it.
- **Wording for any site.** The plugin description no longer says "FreeWP's own". When Blockstudio is missing, the notice says to install the free Blockstudio plugin from its GitHub releases, or use a theme that bundles it. The status line on a non-production site no longer names Fathom, which is FreeWP's analytics and not Flight's.

Checked: `composer check` (repository check, PHPCS, PHPStan level max, PHPUnit). `npm run test:unit`. On a local WordPress 7.2 site, Settings > Privacy listed the FreeWP Flight section. The browser checks run in CI.

After it deploys:

```sh
wp flight deploy
```

## 0.19.0

Flight no longer needs Meta Box. Vinny's call, 2026-12-20: Flight should run on WordPress and Blockstudio alone.

- **Flight draws its own field panels.** The Schedule panel on a flight and the Order panel on an order were drawn by the Meta Box plugin. Flight now draws them itself with WordPress's meta box API: the same fields, in the same order, with the same names. Dates use the browser's own date field, which saves `2026-01-01` as before. The Creative and Order choosers are plain dropdowns listing every creative and order by title, with its ID and, when it isn't published, its status.
- **Nothing stored moves.** Meta Box only drew the panels; every value was already plain post meta, the flight's parent, or the order's sponsor term, read without Meta Box. No upgrade step.
- **Saving never drops a value nobody touched.** A saved zone the theme no longer registers, a target no zone aims at, or a creative that was trashed stays chosen and is kept, where Meta Box's dropdown would have emptied it on the next save. A date or number the browser's own field can't show is shown as text, so it is kept too. An order filed under several sponsors (only possible from outside the panel) stays as filed unless one is chosen.
- **Meta Box is no longer a dependency.** Flight no longer stops without it, the status line has no Meta Box row, and CI no longer installs it. Keep Meta Box active on freewp.com: the theme's offer and vendor screens use it.

Checked: `composer check` (new `FieldsTest` for what a panel keeps and writes), and the browser checks on a site with no Meta Box: a flight and an order entered in the panels are saved exactly as chosen, the status change reason still reaches the status log, and Flight runs with no Meta Box installed.

After it deploys: `wp flight deploy`.

## 0.18.13

Abilities that check what they are given and say exactly what they saved. From the outside code review of 0.17.1 (item 23).

- **Unclear input is refused before anything is written.** `create-creative` and `update-creative` given both `content` and a format's fields, or two formats' fields, quietly used one and dropped the other. They now answer 400 and change nothing. A negative sponsor or image ID quietly cleared the sponsor or image; the input schema now refuses it.
- **A failed create leaves nothing behind.** `create-creative`, `create-flight` and `create-order` made the draft first and wrote its fields after, so a failure left a half-made draft that a retry would duplicate. Now the draft is taken back when the rest fails.
- **A partly saved change says so.** When a change saved some fields and then failed (a sponsor that couldn't be set, a field that wasn't stored), it answered with a plain error, or for orders with success. Now every field written is checked, and such a change answers `freewp_flight_partly_saved`, naming what was saved.
- **A value with a backslash is stored as given.** WordPress unslashes what it stores, so a backslash in a field written by an ability was lost. Values are now slashed before they are stored. A reference that is a link is cleaned before it is written, as the field itself does, so it isn't reported as a failure.

Checked: `composer check`, and the abilities browser check that content and fields together are refused with nothing made, and that a negative sponsor is refused.

After it deploys: `wp flight deploy`.

## 0.18.12

Order figures that move once a day and say when there is no honest number. From the outside code review of 0.17.1 (items 30 and 21).

- **Proration counts whole days.** An order's amount to date counted today as a day already gone, so on its first day it showed a full day earned and every figure jumped at midnight. Now only whole days count: nothing on the first day, the last day once it is over. The spec always said "the days that have passed"; the code now does.
- **A Paused order shows a dash.** A Paused order went on earning by the calendar. When it paused isn't part of the order, so its figure to date is now a dash, labelled Paused, until it runs again. Its agreed amount still counts in the totals.
- **Sell-through keeps a trashed order's kind.** Delivery under an order that was later trashed moved to "no order". Now it keeps the order's kind. The kind is still the order's kind today, not when it ran (the totals keep the order, not its kind), and the code says so. Two categories with the same name were already kept apart in 0.18.4. A Completed order is final whatever its term, as the spec says.

Checked: `composer check` (first day, last day, paused), and the report browser check with a term that has run ten whole days.

After it deploys: `wp flight deploy`.

## 0.18.11

Refused messages can't load the database, and a shared address can't be shut out of previews for good. From the outside code review of 0.17.1 (item 20).

- **Refused messages stop being written past a tally.** Every refused counting message wrote to the database, so a flood of bad messages meant a flood of writes. Now each day's tally for one reason and flight stops at 100,000. With an object cache, messages past it never reach the database; without one, the row stops changing.
- **Preview limits use fixed five-minute windows.** The preview address allows 30 asks in five minutes from one sender, but each ask pushed the five minutes on, so steady asking kept a sender shut out for good. Now the window is fixed and the tally stops being written once a sender is over it.
- **A host behind a CDN can name the visitor's address.** The repeat limits read REMOTE_ADDR, cut to its first half. Behind a CDN that doesn't pass the visitor's address on, every visitor would seem to come from the CDN and share one limit. The new filter `freewp_flight_sender_address` lets the site return the address its host vouches for. On freewp.com today (behind BunnyCDN) counting's repeat limit is off, because it needs an object cache and the site has none; the preview limit does run. Whether REMOTE_ADDR there is the visitor's or Bunny's still has to be checked with the host before an object cache is added.

Checked: `composer check`.

After it deploys: `wp flight deploy`.

## 0.18.10

The Overview lists every open problem, and orders warn about more. From the outside code review of 0.17.1 (items 28 and 29, and two smaller ones).

- **Overview's Problems tab lists creatives' problems and unexplained status changes.** It said it listed every open problem, but a creative's problems (no sponsor, a missing field, a link that isn't a web address, blocks left out) showed only on the Creatives list, and an order status changed without a reason only on the Orders list. Both are on the Problems tab now, and the status line counts an order with an unexplained change among orders with problems.
- **More order warnings.** A Paid order whose amount is 0 (Comp or barter is the kind for nothing charged), a due date that isn't a real day, and a payment past its due date still marked Unpaid are now listed as problems. As always they are warnings: the payment state never stops a flight.
- **A reference is one line and never a link in any form.** It already refused `https://` and `www.` addresses. It now also refuses `//host` addresses and `mailto:`, `javascript:`, `data:` and similar, and keeps a reference on one line.
- **Stored values stay as entered.** The review suggested cleaning every field as it is saved. Flight keeps what an administrator or a program writes, as this site's rule is that code never overwrites a chosen value, and instead names every value it can't use as a problem and never acts on it. The checks above close the gaps the review found.

Checked: `composer check` (the new order problems and references), and the Overview browser check lists a creative filed under no sponsor.

After it deploys: `wp flight deploy`.

## 0.18.9

Custom creatives that run only their own blocks, can't call other sites or borrow the theme's look, and never go stale. From the outside code review of 0.17.1 (items 13, 14, 15 and 16).

- **Only the canvas's own blocks are rendered.** Preparing a custom creative rendered every block in its content. The editor offers only paragraph, heading, image, buttons and group, but content written through an ability, the REST API or an import could hold an embed, a shortcode or any dynamic block, and its render code ran on save. Now every other block is left out, with what it holds, before anything renders, and the creative lists what was left out as a problem.
- **A text ad or image ad inside a custom creative is left out, and says so.** A text ad put in a group made the whole canvas a custom creative and served the text ad's editor preview: its button as plain text and no sponsor link. Now a format block inside a custom creative is left out and named in the problem, which says a text ad or image ad is served only on its own.
- **Images only from the media library.** A custom creative could show an image from any web address, so a sponsor's tracking pixel could see every reader's address. Now an image keeps its address only when it is in the site's uploads; any other loses it and isn't shown.
- **Only WordPress's own classes.** Any class was kept, so a creative could take the theme's classes and look like an offer row. Now only WordPress's block, layout and colour classes are kept (`wp-block-*`, `wp-element-button`, `wp-image-*`, `has-*`, `is-*`, `align*`, `size-*`), on the server and again in the zone script.
- **Prepared HTML is kept current.** It was made only when the creative was saved. Now this version's upgrade prepares every custom creative again (and so will any later change to what is kept), and replacing, editing or deleting an image prepares again every custom creative that shows it and rebuilds the manifest, which also carries image ads' images.

Checked: `composer check` (blocks left out inside groups, the classes kept, library images only, the script's copy of the class rule matches), `npm run test:unit`, and the custom creative browser checks (an HTML block and an outside image left out, a theme class dropped).

After it deploys: `wp flight deploy` (prepares every custom creative again).

## 0.18.8

One rule for web addresses everywhere, and theme functions that can't clash. From the outside code review of 0.17.1 (items 26 and 27).

- **One web address rule, checked the same on both sides.** The server, the editor panel and the zone script each had their own test for a web address, and the script's was the loosest. Each accepted addresses such as `https://trusted.example@evil.example` (which goes to evil.example), `https://a.` or ones holding quotes. Now all three hold the same rule: http or https, a host that is a domain name or an IPv4 address with nothing before it, an optional port, and no spaces, quotes, angle brackets, backslashes or backticks. A shared list of cases (`tests/fixtures/web-addresses.json`) checks the server and the script, and a test fails if the three copies of the rule drift apart. A creative whose link no longer passes keeps saving, with its warning, and stops filling zones.
- **Theme functions are declared only once.** `freewp_flight_register_zone()`, `freewp_flight_label()` and `freewp_flight_zone()` are now declared only when nothing has declared them first, so a must-use plugin or another plugin with the same fallback can't stop the site when Flight loads.

Checked: `composer check` and `npm run test:unit` (the same cases on both sides, and the three copies match).

After it deploys: `wp flight deploy`.

## 0.18.7

Zones that keep to what may show, in a page left open or hidden, and a manifest address that can't be abused. From the outside code review of 0.17.1 (items 17, 18 and 19).

- **A flight leaves an open page when it may no longer show.** A creative drawn in a zone stayed until the page was left, even after its flight ended or its order was paused. Now the script checks it again when its time runs out and whenever the manifest is due (every five minutes), only while the tab is in view. When the flight is gone, the zone is decided again: another flight, or closed. The spec said a creative stays until the page is left; it now says this instead.
- **A hidden zone is filled only once it shows.** A zone inside something the page hides (a zone meant for another screen size, say) was drawn and counted as served. It now waits until it is laid out.
- **A tall creative can be seen.** A zone more than twice the screen's height could never have half of itself in view, so it was never counted as seen. For a zone taller than the screen, half the screen now counts.
- **The manifest's minute address takes only minutes near now.** `/manifest/<minute>` answered any number, so anyone could make the CDN keep endless copies. Only a minute within two of the server's own is answered now (any other gets a 404 that is never kept), and the script names the server's minute, from the clock offset it reads off the first answer, not the visitor's.

Checked: `composer check`, `npm run test:unit` (when a drawn flight stays and is checked, half a tall zone, the minute window), and browser checks that a flight leaves its zone when its time runs out, a hidden zone waits until it shows, and a far-off minute is refused.

After it deploys: `wp flight deploy`.

## 0.18.6

No flight dropped by a hidden cap, and no blank creative in a zone. From the outside code review of 0.17.1 (items 11 and 12).

- **Every flight and order is read.** Flights and orders were read 500 at most, newest first, so on a site with more an older one (an evergreen House flight, say) dropped out of the manifest, the status line and the Overview without a word. They are now read in pages of 100, up to 10,000 of each, and the manifest reads only published flights. The list abilities read every record before they filter, so a filter no longer misses a match past the first 200.
- **The Creative and Order fields never lose the saved one.** A flight's Creative and Order fields listed only the first 200 by title, so a flight linked to one further down showed it unchosen and could save it empty. They now load as they are scrolled or searched, and always hold the saved one.
- **A blank or linkless creative never fills a zone.** A text ad without its link or words, an image ad without its image, or a custom creative with nothing left once cleaned was served and counted. Now a creative fills a zone only when it has every field its format needs (optional ones aside), a link that is a web address, and for a custom one some words or an image. It still saves, with its warning, as before.

Checked: `composer check` (a bad link, no link and blank words each keep a flight out of the manifest; a custom creative of empty markup has nothing to see), and the browser check of a flight's fields now picks its creative and order by searching.

After it deploys: `wp flight deploy`.

## 0.18.5

Counting that never loses a real click to timing or to the host. From the outside code review of 0.17.1 (item 8).

- **A flight's messages leave in order.** Served, seen and click were separate requests that could overtake each other. A click made while the served message was still on its way could reach the server first, and with an object cache the server refused it as a click without a served message. Now the script sends each flight's next message only once the one before it has gone; if the page is left while one is waiting, it goes at once by beacon. When a message can't be sent with fetch, the beacon now takes it.
- **One full kind no longer throws away the rest.** A message carrying seen and click was refused whole when seen had already been counted for that page view, or had reached the day's ceiling. Now only that kind is dropped (and counted as refused); the click still counts.
- **Second clicks follow the ten-second rule everywhere.** The script counts another click on the same flight after ten seconds, as the spec says. The server, with an object cache, refused every click after the first for a day, so the numbers depended on the host. It now applies the same ten seconds.

Checked: `composer check` (a kind at its ceiling is dropped alone), `npm run test:unit`, and a browser check that holds the served message back for 1.5 seconds and sees the click wait for it and count.

After it deploys: `wp flight deploy`.

## 0.18.4

Reports that say when they are cut short, totals that are always whole, and a sponsor's report that holds only that sponsor's money. From the outside code review of 0.17.1 (items 6 and 7, and part of 21).

- **Totals count every row.** A report lists at most 1,000 groups, the most served first, and its Total row added up only those, so a long range by day, page or creative could show a total that was too low. The Total now comes from the whole range, and when groups were left out the screen says so and `get-report` returns `more: true`. The sponsor CSV, which holds at most 5,000 rows, says in a last note line when it was cut, instead of stopping silently at 1,000.
- **`get-report` for one sponsor keeps to that sponsor.** With a sponsor and `orders: true`, it returned every order's figures and totals, so a program asking about one sponsor got every sponsor's amounts. Now orders, their Cash, House and Foregone totals, and sell-through are that sponsor's only. It also reads the order report once instead of twice. Order figures still run over each order's whole life, and the ability now says so.
- **Order figures and sell-through are never cut short.** They read every order's and every category's rows, not the first 1,000 groups.
- **Two categories with the same name** each keep their own sell-through row; the second is named with its ID. Before, one overwrote the other.
- **A failed read is not cached** for five minutes as an empty report.

Checked: `composer check` (the CSV's note line), and the browser check that `get-report` for one sponsor leaves out another sponsor's order and returns the whole total.

After it deploys: `wp flight deploy`.

## 0.18.3

Every ability that changes something can now be switched off. From the outside code review of 0.17.1 (item 5).

- **A switch is a real boundary.** Only `publish-flight`, `end-flight` and the two trash abilities had a switch, so switching off `publish-flight` didn't stop a program from making a flight live another way (writing its fields with `update-flight`, publishing its creative, authorizing its order) or from minting preview links. Now each ability that changes something has a box in Settings > Abilities: creating, updating and publishing flights, creatives and orders, ending a flight, preview links and `deploy`. All start on, as they were, and the trash abilities still start off. Those that only read are always on.
- The Abilities tab no longer prints an empty settings table before its list.

Checked: `composer check` (every writing ability has a switch, none that only reads does), and browser checks that each new box is shown ticked and that switching `update-flight` off refuses it.

After it deploys: `wp flight deploy`. Nothing changes until someone unticks a box.

## 0.18.2

Locks that can't be lost or freed by the wrong request, a deploy that says when it didn't run, and a gentler retry. From the outside code review of 0.17.1 (items 4, 22, 24 and 25).

- **A change is never lost behind another rebuild.** When a record changed while another request was rebuilding the manifest, Flight skipped its own rebuild, and the other one might have read the records before the change, so the change could wait for the hourly rebuild. Now Flight marks the change as waiting (option `freewp_flight_manifest_dirty`) and the next manifest request rebuilds first.
- **Locks have owners.** The manifest and upgrade locks now hold a token, and only their holder frees them, so a slow request whose lock was taken over never frees the new holder's. A lock left by a request that died is still taken over after its time.
- **`wp flight deploy` fails when another upgrade is running.** It warned and still exited 0, so a deploy script carried on as if the data were current. It now exits with an error that says to run it again.
- **A failed upgrade waits five minutes** before wp-admin tries it again, instead of running on every page an administrator opens. `wp flight deploy` always tries.
- **Deleting Flight** clears its locks and the hourly rebuild even when the data is kept, and when the data is removed it no longer loops forever on a post another plugin won't let it delete. On a network it cleans only the site it runs on, as before.

Checked: `composer check`, and browser checks for a deploy while another upgrade holds the lock (fails), a dead lock (taken over), and a change made while the manifest lock is held (the next manifest has it).

After it deploys: `wp flight deploy`.

## 0.18.1

The audit trail now records only changes that were really saved, and every change to an order's terms. From the outside code review of 0.17.1 (items 2 and 3).

- **Only saved changes are logged.** Flight wrote a log row from WordPress's filters that run before a field is saved. If another plugin stopped that save, the log still said the field changed. Now Flight notes the value before and writes the row from the hooks that run after the save, so a save that was stopped, failed or changed nothing leaves no row.
- **Every order field is logged.** Only an order's status was logged before, so its amount, kind, currency, payment state, due date, term, reference and sponsor could change without a trace. Each of those changes now goes to the order's change log (who, when, from, to, and how), shown in a Change log box on the order's screen and returned by `get-change-log` as `changes`, beside the status log in `log`. Its title and publishing status are logged too. The status keeps its own log, with its reason.

Checked: `composer check`, and the browser checks for the change log: a save stopped by another plugin, before or after Flight looks, and a save that changes nothing leave no row; an order's amount, term end, payment and sponsor changes are logged with how they were made.

After it deploys: `wp flight deploy`.

## 0.18.0

An order now bounds when its flights show, and the order check is stricter about kinds and sponsors. From the outside code review of 0.17.1 (items 1, 9 and 10).

- **The order's term bounds delivery** (Vinny's call, 2026-12-19). A flight with an order shows only on days within both its own dates and its order's term. Before, an Authorized order that ended last month, or starts next month, still let its flights show, and the term was only a warning. Now the manifest's times for the flight are cut to the term, so it leaves the manifest when the term ends and joins it when the term starts, and the Flights list, Overview and Zones screen read the same days (`Schedule\running()`). A flight whose dates share no day with the term, or whose order has no whole term, can't run and says why. A make-good still works by extending the term.
- **Each tier runs under its own kind of order.** A House flight linked to an order needs a House order; a Paid or Comp order no longer lets it show, so House cover is never booked against a paid deal. A flight with no known tier runs under no order (`Orders\KINDS_FOR`).
- **An order must be filed under exactly one sponsor.** That was a warning on the order; an order under several sponsors still let flights of any of them show. Now it authorizes nothing until it has one.
- **Order terms must be real days.** `2026-99-99` is now a problem on the order, and such an order authorizes nothing.

Checked: `composer check` (new unit tests for the term cut, the kinds by tier, one sponsor and bad dates) and the browser check for an order whose term has ended.

After it deploys: `wp flight deploy`. On freewp.com the test flight 364 has no end date, so it now shows until its order 366's term ends on 2027-01-18.

## 0.17.1

Security fix: Flight's records could be read without signing in, by asking for their REST address with different letter case.

- **What was wrong.** Flight answers its records' REST addresses (`/wp/v2/flight-creatives`, `/wp/v2/flight-brands`, and what hangs under them) only for administrators. The check compared the address exactly, but WordPress matches an address to its handler without regard to case, so `/wp/v2/Flight-Creatives` and `/wp/v2/Flight-Brands` skipped the check and answered anyone: every sponsor's name, and every published creative's content. Orders and flights have no REST address and were never reachable. Found in the 2026-12-19 codebase review.
- **The fix.** The check ignores case (`Records\is_record_route()`), as WordPress does. The same comparison is used where Flight marks the counting, preview and inspector answers `no-store` (`Records\same_route()`), so a differently cased address is never left cacheable.

Checked: `composer check` (a unit test with mixed-case addresses) and the browser check "signed-out visitors can not read the records, from any door", which now asks with mixed case too and gets 401.

After it deploys: `wp flight deploy`.

## 0.17.0

Moving flights and creatives to the trash over MCP, and switches for the
abilities that change what shows.

- **New abilities `delete-flight` and `delete-creative`.** Each moves one
  record to the trash, never past it: it can be restored from the trash in
  wp-admin, and its totals stay in the report. Trashing a creative stops
  its flights, as trashing it in wp-admin does. The flight's change log
  records it as done through an ability. WordPress runs these two over
  REST with DELETE.
- **Switches in Settings > Abilities.** The tab is now a form. Four
  abilities have a box: `publish-flight` and `end-flight` start on, and the
  two trash abilities start off. A switched-off ability stays listed (in
  Settings, REST and Easy MCP AI) and answers that it is off, naming where
  to switch it on. Every other ability is always on for administrators.
  The choices are kept in the new option `freewp_flight_abilities`, which
  deleting Flight with its data removes.
- The Kind column now reads Read, Write or Destructive.

Checked: `composer check` (tests for the switches and the Settings form),
`npm run test:unit`, and the browser checks (`trash.spec.js`: both trash
abilities refuse while off and leave the record alone; switched on,
`delete-flight` trashes the flight, keeps its totals and logs it; a second
run finds nothing to move; `delete-creative` trashes only creatives;
`publish-flight` and `end-flight` can be switched off; saving the switches
needs the nonce).

After it deploys: `wp flight deploy`. To use the trash abilities, switch
them on in Flight > Settings > Abilities, then tick them in Easy MCP AI >
Tools > Abilities.

## 0.16.0

The audit trail: who changed a flight or an order's status, when, and why.

- **Every flight keeps a change log.** Each change to its zone, target,
  dates, tier, weight, cap, goal, order, creative, title or status is a
  row: who, when, from which value to which, and whether it came from
  wp-admin, WP-CLI or an ability (so over MCP too). The log sits in a
  "Change log" box on the flight's screen, newest first. Rows are only
  ever added, kept as post meta `flight_change`.
- **Every order keeps a status log, with a reason.** The order panel has a
  "Reason for the status change" field (up to 120 characters, not stored
  on its own). Each status change is logged with who, when, from, to and
  that reason, in post meta `flight_order_status_log`, and shown in a
  "Status log" box. A change saved without a reason is still saved (a
  problem is a warning, never a stop) and the order lists it as a problem
  until the next change.
- **Over an ability, the reason is required.** `update-order` takes a
  `reason` and refuses a status change without one, since a program can
  always give it.
- **New ability `get-change-log`** returns a flight's change log or an
  order's status log, read-only. Switch it on in Easy MCP AI to use it
  over MCP.

Checked: `composer check` (tests for row order, the limit, cleaning a
reason, which changes lack one), `npm run test:unit`, and all 86 browser
checks (`changes.spec.js`: changes made by an ability and by WP-CLI show
in the flight's log; `update-order` refuses a status change without a
reason; the order panel logs a reason, and a change without one is
listed as a problem). The browser checks caught one status change
logged twice on a new order's first save; fixed.

After it deploys: `wp flight deploy`.

## 0.15.0

Custom creatives: for what no format fits, built freely on the canvas.

- **The canvas takes paragraph, heading, image, buttons and group** besides
  the format blocks. Anything other than exactly one format block is a
  custom creative, and the editor says so. It is no longer a problem:
  custom creatives now fly.
- **Prepared once, when saved.** Flight renders the blocks to HTML, keeps
  only a short list of tags and attributes (no style, script, form, frame
  or event attribute; a script or style goes with its code, not just its
  tags), keeps a link only when it goes to a web address and
  marks it `rel="sponsored nofollow noopener"`, and stores the result in
  the new post meta `flight_html`. No page view renders a block.
- **Served under `html`, in place of fields.** The zone script parses it
  inertly and rebuilds it element by element from the same list before it
  touches the page. Every link in it counts as a click for its flight.
- **Only in zones that take them.** A zone lists `custom` among its
  formats to get the frame. FreeWP's category header doesn't, so nothing
  changes on freewp.com until the theme opts a zone in. A custom creative
  is made for one zone: flights in two zones are a warning, as is a
  creative with nothing left once cleaned.
- **Styled with plain CSS.** The core blocks' classes are kept, so the
  theme's CSS styles them. Tailwind classes typed on the canvas are not
  compiled for the zone. This is the spec's stated fallback for that check.
- Sponsor previews show custom creatives too.

Checked: `composer check` (tests for custom warnings and the manifest's
`html` entry), `npm run test:unit`, and the browser checks
(`custom.spec.js`: a script, a frame, an event attribute, a style and a
`javascript:` link are all cut when saved, and the link left is marked
sponsored; the zone fills with it and runs nothing; the script's own
check cuts the same things; a zone that takes no custom creatives never
lists it).

After it deploys: `wp flight deploy`.

## 0.14.0

The image ad: the second standard format, for sponsors who bring a picture.

- **A new format block, Image ad** (`freewp-flight/image`), with IAB OpenRTB
  Native 1.2's names: sponsored by, title (90 characters), description
  (optional), call to action, link, main image (`img`, 1.91 to 1) and icon
  (optional, square). Images are picked from the media library.
- **Warnings, never blocks**, in the editor's Format panel and the
  Creatives list alike: a required field left empty, an image that is no
  longer in the library, a main image or icon far from IAB's shape (a zone
  may crop it), a main image with no alternative text.
- **Served with its size.** The manifest carries each image's address (the
  library's large size for the main image, medium for the icon), its width,
  height and alternative text under `images`, apart from the text fields,
  so nothing shifts when it loads. The script sets each as a property,
  never as HTML, and takes a slot out when its image is missing.
- **Only where a zone has a style for it.** The plain zone Flight ships
  has one; FreeWP's category header doesn't yet, so nothing changes on
  freewp.com until the theme adds an image style to a zone.
- **Abilities**: `create-creative` and `update-creative` take `image`
  (the same fields; `img` and `icon` are media library IDs) next to
  `text`, and refuse an ID that is no image. `get-creative` shows the
  images with their size and alternative text. Sponsor previews show
  image ads too.

Checked: `composer check` (new tests for reading an image ad, its
warnings, the IDs a files field saves and what the manifest carries),
`npm run test:unit` (which manifest images the script places) and the
browser checks (`image.spec.js`: the panel and the list agree on a
wrong-shaped image with no alternative text; an image ad written over the
abilities fills a zone with its picture, icon and words, at the size the
manifest names; a zone with no image style never lists it).

After it deploys: `wp flight deploy`.

## 0.13.0

Creatives can be written over REST and MCP, so a whole campaign (sponsor's
creative, order, flight) can be set up and made live without wp-admin.

- **`freewp-flight/create-creative`** saves a creative as a draft: a text
  ad from `text` (sponsored, desc, ctatext, url, the IAB OpenRTB Native
  names the editor uses), or a custom creative from `content` (block
  markup), filed under the sponsor given. Text fields are kept as plain
  text; their limits are warnings, as in the editor.
- **`freewp-flight/update-creative`** changes only what is given: `text`
  fields replace those fields and keep the rest; `content` replaces the
  whole content. The status stays as it is.
- **`freewp-flight/publish-creative`** publishes it, so its published
  flights can show. (The spec's list had create and update; publishing is
  added because a flight only shows once its creative is published.)
- Tick the three in Easy MCP AI › Tools › Abilities to use them there.

Checked: `composer check` (PHPUnit adds a test for what a creative's input
changes) and the browser checks (`abilities.spec.js` writes a creative,
changes one field, publishes it, flies it in a zone and sees it filled; a
custom creative; a wrong sponsor and a wrong ID refused).

After it deploys: `wp flight deploy`.

## 0.12.0

The inspector, and the explain-decision ability (build plan, step 7, the
rest of it): every zone's decision explained on the page and over MCP.

- **The inspector.** On any page that has a zone, a signed-in
  administrator gets "Flight inspector" in the admin bar. Switched on, it
  outlines every zone, closed ones too, and puts a panel under each: what
  it shows, the winning tier, and every flight considered with its
  sponsor, tier, target, weight, share of the draw and why it is in or out
  (another page, not started, ended, a higher tier wins, a flight aimed at
  this page wins, already shown on this page). A corner box says when the
  manifest was built, its age, how far the browser's clock is off, and
  that nothing is counted.
- **Try things:** draw again, show one chosen flight, or see a zone at
  another date and time or for another target. Another date reads the full
  schedule from an administrators-only address (POST, `no-store`), which
  also lists the flights left out at that time and why (not published, no
  order that lets it run, starts later, and so on).
- **One source of truth.** The zone script's deciding function now returns
  its reasons with its pick (`explain()`, `choose()`), the inspector only
  prints them, and nothing is counted or announced to the page or Fathom
  while it is on. Visitors never get any of it, even asking for it.
- **`freewp-flight/explain-decision`** gives the same explanation for a
  zone, target and time over REST and MCP. Its PHP rules are checked
  against the script's on the same cases (`tests/fixtures/explain.json`).
  Tick it in Easy MCP AI to use it there.

Checked: `composer check` (PHPUnit adds `InspectorTest`: the shared cases
and reading a time), `npm run test:unit` (adds `explain.test.mjs`: the
shared cases), and the browser checks (adds `inspector.spec.js`: visitors
never get it, the admin bar switch, every zone's reasons, nothing counted,
one chosen flight, drawing again, another date with what is left out, the
ability's answers and refusals).

After it deploys: `wp flight deploy`.

## 0.11.0

Sponsor previews: a link a sponsor can open to see their creative in place
on the site before it goes live (build plan, step 9).

- **On the creative's edit screen**, a Preview link panel makes the link,
  shows it once with a Copy button, says until when it works, and turns it
  off. Making a new link turns the old one off. The Creatives list gains a
  Preview link column (None, Works until a date, Expired).
- **Opening the link** shows the normal page, cached like any other. The
  script reads the token from after the `#` (never sent to the server, the
  CDN or Fathom), removes it from the address bar, and asks for that one
  creative with a POST answered `no-store`. The creative shows under a
  Preview banner in every zone on the page where it has a flight, whatever
  its dates or state, drafts included; the page's other zones stay empty.
  A creative with no flight yet, or none on this page, shows in every zone
  and the banner says so. Following its link sends no referrer. Nothing is
  counted and no event reaches the page or Fathom.
- **The token** is the creative's ID and 43 random characters. Only a hash
  is stored (creative meta `flight_preview_hash`, with
  `flight_preview_expires`). A link that is turned off, expired, made up or
  posted from another site opens nothing, and the page says the link has
  expired or was turned off. The preview address answers one sender at most
  30 times in five minutes.
- **Settings › Previews** sets how long a new link works: 14 days unless
  changed, 1 to 90 (option `freewp_flight_preview_days`).
- **Abilities** `freewp-flight/create-preview-link` and
  `freewp-flight/revoke-preview-link`, so a link can be made from a program
  or the MCP connector too. Switch them on in Easy MCP AI to use them there.

Checked: `composer check` (PHPUnit adds `PreviewTest`: the token, the hash,
the link's state, the lifetime, the answer), `npm run test:unit` (adds
`preview.test.mjs`: reading the token, the preview address, which zones
show the creative), and the browser checks (adds `preview.spec.js`: the
panel and the list, a signed-out preview with no counting and the token
gone from the address, a creative with no flight, a link turned off,
expired, made up and cross-site, the lifetime setting, the rate limit).

After it deploys: `wp flight deploy`.

## 0.10.0

The Overview, Zones and Settings screens, so the whole Flight menu now
reads Overview, Sponsors, Orders, Creatives, Flights, Zones, Report,
Settings (build plan, step 8, second half). Screens with several parts use
WordPress's tab bar, each tab its own page (Vinny's call, 2026-12-19).

- **Overview**, in four tabs. Status is the status line as before. Live now
  shows each zone's live flights and whether it has House cover (a live
  House flight on Any page, so the zone never closes empty). Coming up
  lists published flights that start or end in the next 14 days. Problems
  gathers every open problem in one list: each flight's and order's, zones
  without House cover, and a stale manifest, data behind its version or a
  missing dependency.
- **Zones** lists every zone the theme registers: its label and permanent
  slug, what it aims at and its size, its formats, how many flights are
  live, House cover, its viewable impressions over the last 30 days by
  page, and for this month and the next two, how many Paid or Exclusive
  flights are booked ("Unsold" when none).
- **Settings**, in four tabs, each saved on its own with a nonce and an
  administrator check:
  - Label: the wording every zone prints before its creative. Empty means
    "Sponsored", the one default Flight ships.
  - Counting: the counting switch (each change recorded with who made it,
    listed below the form) and the daily ceiling (empty for 20,000).
  - Abilities: every Flight ability, read or write, and where the MCP
    connector switches them on.
  - Data: whether deleting Flight deletes its data. Keep is the default.
    Choosing delete makes uninstalling remove the two tables, every
    sponsor, creative, order and flight, Flight's options and its scheduled
    job, and nothing of the theme's.
- The preview link lifetime joins Settings with sponsor previews (step 9).

Checked with the repository check, PHPCS, PHPStan, PHPUnit (108) and the
browser checks (66): the menu order, the Overview's tabs with a live House
flight and a Paid flight without an order, the Zones screen's cover and
booked month, saving and clearing the label, turning counting off and on
with its record, the ceiling, the abilities list, the data choice, and a
save without its nonce refused.

After it deploys: `wp flight deploy` (or the `freewp-flight/deploy`
ability).

## 0.9.0

The Report screen, the CSV for a sponsor and the order report: numbers you
can read and send (build plan, step 8, first half).

- **Report** joins the Flight menu, after Flights, as three tabs, each its
  own page: Delivery, Orders and Sell-through (WordPress's own tab bar; the
  days chosen carry from tab to tab). On Delivery, pick the days (the last
  30 by default), group by sponsor, creative, zone, zone and page, or day,
  and narrow to one sponsor. Each row shows served and viewable
  impressions, the viewable rate, clicks and the click rate, with a total.
  The filtered counts show by reason, and any hours the counting switch was
  off are named. Every report says the numbers are totals, not people, and
  a fair guide rather than billing-grade.
- **A CSV you can send a sponsor.** With a sponsor chosen, Download CSV
  gives their days, zones by plain name ("Category page header"), pages and
  creatives with the same numbers. It never holds a flight, tier, weight or
  money. It checks the nonce and that you are an administrator, is capped
  at 5,000 rows, and a name that starts like a spreadsheet formula is kept
  as text.
- **The order report, internal only.** Each order shows its kind, status,
  amount, term progress, delivery (against its flights' goals when they
  have one) and eCPM, vCPM and eCPC, worked out on read from everything
  counted under it. While an order is in flight its amount is prorated by
  the days of its term that have passed, and says so; a Completed or ended
  order is final on the full amount; before its term, or with nothing to
  divide by, a figure is a dash. A House order's vCPM reads "Implied vCPM at
  assigned value". Cash, Assigned House Value and Foregone Value are shown
  apart, per currency, never added together. Category sell-through compares
  viewable impressions under Paid, Comp and valued House orders and with no
  order, in each category.
- **`freewp-flight/get-report`**, a read ability, returns the same delivery
  report, and with `orders: true` the order report too, so the MCP
  connector reads what the screen shows. It needs switching on in Easy MCP
  AI > Tools.
- Report reads are cached for five minutes.

Checked with the repository check, PHPCS, PHPStan, PHPUnit (103) and the
browser checks (60): totals written to the table show by sponsor and by
zone and page, the CSV holds plain names and no money, flight or tier and
refuses a request without its nonce, an order ten days into a 28-day term
shows prorated figures, the tabs are separate pages that keep the days
chosen, and get-report returns the same numbers.

After it deploys: `wp flight deploy` (or the `freewp-flight/deploy`
ability). Switch on `freewp-flight/get-report` in Easy MCP AI > Tools.

## 0.8.0

Orders join the abilities, so the whole chain (sponsor, creative, order,
flight) can be run by a program. Vinny's call (2026-12-19): connect the
orders now, rather than later and read-only as the Orders addendum had it.

- **Five order abilities.** `list-orders` (filter by status or sponsor) and
  `get-order` read an order's terms, the amount written out ("750.00 USD"),
  the flights linked to it and its problems. `create-order` (saved as a
  draft), `update-order` (terms and status: Authorized lets its flights
  show; Paused, Completed or Cancelled stops them) and `publish-order` write
  them. A flight links to an order with `update-flight` (`order`), as before.
- **Terms only, as on the screen.** They take the sponsor, kind, amount in
  the currency's smallest unit, currency, status, payment state, due date,
  term and a plain reference; never payment details, contacts, notes or
  links (a reference that is a web address is not kept). Only the fields
  sent are saved, and nothing about an order reaches the manifest or a page.
- Saving an order through them rebuilds the manifest, so pausing an order
  takes its flights off at the next manifest, as from wp-admin.
- **The abilities code is split by area.** One namespace per area, each in
  its own folder: `inc/abilities/` keeps registration and the helpers every
  record shares (find, list, save as a draft, change, publish), and
  `creatives/`, `flights/` and `orders/` keep their own abilities. Ability
  names and what they take and return are unchanged.

Checked with the repository check, PHPCS, PHPStan, PHPUnit (90) and the
browser checks (53): an order made through the abilities lets a Paid flight
show, its problems read as on the screen, and pausing it takes the flight
off.

After it deploys: `wp flight deploy` (or the `freewp-flight/deploy`
ability). The five new abilities are switched on in Easy MCP AI > Tools.

## 0.7.1

The status line said "1 clicks" on a day with one click. It now says
"1 click", and the word is translated as a plural like the rest of the line.
Found in the first production test on freewp.com, where flight 364 (House,
category header) filled, and served, viewable and clicks counted.

Checked with the repository check, PHPCS, PHPStan and PHPUnit.

After it deploys: `wp flight deploy`

## 0.7.0

Flight can now be run by a program, not only from wp-admin. Its actions are
registered with WordPress's Abilities API, so the site's MCP connector, the
REST API and PHP all reach the same actions, and an assistant can schedule
and check flights on its own.

- **Eleven abilities**, named `freewp-flight/...`, in a `flight` category.
  Reading: `list-zones`, `list-sponsors`, `list-creatives`, `get-creative`
  (what it holds as served, its block content and problems), `list-flights`
  (with its state today and problems; filter by zone, target or state),
  `get-status` (the status line). Writing: `create-flight` (saved as a
  draft), `update-flight`, `publish-flight`, `end-flight` (back to draft at
  once, dates and totals kept) and `deploy` (what `wp flight deploy` does).
- **Administrators only.** Every ability checks for one, says whether it
  only reads, and is shown in REST at
  `/wp-json/wp-abilities/v1/abilities/freewp-flight/<name>/run` (GET for
  reading, POST for writing).
- **The same path as wp-admin.** A flight is saved through WordPress, so the
  manifest rebuilds as it does from the screen, and the answer carries the
  same problems the Flights list shows, as warnings. Only the fields sent
  are saved: nothing is filled in. A flight can only point at a creative and
  an order that exist.
- Orders and sponsors have no abilities yet: orders stay as the spec has
  them (later, read-only), and sponsors and creatives already have their
  admin-only REST routes.

To list them as tools in the site's MCP connector, an administrator ticks
them once under Easy MCP AI > Tools > Abilities. Over REST they work at once.

Checked with the repository check, PHPCS, PHPStan, PHPUnit (89), and the
browser checks with a new abilities set: registered and shown in REST, the
reading ones, a flight made, changed and published through them filling its
zone and closing when ended, wrong IDs refused, deploy, and a 401 for anyone
not signed in; with an empty PHP log.

After it deploys: `wp flight deploy`

## 0.6.0

Flight now counts. Every zone that fills sends what happened to it back to
the site, and the site keeps a daily total per flight, zone and target.

- **Three counts, sent by the zone's script.** Served when a creative fills
  a zone, viewable once half of it has been on screen in a visible tab for
  a second (the IAB/MRC display rule), and a click on its link. A click
  that comes before the viewable count sends both. Each is sent once per
  page view, with `fetch` keepalive and `sendBeacon` as the fallback, no
  cookies and nothing stored on the reader's device.
- **Where they go.** An open Blockstudio function,
  `/wp-json/blockstudio/v1/fn/freewp-flight/zone/count`, answers with
  `Cache-Control: no-store`. It checks every message and refuses, by
  reason, what comes from another site, a prefetch, an old or forged
  manifest key, a flight that isn't live, a target the zone doesn't have,
  or a flight over the day's ceiling (20,000 a kind). With a persistent
  object cache it also refuses one sender's repeats and a view or click
  for a creative never served. Refusals are kept as daily counts by reason,
  never with who sent them.
- **Two new tables.** `{prefix}flight_totals` (day, flight, zone, target,
  served, viewable, clicks, plus the sponsor, creative and order the day's
  first count saw) and `{prefix}flight_filtered` (day, reason, flight,
  refused). `wp flight deploy` creates them.
- **Production only, with a switch.** Counting runs only where
  `wp_get_environment_type()` is `production`, and is on there by default
  once `wp flight deploy` has made the tables (until then nothing is sent,
  and the status line says it is waiting).
  `wp flight counting off` turns it off (and `on` back on); each change is
  recorded with who and when, and the manifest tells the script whether to
  send. The status line shows today's totals.
- The manifest key now carries the time it was built, signed with the
  site's secret, so a count can be checked against it.

Checked with the repository check, PHPCS, PHPStan, PHPUnit (85 tests), the
script's tests (26, now including when and what it sends), and the browser
checks (46, with a new counting set: served, viewable after scrolling, one
click, a click before viewable, every refusal by reason, 20 at once, the
switch), on a local site set to production, with an empty PHP log. EasyList
and EasyPrivacy block none of Flight's addresses.

After it deploys: `wp flight deploy` (creates the tables; counting starts
on production). To keep it off: `wp flight counting off`.

## 0.5.2

A theme can now write its own look for a zone. Flight's zone block always
said a theme overrides it, but the values the template prints (the zone's
target on this page, the manifest's address, the label, its formats) could
only be read from inside Flight.

- **`freewp_flight_zone( $slug, $target = '' )`** returns them for a zone
  the theme registered, or null when the zone isn't registered or Flight
  can't run, so a theme's template prints nothing then. It joins
  `freewp_flight_register_zone()` and `freewp_flight_label()` as the
  functions a theme may call. Flight's own zone template now reads it too,
  so both print from the same values.

Nothing changes on the site until the theme places a zone (freewp-theme's
category header is the first).

Checked with the repository check, PHPCS, PHPStan, PHPUnit, the deciding
function's tests and the browser checks, with an empty PHP log; and with
freewp-theme's override on a local site, where the category header zone
filled.

After it deploys: `wp flight deploy`

## 0.5.1

The record that holds what is shown is now called a Creative, not a
Sponsorship. Since Orders arrived, the order is the deal, so "a
sponsorship" read as the deal when it was only the message.

- **Everywhere, not only on screen.** Screens, lists, columns, warnings,
  the editor panel, the docs and the spec say Creative, and so does every
  door a program uses: the post type is `flight_creative` (it was
  `flight_message`) and its REST address is `/wp/v2/flight-creatives`, so
  the API, WP-CLI (`wp post list --post_type=flight_creative`) and
  anything built on them, MCP included, read the same word. A sponsor is
  still a sponsor. Nothing is in use yet, so nothing is carried over: a
  creative entered before this version is not shown under the new type.
- **The Flight menu** now reads Overview, Sponsors, Orders, Creatives,
  Flights: who, the deal, what is shown, when and where.
- **The Creatives list and the editor panel** call the standard-or-custom
  column and panel "Format".
- **The manifest** names a flight's creative under `creative` (it was
  `sponsorship`). The script and the manifest change together, and no
  theme places a zone yet.
- **Abilities** planned in the spec follow: `freewp-flight/list-creatives`,
  `get-creative`, `create-creative`, `update-creative`, `delete-creative`.

Checked with the repository check, PHPCS, PHPStan, PHPUnit, the deciding
function's tests and the browser checks, with an empty PHP log.

After it deploys: `wp flight deploy`

## 0.5.0

Delivery: a zone the theme places is now filled. The test theme shows it
end to end; freewp.com shows nothing until its theme places a zone (the
next step), and nothing is counted yet.

- **The manifest**: one public list of the flights that can show now or
  within the next three hours, each with exact start and end times (from
  "both days included, site time zone"), its tier, weight and creative. It
  never holds a draft, a flight further away, or anything about an order.
  It is stored whole, replaced in one step, and served from one address
  (`/wp-json/freewp-flight/v1/manifest`) that tells the CDN to keep it for
  a minute.
- **It is rebuilt** when a sponsorship, flight or order is saved, trashed,
  restored or deleted, when one of their fields changes from any door,
  when a sponsor is edited, when a target category is deleted, when the
  time zone changes, after an upgrade, by `wp flight deploy`, every hour,
  and when it is asked for and is more than 90 minutes old. One rebuild
  runs at a time.
- **The order gates are live**: a Paid or Exclusive flight is listed only
  under an Authorized order of its own sponsor; pausing, cancelling or
  trashing an order takes its flights out at the next manifest. Payment
  state changes nothing.
- **The zone block** (`freewp-flight/zone`, placed by a theme as
  `<bs:freewp-flight-zone zone="..." />`) prints an empty zone that is the
  same for every visitor: which zone, which target (the term the page is
  about, or Any), and one inert style for each format the zone takes, with
  the label printed by `freewp_flight_label()`. A landmark zone is a
  labelled `aside`, any other a plain `div`. An unregistered zone prints
  nothing. Flight ships a plain style; a theme overrides the block to
  write its own.
- **Flight's script decides in the browser**: flights of this zone and
  target that are live right now; the highest tier that has any
  (Exclusive, Paid, House); the exact target ahead of Any within that
  tier; a sponsorship not yet on the page while one remains; then one
  weighted draw. It fills the style with the fields as text, never markup,
  marks the link `rel="sponsored nofollow noopener"`, and announces
  `flight:filled` and `flight:click` on the page (`flight:seen` comes with
  counting). A zone closes when nothing can show, the manifest can't be
  read within four seconds, or its version is unknown.
- **Time comes from the server**, read from the manifest's response, so a
  reader's wrong clock doesn't matter. A page left open fetches the
  manifest again after five minutes, and fills zones that arrive later.
  When the CDN returns a copy older than two minutes, the script asks
  again with the current minute in the path, never as a query.
- **With scripts off a zone takes no space.** Nothing is stored on the
  reader's device and nothing is sent anywhere.
- The status line gains a Manifest line (its age and how many flights it
  lists). Switching Flight off removes its hourly job.

Checked with PHPUnit (exact times across clock changes, every reason a
flight is left out, what an entry holds, the zone's target), 17 tests of
the deciding function with the time and the draw fixed (first and last
second, an older manifest, tiers, Any, weights to the exact share, no
repeats), PHPCS, PHPStan at level max, the repo check, and browser checks
on a fresh site: the manifest and its cache header, nothing order-shaped
in it, an empty cached page, a filled zone with text that stays text, the
Paid flight on its category page, an order paused and resumed, every
rebuild trigger, the server's time against a clock years off, a flight
starting on its second, the once-per-page rule, the by-the-minute
fallback, closed zones, scripts off, and Flight switched off.

After it deploys:

```
wp flight deploy
```

## 0.4.0

Orders: what a sponsor committed to is now a record, and a Paid or
Exclusive flight needs one before it can show. Nothing shows on the site
yet; that comes with delivery.

- **Orders** (Flight > Orders) are the fifth kind of record, filed under a
  sponsor like sponsorships are. An order keeps its kind (Paid cash, House
  assigned value, Comp or barter), its amount as a whole number of the
  currency's smallest unit (75000 is 750.00) with a three-letter currency,
  its status (Draft, Authorized, Paused, Completed, Cancelled), its payment
  state (Unpaid, Paid, Overdue) with an optional due date, its term (both
  days included) and an external reference.
- **The reference is a plain ID, never a link**: a value that looks like a
  web address is not kept. Flight still stores no checkout, payment
  details, invoices, billing addresses, contact emails, notes or links to
  agreements.
- **A flight keeps its sponsorship and now also names its order** (the
  Order field in its Schedule panel, and an Order column in the Flights
  list).
- **A Paid or Exclusive flight is paused until it has an Authorized order**
  of kind Paid or Comp, published, and filed under the same sponsor as its
  sponsorship. A House flight may run without an order; one it does name
  has to be Authorized too. The payment state never changes whether a
  flight shows. Flight dates outside the order's term are a warning only.
- **The Orders list** shows sponsor, kind, amount, status, payment, term,
  how many flights it carries (a link to them), reference, problems and
  who last changed it. An order's problems are warnings and never stop a
  save. The status line gains an Orders line.
- **Trashing an order pauses and flags its flights**; an order with flights
  can't be deleted for good. A sponsor with orders can't be deleted.
- **Orders are private** like the other records: administrators only, from
  every door (REST, search, the front end).

The spec carries Addendum 1 (Orders) in place, and its build plan now has
this version as step 2b: the order's place in delivery, counting, reporting
and the status-change log come with those versions.

Checked with PHPUnit (every gate, every order problem, money and the
reference rule), PHPCS, PHPStan at level max, the repo check, and browser
checks on a fresh site: an order entered field by field and saved exactly,
a link refused as a reference, each gate (no order, each status, each kind,
another sponsor, trash), payment leaving delivery alone, House with and
without an order, the term warning, the signed-out doors, and the deletion
guards.

After it deploys:

```
wp flight deploy
```

## 0.3.0

The standard creative: a sponsorship's content is now its creative, written
as a text ad. Nothing shows on the site yet; that comes with delivery.

- **A new sponsorship opens with one empty text ad**, Flight's first format
  block (`freewp-flight/text`): a text-only native ad. Its fields use the names in IAB Tech Lab's
  OpenRTB Native 1.2 standard: Sponsored by (`sponsored`, 25 characters),
  Description (`desc`, 140), Call to action (`ctatext`, 25) and Link
  (`url`). The fields stop at their limits as you type. How a text ad looks
  in a zone is the theme's job; the editor shows a plain preview. Zones
  name the formats they take as `text`, and later `image` (an image ad
  with a title, icon and main image).
- **Only format blocks go in a sponsorship**, and a text ad goes nowhere
  else.
- **Standard or custom**: exactly one format block is a standard creative.
  Anything else is a custom creative, which is kept but can't fly until
  custom creatives are served (a later version).
- **The Creative panel** in the sponsorship's sidebar says, as you edit and
  before you save, which kind the canvas is and what is wrong. The
  Sponsorships list gains a Creative column, and its Problems column and
  the edit-screen notice now name the same problems: an empty creative, an
  empty field, a field over its limit (content brought in from elsewhere is
  never cut), a link that isn't a web address (it will be left out of what
  is served; the saved content is unchanged), and a call to action such as
  "Click here" that doesn't say where the link goes. Problems are warnings
  and never stop a save.

Checked with PHPUnit (the standard-or-custom rule and every problem), PHPCS,
PHPStan at level max, the repo check, and browser checks on a fresh site:
the empty text ad, the limits, the panel and the list agreeing on the same
problems, a clean text ad, two text ads counting as custom, and the block
allowed only in sponsorships. Blockstudio's own PHPStan preset is not added
yet: its package couldn't be installed here, so it joins in a later PR.

After it deploys:

```
wp flight deploy
```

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
