<!--
What Flight does and why, in full. It was written to build Flight for
freewp.com, so it names FreeWP's own zones, theme and plans; the guides in
this folder are the way in for any other site. To change what it says, open an
issue first. (Maintainer: this is a copy of a Claude Doc, rev 471,
https://claude.ai/artifact/CNyTyaZXSMms4Tr5h9Hn9m; change both together.)
-->

# FreeWP Flight: spec

Started December 18, 2026

## Summary

**FreeWP Flight** is FreeWP’s own sponsorship engine: a WordPress plugin, built in its own repository (`webmultipliers/freewp-flight`), that manages sponsors, their creatives and their orders, decides what shows in each zone, counts served and viewable impressions and clicks, and reports on them. It is first-party from end to end, with no ad network, no outside script and no cookies.

A page only knows that a zone is there, so every visitor still gets the same cached page. Once it has loaded, Flight’s script asks the server what each zone on the screen shows, and the server decides and answers with that one creative.

- **Flight (the plugin) owns:** the records, the rules, the decisions, the zone block and its script, the counting, sponsor previews, the inspector, the admin area, the abilities and the report.
- **The theme owns:** where zones sit, how a sponsored message looks, and what the site says about sponsorship.
- **Status:** built and running on freewp.com, released in small versions. Every decision is made except the founding categories and price, which don’t affect the build.
- **Open source.** Flight is GPL-2.0-or-later and published as GitHub release zips. A site installs one by hand, and WordPress then offers it each new release. Each release has two: freewp-flight.zip, and freewp-flight-bundled.zip, the same Flight with Blockstudio inside. Any theme can register and place zones; freewp-theme is the first.

### Principles

- **No sponsored or pinned offer rows.** Sponsors appear only in their own zones, so the order of a list never changes.
- **A sponsor and a creative are different things.** One is the organization, the other is what is shown. A flight places a creative in a zone under rules. A sponsorship is a share of a place for a term, not a number of views, so a site with no traffic can sell, book and record one. A goal of impressions is optional, and views are supporting numbers.
- **We build our own engine,** with impressions and the advanced features. What this document describes is built, except what Later names.
- **It is driven by our own JavaScript.** The cached page only knows there is a zone.
- **Blocks are for the creative; meta box fields are for what is managed.** A creative is block editor content. A flight’s schedule and a sponsor’s details are fields, never block fields.
- **What you enter is what is saved and shown.** No fallback creative, no generated words, no default zone, target or tier. The one stated default is the label, which reads Sponsored until you change it in Settings.
- **Flight sets no rules on sponsors.** Who may sponsor, whether they have a live offer, and where their links go are yours to decide, not the code’s.
- **The first offer to sponsors plays no part in the build.** Flight is built as a general engine.

### Never in scope

Auctions, ad networks, targeting by person, cookies or anything else stored on a reader’s device, self-serve checkout, payment processing, payment credentials, invoices, billing addresses, sponsor contact emails, free-text notes and links to signed agreements. An order’s amount and terms are stored, for administrators only.

## Dependencies

### Required

| Dependency | Version | Why |
| --- | --- | --- |
| WordPress | 7.1 or later | What freewp.com runs. The block editor is the creative’s canvas, and the Abilities API is in core |
| PHP | 8.2 or later | Same floor as the theme |
| Blockstudio | 7.7.15 or later | The zone block, the format blocks, the counting addresses and the scheduled jobs are built with it. A site brings it as the free Blockstudio plugin or in its theme, as freewp.com does, or installs Flight’s bundled package, which carries a copy. That copy loads only when the site has no other, so two never run together |
| A theme that places zones | Any theme that registers zones on `freewp_flight_zones` and places the zone block; on freewp.com, `freewp-theme` | Without placed zones Flight has nowhere to show anything |

Flight needs no field plugin: the panels on flights and orders are its own, drawn with WordPress’s meta box API, and every value is stored as ordinary post or term meta. Without Blockstudio, Flight does nothing and says why in wp-admin. With Flight switched off or absent, the theme’s pages are unchanged: the zone tag renders nothing and raises no notice. With no zones registered, Flight has nothing to decide, loads no script and says so on its status line.

### Used when present

| Dependency | What it is used for | Without it |
| --- | --- | --- |
| A real server cron (enabled on freewp.com) | The hourly rebuild of the candidate list, and the hourly tidy-up of used tokens, running on time | WordPress’s visit-driven cron; every decision still checks dates itself, and an old list is rebuilt when next needed |
| A persistent object cache (not on freewp.com today; the host offers one at a cost) | One server-side limit: how many messages one sender may post in five minutes | That limit is off and the status line says so. A showing still counts only once, because used tokens are remembered in the database |
| Fathom Analytics (on the site) | A second, independent count of sponsor clicks | Flight’s own counts stand alone |
| WS Form PRO (on the site) | The inquiry form on `/sponsors/` | The page says to email instead |
| iubenda (on the site) | One added line in the privacy policy about totals | None needed for consent; nothing personal is collected |

### Hosting facts the design rests on

- **BunnyCDN keeps an answer that has no cache header for a month,** and by default leaves the query string out of its cache key. So every address Flight answers sets its own cache header, decisions and every other answer are POST and say `no-store`, and nothing varies by query string.
- **BunnyCDN skips its cache for signed-in users,** so the inspector never reaches visitors.
- **Pages are cached for about ten minutes at the edge** and are the same for everyone.
- **Perfmatters runs on the site.** Its Remove Unused CSS has already stripped styles from rows drawn by script, and Delay JS would hold Flight’s script until the first touch. The theme handles both in code, through Perfmatters’ filters, so nothing depends on a settings click.
- **Plugins load before the theme, and the theme carries Blockstudio.** Blockstudio builds its blocks at the very end of `init`. Flight therefore registers its own record types and waits for Blockstudio on a hook.

### Development only

Composer, PHPCS, PHPStan at its strictest level, PHPUnit, Playwright with axe, and GitHub Actions. End-to-end browser tests run against a small test theme kept inside the Flight repository, which registers zones and styles them, so Flight’s tests need no access to `freewp-theme`. They run on MySQL or MariaDB, as production does.

### Deliberately not used

| Not used | Why |
| --- | --- |
| Blockstudio block fields for managed data | A flight’s schedule is managed in lists and panels, which is what meta box fields are for |
| Any JavaScript build step, React or jQuery on the front end | One small dependency-free script is easier to keep reliable |
| WordPress DataViews, for now | It is used where it is better. Today a plugin must bundle it with a build step, so the lists start as WordPress’s own and a screen moves to DataViews only when it clearly gains |
| Blockstudio’s database layer for counts | It has no atomic add-one, so it would lose counts under load |
| Blockstudio’s dynamic islands for delivery | They send a zone back as rendered HTML, one request for each. Flight decides all the zones near the screen in one request and answers with fields, which the script fills in as text |
| Any outside ad server or ad script | See Research |

## The model

Five things, each with one job. An order authorizes a flight. A **flight** puts a **creative** from a **sponsor** into a **zone**, for a target and a set of dates.

| Thing | What it is | How it is stored | Ad-server word |
| --- | --- | --- | --- |
| **Sponsor** | The organization: its name, its permanent slug and its website | A term that creatives are filed under, with its details as term meta fields | Advertiser |
| **Creative** | What is shown. Its block editor content is what gets served | Its own post type | Creative |
| **Zone** | A named place on the site where a creative can show | Registered with Flight by the theme, in the theme’s files | Zone |
| **Order** | The commercial agreement: it authorizes delivery and holds the budget or assigned value for one or more flights | Its own post type, filed under its sponsor, with its terms as meta box fields | Insertion order |
| **Flight** | One placing: this creative, in this zone, for this target, from this date to that date, at this tier and weight | Its own post type. A flight is the child of its creative, and its schedule is meta box fields | Flight |

One sponsor can return for a second term or run two messages without being entered twice. One creative can fly in several zones with different dates. A new place for sponsors is a new zone, not a new feature. A zone is a single spot: one creative fills it at a time, and it is never partly sold.

### What a flight holds

| Field | Meaning |
| --- | --- |
| ID | The flight’s own WordPress number. It never changes and is never reused. Counts attach to it |
| Creative | The one it places: the flight’s parent |
| Order | The order that authorizes and funds it. Required for Paid and Exclusive flights, optional for House |
| Zone | One of the registered zones |
| Target | What the zone asks for. On FreeWP, an offer category, stored by its term so a renamed category keeps its flights. Or **Any**, chosen on purpose, which matches only where no flight of the same tier names the exact target. The rule runs one way: an Any flight can show in any category, but a flight that names a category never shows where the zone asks for Any |
| Start and end | Dates in the site’s time zone, both days included. A House flight can run with no end |
| Tier | Exclusive, Paid or House |
| Weight | Its share among flights of the same tier, zone and target. It is relative: two flights at 1 take turns evenly, one flight at 1 always shows |
| Frequency cap | Stored on the flight and not enforced. It is on hold, because enforcing it beyond one page view needs storage on the reader’s device, which needs consent |
| Goal | A number of served impressions to deliver. Every decision checks it, so the flight stops showing the moment it has served that many, and is listed as a problem; empty runs to the end date. Even pacing toward it comes later |

### Orders

An order is the commercial agreement behind delivery: it authorizes one or more flights and holds their budget or assigned value. A sponsor owns its creatives (what to show) and its orders (what authorizes and funds showing it). A flight keeps its creative as its parent and links to one order. Orders link to flights, not creatives, so a creative swapped mid-term or a make-good extension rolls up into the same order, and a returning sponsor can reuse a creative under a new order.

An order is a private record under the Flight menu, with its fields in Flight’s own Order panel, saved as ordinary post meta.

| Field | Meaning |
| --- | --- |
| ID | The order’s own WordPress number. It never changes, and each day’s totals record it |
| Sponsor | An existing sponsor. It must be the sponsor of every flight linked to the order |
| Kind | Paid (cash), House (an assigned value for our own inventory) or Comp (barter: nothing charged, or value given up). A make-good is not a kind: its flights link to the original Paid order |
| Amount and currency | One whole number in the currency’s smallest unit (75000 is $750.00) and an ISO currency code. The kind says whether it is cash or assigned value |
| Status | Draft, Authorized, Paused, Completed or Cancelled. Only Authorized delivers |
| Payment state | Unpaid, paid or overdue, with an optional due date. It never affects delivery, so a slow payment never pulls a live sponsor by itself. An Authorized order marked Overdue is listed as a problem |
| Term | Start and end dates in the site’s time zone, both days included |
| External reference | A plain ID, such as a payment or invoice number. Never a web address |

- **What an order never holds:** checkout or payment details, invoices, billing addresses, contact emails, free-text notes, or links to signed agreements.
- **Nothing public.** Orders sit behind the same administrator-only check as every other record, and nothing about an order is ever in a decision’s answer, a page event or Fathom.
- **A make-good** reopens the Completed order to Authorized and extends its term.
- **Trashing an order** stops its flights at once and flags them. An order with flights can’t be deleted for good.
- **Every status change is logged:** who, when, from and to, and a required short reason such as “Paused: creative update”. There is no notes field.
- **Abilities over orders** read and write an order's terms (list, get, create, update, publish), on by default; never payment details, contacts, notes or links. Changing an order's status over an ability needs the same short reason the order panel asks for.

### When a flight is eligible

A flight can show only when all of these hold: the flight is published, its creative is published, its zone is registered, the zone has a style for the creative’s format, its target exists, its dates include now, now is within its order’s term when it has an order, and its order allows it. Its creative must also be complete and filed under exactly one sponsor, and its goal, if it has one, not yet reached. Scheduled, Live and Ended are worked out from those and never stored, by the same rules the decision uses, so a flight that can’t show is never called Live and never counts as House cover. The Flights list is the schedule.

- **Paid and Exclusive flights need an order.** They show only while linked to an Authorized order of kind Paid or Comp. One with no order is flagged and never shows, so nothing is delivered free by accident.
- **House flights can run without one.** A House flight may link to an Authorized House order, and only a House order, to put a value on that inventory. With no order it still shows, as unvalued cover. A flight whose tier isn’t one of the three runs under no order.
- **A linked order must be Authorized,** whatever the tier. Draft, Paused, Completed and Cancelled orders deliver nothing, so pausing or cancelling an order stops every flight linked to it, in every zone, at once.
- **The order’s sponsor must be the flight’s sponsor.** A mismatch is flagged and never shows, so money and reports can’t cross sponsors. An order filed under no sponsor or several authorizes nothing.
- **The order’s term bounds delivery** (Vinny’s call, 2026-12-19). A flight with an order shows only on days that are both within its own dates and within the order’s term, so an order that has ended or not yet started keeps its flights from showing, and a flight’s times are cut to the term. An order without a whole term (a start and an end) authorizes nothing. A make-good extends the term. Flight dates that run outside the term stay a warning, which says the flight shows only within the term.

- **A creative with flights can be trashed,** which stops its flights at once and flags them. It can’t be deleted for good while flights point to it.
- **A sponsor term in use can’t be deleted.**
- **A flight whose target category was deleted is flagged,** never moved to another target.
- **A trashed or deleted flight keeps its totals** for reports, marked as removed.

### Rules for records

- **Problems are warnings, never blocks:** two Exclusive flights for the same zone and target, an end before a start, a creative with no link, link words that say nothing (“click here”), a placed zone with no live House flight, a flight whose zone has no style for its format, a flight whose creative is incomplete or not filed under exactly one sponsor, an Exclusive flight that keeps a Paid one from showing (on both), a goal that is reached or was mostly served in one day, and a flight whose dates run outside its order’s term (it shows only within the term). Conflicts are also shown on the Flights list and the status line, not only on the edit screen, and the Schedule panel warns of an Exclusive conflict as dates are picked, before saving. A creative that is missing a field its format needs, whose link is not a web address, or a custom one with nothing left to see, saves with a warning but never fills a zone or counts. A flight or a creative that is live or already has counts says so where it is edited, with what a change does to its numbers; that is a note, not a problem.
- **One message per creative.** Different words for another zone are a second creative, so nothing ever rewrites or shortens your work. A changed message is a new creative, so each message keeps its own numbers.
- **Flight doesn’t dictate links.** A web link is served exactly as entered, tracking tags and affiliate links included. The one safety rule: a link that isn’t a web address, such as a script address, is left out of what is served, your saved content is not changed, and the edit screen shows a warning naming it.
- **House messages are creatives too,** filed under FreeWP itself at the House tier. One House flight with target Any covers every category, so a new category needs no upkeep.
- **Records are private.** Sponsors, creatives, flights and orders have no public pages or archives and stay out of search, the sitemap and REST search. The block editor needs the record types switched on in the REST API, and WordPress would then let anyone read the published ones. So Flight puts its own administrator-only check on every door: the records, their revisions and autosaves, their stored fields, and the sponsor terms route. Only administrators manage them.
- **Commercial details are kept to a minimum:** an order’s kind, amount, currency, status, payment state, term and reference, for administrators only. No contacts, invoices or notes.

### Names that never change

These are written into stored data or outside systems on first use, so they are permanent from the first release that uses them.

| Name | Why it can’t change |
| --- | --- |
| A sponsor’s slug | Locked at its first count, so a rebrand can’t split its history |
| A zone’s slug | Locked the same way. Totals rows, flights and Fathom event names carry it, and Fathom can’t rename an event |
| A flight’s number | It is the permanent ID. Totals move between sites only with a full database copy, not an export and import |
| Format names (text, image) and field names (sponsored, title, desc, ctatext, url, img for the main image, icon), from IAB OpenRTB Native 1.2 | Stored creatives, decisions and every theme style read them |
| Record type (the order’s too), meta key, table and column names (the totals table’s `order_id` too) | A rename needs a migration |
| Ability names | Whatever calls them over MCP would break silently |

## The creative

A creative opens in the block editor, and what is built on that canvas is what Flight serves. The model follows Google Ad Manager’s native ads, the established standard: a **format** says what a creative is made of, a **style** says how one zone shows it, and the two are kept apart.

| Google Ad Manager | Flight |
| --- | --- |
| Native format: named variables, each with a type, a required flag and help text, and no look of its own | A format block: a prefab block with named fields. The first is the text ad (IAB’s text-only native ad) |
| Native style: the HTML and CSS for one placement | A zone’s style for a format: a template the theme writes |
| Standard variables: Advertiser, Headline, Body, Image, Logo, Call to action, Click-through URL | The same field names, so the vocabulary is one sponsors already know |
| Standard formats, or a custom one written in HTML and CSS | A standard format, or a custom creative built freely on the canvas |
| The “Sponsored” label is part of the publisher’s style, not the advertiser’s creative | The label and the disclosure line belong to the zone |
| Fixed or fluid size | Fluid: a zone fills the space the theme gives it, and the creative fills the zone |

- **A block template starts it.** A new creative opens with a text ad laid out and every field empty. It is a starting layout, not a default: nothing is filled in for you.
- **Formats.** Formats and their fields take the names in IAB Tech Lab’s OpenRTB Native 1.2 standard. The text ad has sponsored by (sponsored), description (desc), call to action (ctatext) and link (url). The image ad adds a title, a main image (img) and an icon, picked from the media library; its description and icon are optional, its icon is square and its image 1.91 to 1, the IAB’s shapes, and the editor warns when an image is far from its shape or the main image has no alternative text. Every field has a type, a limit, a required flag and help text. The limits are sponsored by 25 characters, title 90, description 140 and call to action 25, at or above what the IAB’s native ad standard recommends. They stop as you type, so nothing is ever cut.
- **Standard or custom.** A canvas holding exactly one format block and nothing else is a standard creative. Anything else is a custom creative, and the edit screen says which it is before saving.
- **Styles belong to zones and to the theme.** A zone lists the formats it has a style for. The same standard creative can fly in any zone that has a style for its format, each laying out the same fields its own way, and a restyle never touches a creative. A field with no place in a zone’s style isn’t shown there.
- **Standard formats are served as fields.** The script fills the zone’s style with them as text, never as HTML. An image ad’s images are served apart from its fields, each with its address, width, height and alternative text from the media library, and set as properties of the style’s image slots.
- **Custom creatives** are for what no format fits. The canvas then takes paragraph, heading, image, buttons and group. When it is saved Flight renders those blocks to HTML once (any other block, a text ad or image ad among them, is left out with what it holds and named as a problem, whoever wrote the content), keeps only allowed tags and attributes and WordPress’s own classes, keeps an image only from the site’s media library, marks every link `rel="sponsored nofollow noopener"`, and stores the result for decisions to answer with. It is prepared again when an image it shows changes, and an upgrade prepares every one again whenever what is kept changes. A custom creative is made for one zone: flights in two zones are a warning. It flies only in zones that list custom among their formats, and is styled with plain CSS: the core blocks’ classes are kept for the theme’s styles, and no other class, so a creative can’t borrow the theme’s classes to look like something else.
- **Responsive, with no fixed pixel size.** Zones and creatives are responsive units. The theme’s CSS reserves the zone’s room at each width so the page doesn’t jump. A preview link shows the creative in its real zones at any width.
- **Images** come from the media library and carry their width and height, so nothing shifts when they load.
- **What you see is what is served.** No page view renders a block for Flight.
- **Clicks.** A standard format has one click-through. In a custom creative every link counts as a click for its flight.

### The label

Every zone prints one label before the creative, and no creative can remove it. It reads **Sponsored** unless you change the wording in Flight’s settings, and the same wording is used in every zone, in the zone’s accessible name, and in what the site says about sponsorship. A theme’s style never types the word: it prints it with Flight’s helper, freewp\_flight\_label(), so a change in Settings reaches every zone without a theme deploy, as soon as the page cache turns over. The FTC’s native advertising guide wants such a label before the message, at the top left, in strong contrast, which every style does.

Sources: Google Ad Manager’s [custom native ad formats](https://support.google.com/admanager/answer/6366911), [code for native ads](https://support.google.com/admanager/answer/6366914) and [native styles](https://developers.google.com/ad-manager/mobile-ads-sdk/android/native/styles).

## How a zone gets filled

1. **The page holds an empty zone.** The zone block prints a named zone (which zone, which target) and, inside it, inert templates: one style for each format the zone accepts, and, when it accepts custom creatives, a frame with an empty slot for them. Each carries the label and the disclosure line. Nothing about any sponsor is in the cached page, so no flight ever needs a cache purge.
2. **The script asks.** For the zones on the screen or within one screen of it, it posts one request naming each zone, its target and the tokens of what the page already shows. It says nothing about the reader. A zone further away is asked about when the reader gets near it.
3. **The server decides,** each zone in the page’s order. It keeps the flights that match the zone, the target and the time right now and haven’t reached their goal; takes the highest tier that has any (Exclusive, then Paid, then House); within it prefers flights naming the exact target over Any; drops creatives already shown on this page if any others remain; and makes one weighted random draw. The winner is then read again from its own records. If something changed a moment ago and it may no longer show, the server draws again, down to the lowest tier, so a zone closes only when nothing can show.
4. **The answer is the winner only:** its format and fields (or prepared HTML for a custom one), its flight’s number, its sponsor’s slug and a signed token. Never the other flights, nor any tier, weight, date, goal or order. The script draws it: for a standard format it copies the zone’s style for that format and fills in the fields as text, never as HTML. For a custom creative it puts the prepared HTML into the frame’s slot: that HTML comes only from Flight, already cleaned on the server, and the script parses it inertly and checks it against a short list of allowed tags and attributes before it touches the page. Every link goes out with `rel="sponsored nofollow noopener"`.
5. **The script counts,** as described under Counting.

### The decision

- **One request, never cached.** The decision address is POST and always answers `no-store`. A request takes at most 20 zones; a page with more sends more, one after another, so each knows what the ones before it put up. A request from another site is answered with nothing.
- **Nothing public.** No address lists what is running, what is about to, or what it is up against. Someone who watches a page sees what any reader sees.
- **The candidate list** is one private stored value: the flights that can show now or within three hours, with their exact times, tier, weight, target and goal, and no creative content. It only saves reading every flight at each request. It is rebuilt when a creative, flight or order is saved, trashed, restored or deleted, or an order’s status changes; when a sponsor term is edited; when a target category is deleted; when the site time zone changes; when Flight is upgraded; every hour; and when it is needed and more than 90 minutes old. Only one rebuild runs at a time, behind a short lock. Because the winner is read again before it is answered, a list a moment behind a change can’t put up something that may not show.
- **Times, not dates.** Flight turns “both days included, site time zone” into exact times, checked against the server’s clock at each decision. The reader’s clock is never used.
- **Goals are live.** Each decision reads what a flight with a goal has served so far. Without a limit on senders a script can use a goal up, so the advice is no goal on a Paid flight unless the sponsor bought a number, and a flight that served half its goal in one day is listed as a problem.
- **The token** names the flight, creative, zone, target and moment of the decision, with a random number, signed with a secret of the site. It is what counting messages carry, and what proves to the next request what a page already shows. It says nothing about the reader and is kept only in the page’s memory.
- **A page left open** asks again after five minutes, or the second a flight on it ends when that is sooner, and only while its tab is in view. The server answers for each zone: keep what is there while its flight may still show, replace it, or close the zone. A higher tier that has come up since doesn’t push out what is showing.
- **When the answer doesn’t come,** within three seconds, or can’t be read, the zones asked about close and aren’t asked about again on that page view. A zone already filled keeps what it shows.
- **A zone nothing can show in** gets a token of its own, naming only the zone and the target, and only while counting is on. The script hands it back once, so an unsold zone’s readers are known (Checking availability). Deciding still writes nothing.
- **A page the browser only prepares** (prerendering) decides nothing until the reader opens it. A zone the page hides (one for another screen size) is decided, and counted, only once it shows.

### The zone in the page

- **No jump on load.** A zone is in the page from the first paint, not hidden, and the theme’s CSS reserves its room, so nothing moves when the script fills it. The script closes a zone only when no answer comes or nothing is eligible. A zone is only placed where a House flight guarantees it is filled.
- **Without JavaScript** the zone is hidden by a style rule that applies only where scripts are off (the scripting media query, with a noscript rule for older browsers), so it takes no space. Every page works as it does today.
- **Zones that arrive later.** A list that loads more rows brings more zones, and Flight fills each as it arrives. A zone already filled keeps its creative. Zones are never retargeted in place: when a category pill is picked the list prints new zones carrying the new target. A page that can receive zones later renders at least one zone, or the zone block’s assets, in its first response, with the classes the zone’s styles use, because a fetched batch can’t bring scripts or compiled styles with it.
- **No repeats while there is a choice.** The same creative shows once per page until every eligible one has been shown; after that it may repeat, and each place it shows counts as its own showing.
- **Landmarks.** A zone registered as a landmark prints as a labelled `aside`. Any other zone prints as a plain `div`, so a long list doesn’t fill a screen reader’s landmark list with one repeated name.
- **Plain technical names.** File names, addresses, class names and data attributes say “flight”, never “sponsor”, “ad” or “banner”, because blocker lists match those words even on first-party pages. The label a reader sees and the link marking can’t avoid them, so a blocker may still hide a zone; the numbers never include those visitors.

## Counting and reporting

### What is counted

| Number | Meaning |
| --- | --- |
| Served impressions | The creative was drawn in a zone. Each zone it is drawn in is one showing |
| Viewable impressions | At least half of it was in view (half the screen, for one taller than the screen), in a visible tab, for one continuous second: the industry’s rule (the MRC’s) |
| Viewable rate | Viewable over served |
| Clicks | An ordinary click, a middle click or the keyboard on a link in the creative |
| Click rate | Clicks over served impressions |
| Filtered | Messages the server refused, by reason |

All are totals and not unique people, and visitors with blockers aren’t counted. They are a fair guide for a flat-fee sponsorship, not billing-grade, and every report and CSV says so.

### How the script counts

- **Served is sent when the creative is drawn.** Seen is a second message, sent once the one-second rule is met; then the script stops watching. Nothing waits for the visitor to leave, because phones often never signal it.
- **A fast click still counts its view.** The script remembers, per creative, whether it has sent seen. When a click comes before the one-second rule is met, the script stops its timer and sends seen together with the click. Nothing is counted twice or lost, with or without an object cache.
- **Each showing counts once.** A showing is one creative in one zone, and it is served, seen and clicked at most once each. The script sends each once, and the server remembers used tokens, so a repeat never counts, however it is sent. The same flight in two zones on a page is two showings. Until version 0.24.0 a flight counted once per page view wherever it showed; the report marks the day this changed. A showing’s messages leave in order, each after the one before it has gone, and a kind already counted or at its ceiling is dropped alone, never the rest of the message.
- **Messages survive leaving the page.** They are sent with the browser’s beacon call, or a keep-alive request, straight to the counting address. The sponsor’s real address stays on the link; there is no redirect.
- **What a message carries:** the token the decision came with and what happened (served, seen or click), and nothing else. It carries no login. The flight, zone and target are read from the token, never taken on the sender’s word.
- **What can’t be seen.** A link opened from the right-click menu isn’t visible to any script and isn’t counted; every system that counts in the page has the same gap.
- **A counting switch** travels with every decision. Turned off in Settings, zones still fill and nothing is sent. Each time it is turned off or on the time is recorded, so the report can mark the hours that weren’t counted.

### What the server checks

| Check | Refusal reason recorded |
| --- | --- |
| The token is one this site signed, unchanged. So only something Flight itself decided can be counted, for the zone and target it was decided for | Token not Flight’s |
| Served arrives within five minutes of the decision; seen and click within 24 hours. A flight that ends in between was still shown, so it still counts | Expired |
| The token hasn’t already counted this kind. Settled in the database, so of two sent at once only one counts | Repeat |
| Seen or click comes for a showing whose served message was counted | No served message |
| The post doesn’t come from another site, where the browser says so (the `Sec-Fetch-Site` header) | Another site |
| The browser doesn’t mark the request as a prefetch | Prefetch |
| The flight is under its daily ceiling, set in Settings | Ceiling |
| With an object cache only: one sender isn’t posting too many. The limit uses a marker scrambled from the sender’s network address with its last half removed and a key that changes daily; it lives in memory for minutes, is never written down and can’t be turned back into an address | Repeat |

The browser’s name isn’t used, because it isn’t reliably there behind the cache. Crawlers are filtered by the script having run, the checks above and the ceiling.

### How totals are stored

- **One row per day, flight, zone and target shown,** in Flight’s own table. Every count is one atomic statement, written straight through, never batched.
- **Used tokens** are remembered in a second table, only as a hash with the time and which kinds counted, and deleted after 25 hours by an hourly job.
- **The day** is the site-time day in which the server received the message. Changing the site time zone doesn’t rewrite past rows.
- **Each row records the sponsor, creative, target and order as they were** at the first count of that day, so a report still reads true after a flight is edited or removed.
- **Empty zones** are counted in a table of their own, by day, zone and target. They are never in a report, a CSV or a sponsor’s numbers, and a refused one isn’t in the filtered counts.
- **Filtered counts** are kept by day and reason, with the flight added only when the message named a real one. A refusal never creates a row from a value the sender made up.
- **No visitor is identified,** nothing is stored about a person, and no cookie is set.
- **Counting runs only in production.** On staging and local copies the inspector still works, nothing is counted, no Fathom event fires, and the status line says counting is off.

### Reporting

- **Reporting is for administrators only.** The Report screen shows totals by sponsor, creative, zone, target and dates, with served and viewable impressions, viewable rate, clicks, click rate and the filtered counts, and exports a CSV you can send a sponsor. Anything meant for a sponsor uses the zone’s plain name (“Category page header”), never flight, tier or weight.
- **Sponsors have no access of their own yet.** Later, a sponsor gets a user account with access to one or more sponsors’ numbers.
- **The status line** in wp-admin shows whether the candidate list is healthy and when it was last built, whether counting is on, whether a persistent object cache is in use and which limit is off without it (the Report says so too), and warns when a day's refused messages pass half of its served impressions.
- **Fathom is a second count.** Flight announces each click as a page event; the theme’s Fathom listener turns it into one event named `Sponsor: <sponsor> <zone>`, for example `Sponsor: northwind category-header`. An event can never be renamed once it fires.

### Order reporting

Flights and zones report delivery; orders report money. Every figure is worked out on read at the order, and no budget is split between flights.

- **Three totals, never blended:** Cash (Paid orders), Assigned House Value (House orders) and Foregone Value (Comp orders). No rate is shown across kinds, and totals never add across currencies.
- **Per order:** cost per thousand served (eCPM), cost per thousand viewable (vCPM), cost per click (eCPC), and progress through the term and delivery.
- **Prorated or final, and labelled as such.** While an order is in flight its amount is prorated by the whole days of its term that have passed (today counts once it is over). A Paused order shows a dash, since when it paused isn’t part of the order. A Completed or ended order shows final figures on the full amount. Before the term starts, or where there is nothing to divide by, the figure is a dash.
- **House value.** Valued House campaigns are separate orders per zone and category; the evergreen Any House flight stays unvalued. A House vCPM is always labelled “Implied vCPM at assigned value”, so it is never read as a market rate.
- **Category sell-through** compares paid delivery with valued House delivery in each category, to inform pricing.
- **Internal only.** Amounts, rates and assigned values never appear in a CSV meant for a sponsor. Financial exports stay in wp-admin.

### Checking availability

Before promising a sponsor anything, you enter a zone, a page, dates, a tier and a weight, and Flight says what share such a flight would get. A sponsorship is a share of what a zone shows for a term, not a number of views, so the share leads and needs no traffic. Nothing is saved or booked.

- **What it answers:** the flight’s share and the sponsors it would share with; every Paid or Exclusive flight booked on those days, with its sponsor and its share before and after; conflicts (an Exclusive already booked, a flight that could never show); and drafts, apart, as not booked. When there is enough history, a supporting estimate of viewable impressions, with a typical day.
- **A typical day** is the median of the last 28 full days, whoever was showing, so one busy day can’t raise it. Readers who found the zone empty count too, at the zone’s usual viewable rate. Days when counting was off are left out.
- **Every day is walked** with the flights booked on it, and the share comes from the same code that decides for visitors. A flight with a goal gives its share back once the goal would be used up.
- **Booked** means published, with an order that allows it. A creative that isn’t ready yet doesn’t free the days.
- **The views are an estimate from past traffic, not a promise,** and says so. With fewer than 7 counted days there is no estimate of views, and the share still stands.
- **Where:** the Check availability tab on the Zones screen, and `freewp-flight/check-availability`. Both print the same answer, and both are internal, because they name other sponsors.

## Sponsor previews

Every creative has a preview link with a secret token. You copy it, send it to the sponsor, and can revoke it. Opening it shows the normal cached page; the script reads the token, asks for that one creative with a POST that is answered `no-store`, and shows it under a clear Preview banner in every zone on the page where it has a flight, whatever the dates. A creative with no flight yet, or with none on this page, shows in every zone on the page, and the banner says so. The page’s other zones stay empty. It works for drafts and future dates. A link that has expired, was turned off or was never made opens nothing, and the page says the link has expired or was turned off.

- **The token** belongs to one creative, is long and random, is stored only as a hash, expires after 14 days, and can be revoked sooner. The lifetime is a setting (1 to 90 days). Making a new link turns the old one off.
- **It doesn’t leak.** The token sits in the part of the address after the `#`, which is never sent to the server, the CDN or Fathom. The script removes it from the address bar as soon as it has read it, and the preview sends no referrer when the sponsor clicks through.
- **Nothing is counted** in preview: not Flight’s totals and not Fathom’s events.
- **The preview address is rate-limited: one sender, at most 30 requests in five minutes, and none from another site.**

## Seeing, managing and auditing

Flight can be inspected on the site, managed from one place in wp-admin, and read or driven over MCP. All three run on the same code, so they can’t disagree with each other or with what visitors get.

### The inspector, on the site

A signed-in administrator can switch on the Flight inspector from the admin bar on any page that has a zone.

- **Every zone is outlined** with its name and target, including zones that are empty or closed.
- **Each zone explains its decision:** every flight considered and why each is in or out (wrong zone, wrong target, not started, ended, a lower tier, no style for its format, reached its goal, already shown on this page), the winning tier, each candidate’s weight and its share as a percentage, and which one was drawn.
- **The health of what it decides from:** how old the candidate list is, and whether counting is on for visitors.
- **Try things:** draw again, show one chosen flight, or see the page as it will be on another date or for another target. Each decision also lists the flights left out at that time and why (not published, no order that lets it run, starts later).
- **Nothing counts** while the inspector is on: not Flight’s totals and not Fathom.
- **One source of truth.** The rules exist once, on the server. The decision address, the inspector and the explain-decision ability all run that code, and it returns its reasons along with its pick, so the inspector can’t show a different answer from the one visitors get.
- **Only administrators ever load it.** The page everyone else gets has no trace of it. It asks its own administrators-only address, which is POST and answered `no-store` and never gives out a token, so nothing shown there can be counted.

### One Flight area in wp-admin

Everything sits under one top-level **Flight** menu, not scattered across the default menus. The menu reads Overview, Sponsors, Orders, Creatives, Flights, then Zones, Report and Settings.

| Screen | What it holds |
| --- | --- |
| Overview | The status line, what is live now in each zone, what starts or ends in the next 14 days (flights, and Authorized orders whose term ends), and every open problem: Exclusive conflicts, a zone with no House cover, a stale candidate list, a flight that can never be eligible, a Paid or Exclusive flight with no order, an order whose sponsor differs from its flight’s |
| Flights | The schedule |
| Creatives | What is shown |
| Sponsors | The organizations |
| Orders | The commercial agreements |
| Zones | Every registered zone: its label, what it aims at, the formats it has a style for, its live flights, its House cover, its inventory (viewable impressions over the last 30 days for each target, counted from House messages too), what is unsold in the coming months, and the same months for each page with a booking (Exclusive named). A second tab checks availability |
| Report | Totals and the CSV |
| Settings | The label’s wording, the counting switch, the daily counting ceiling, preview link lifetime, which abilities are switched on, and whether removing Flight removes its data |

The lists have a sortable, filterable column for every key field, so the whole schedule can be audited without opening a record.

| List | Columns |
| --- | --- |
| Flights | Sponsor, creative, order, zone, target, tier, weight, starts, ends, state, problems, last changed by and when. Impressions and clicks are in the Report |
| Creatives | Sponsor, a preview, standard or custom, flights (live, scheduled, ended), preview link state, last changed by and when |
| Orders | Sponsor, kind, amount and currency, status, payment state and due date, term, flights, reference, last changed by and when |
| Sponsors | Slug, website and creatives. The edit form says when the slug is locked |

**Change history:** creatives keep WordPress revisions, so every version of a creative can be read and restored, and each flight keeps a change log of who changed what, when, from which value to which, including changes made over MCP. Each order keeps a change log of every other field (kind, amount, currency, payment, due date, term, reference, sponsor, title), and a log of its status changes, each with its required reason. Only changes that were saved are logged. A change saved without one is still saved, and the order lists it as a problem. Both logs show on the record's own screen and through freewp-flight/get-change-log.

### Abilities, for MCP

Flight registers its actions with WordPress’s [Abilities API](https://developer.wordpress.org/apis/abilities-api/), in a `flight` category. The site’s MCP connector turns registered abilities into tools, so Flight needs no integration of its own. Each ability declares what it takes and returns, checks for an administrator, is marked read-only or destructive, and states whether it is shown in REST, since WordPress hides an ability from REST unless it says so. Every Flight ability is shown in REST, at /wp-json/wp-abilities/v1/abilities/freewp-flight/<name>/run (GET to read, POST to write, DELETE to move to the trash), and the MCP connector lists one once an administrator ticks it under Easy MCP AI > Tools > Abilities. Every ability that changes something (each Write and Destructive one, the order abilities and `deploy` included) can be switched off in Flight > Settings > Abilities, so a switched-off ability is a real boundary rather than one door of several; those that only read are always on; a switched-off ability stays listed and answers that it is off when run.

| Ability | What it does | Kind | On by default |
| --- | --- | --- | --- |
| `freewp-flight/list-zones` | Registered zones with what each aims at, its formats and its size | Read | Yes |
| `freewp-flight/list-sponsors`, `freewp-flight/list-creatives`, `freewp-flight/get-creative` | The records, including a creative’s prepared content | Read | Yes |
| `freewp-flight/list-flights` | The schedule, filtered by zone, target or state | Read | Yes |
| `freewp-flight/explain-decision` | For a zone, target and time: the same explanation the inspector shows | Read | Yes |
| `freewp-flight/get-status` | The candidate list’s health and every open problem; `freewp-flight/deploy` runs what `wp flight deploy` runs (upgrade, candidate list rebuild) and returns the same | Read | Yes |
| `freewp-flight/get-report` | Totals by sponsor, creative, zone, page or day for a range of days, with the filtered counts and when counting was off; with `orders`, the internal order report too (each order’s figures, the three totals, category sell-through); freewp-flight/get-change-log returns a flight’s change log, or an order’s status log and change log, newest first | Read | Yes |
| `freewp-flight/check-availability` | What a flight would get before it is booked: its share, who is booked, what stands in the way and an estimate of views | Read | Yes |
| `freewp-flight/create-creative`, `freewp-flight/update-creative` | Write a creative as block content, saved as a draft; freewp-flight/publish-creative publishes it so its flights can show | Write | Yes, and can be switched off |
| `freewp-flight/create-flight`, `freewp-flight/update-flight` | Schedule a flight, saved as a draft | Write | Yes, and can be switched off |
| `freewp-flight/create-preview-link`, `freewp-flight/revoke-preview-link` | Preview links | Write | Yes, and can be switched off |
| `freewp-flight/publish-flight`, `freewp-flight/end-flight` | Make a flight live, or end it now | Write | Yes, and can be switched off |
| `freewp-flight/delete-flight`, `freewp-flight/delete-creative` | Move a record to the trash, never past it; totals are kept | Destructive | No, until switched on |

- **The same path as wp-admin.** An ability runs the same checks, returns the same warnings as data, and writes to the same change log, marked as made through an ability.
- **What is sent is what is saved.** An ability never fills in a value that wasn’t given.

## What the theme does

This work stays in `freewp-theme`.

### Zones

Flight puts no limit on where a zone may sit: the theme adds a zone wherever one works. The rule that stays is that a zone is never an offer row or inside one. These are the first three.

| Zone | Where | Target | Landmark |
| --- | --- | --- | --- |
| `category-header` | Top of a category page, above the list, and top of `/offers/` when it is filtered to one category | The category | Yes |
| `home-list` | Between stretches of the home list, once per batch of 20 | Any, or the category pill picked | No |
| `category-list` | Between stretches of a category page’s list, after the 10th row | The category | No |

On the home list, the zone asks for Any until a category pill is picked. A flight aimed at that category then shows there in place of the Any flights.

### How a sponsored message looks

- **Shape:** a full-width band on the light surface colour with a black rule on the left: the label, then the creative. The standard text ad is the sponsor’s name in bold, the message, and one plain underlined link. Whatever the creative, the theme’s styles keep it off the offer look: no yellow Claim-style button, no Save. It can’t be read as an offer.
- **Under it, small:** “Sponsors don’t change this list. How sponsorship works”, linking to Disclosures.
- **In a list,** the zone sits between two lists, never as a list item, so a screen reader doesn’t count it among the offers. It is never in “N live offers”, never saveable, never in the offer feed.
- **Responsive.** The zone fills the width it is given and the theme’s CSS reserves its room at each width.
- The theme gets this look by overriding Flight’s zone block, the Blockstudio way, without copying it. The theme’s Blockstudio settings gain `freewp-flight/*` in the allowed block tags.
- **Perfmatters, in code:** the theme excludes Flight’s script from Delay JS and turns Remove Unused CSS off on pages that hold a zone, as it already does for the Saved page.
- **Fathom:** the theme’s listener turns Flight’s click event into the Fathom event.

### What the site says

- **The SPONSORED label on offer rows is retired.** A sponsor’s own offer row is editorial, and the zone carries the label. The Affiliate note is untouched.
- **Disclosures, “Sponsored placements”, draft:**

> A sponsor pays for a short message on FreeWP, marked Sponsored. It shows beside the lists, never as one of the offers.
>
> Sponsorship doesn’t buy a listing, a place in any list, a softer catch, a review, or the removal of anyone else. A sponsor’s own offers are checked, listed and ordered like every other offer, and come off the list if they stop meeting the bar.
>
> FreeWP counts how often a sponsored message is seen and clicked. It counts totals only and keeps nothing about you.

- **FAQ, draft:** “How does FreeWP make money?” becomes “Some links earn a commission, marked under the Claim button. Sponsors can buy a labeled message beside the lists. Neither changes what’s listed or in what order.” “Can a vendor pay for a better rank?” gains “A sponsor gets a labeled message, never a place in a list.”
- **No promise about sponsor links.** Flight doesn’t dictate where a sponsor’s link goes, so the site’s copy never says a sponsor link is free of affiliate tracking.
- **llms.txt and the footer line** are brought in step with the same words.
- **Vendor pages:** one line under the head: “Is this your company? We checked these terms against your own pages. If something is wrong or out of date, tell us and we’ll fix it.” It links to `/submit/` and says nothing about sponsorship.
- **The `/sponsors/` page:** editable in wp-admin and indexed, with an inquiry form built in WS Form like `/submit/`. What it offers and at what price is yours to write when that is decided.

## How Flight is built

Checked against Blockstudio 7.7.15’s docs and source.

| Part | Built with | Note |
| --- | --- | --- |
| Record types | Registered by Flight’s own bootstrap on `init`: the sponsor term and the creative, flight and order post types, all private | Not in Blockstudio’s `init.php` files, which run too late |
| Blocks | `Blockstudio\Build::init()` pointing at Flight’s own folder, called on a hook once Blockstudio exists | Block and ability names start `freewp-flight/` |
| Creative edit screen | The block editor canvas, started from a block template, limited to the format blocks and the custom canvas blocks | The content is what is served |
| Flight and sponsor fields | Flight’s own field panels (WordPress’s meta box API, no field plugin): zone, target, dates, tier, weight, cap and goal on a flight; website on a sponsor; kind, amount, currency, status, payment state, due date, term and reference on an order | Stored as ordinary post and term meta. Zone and target choices are filled from the registered zones and the site’s categories. A flight is linked to its creative as its parent. A saved value a panel no longer offers (a zone the theme dropped, a deleted category) stays chosen, so saving never drops it |
| Lists in wp-admin | WordPress’s own list screens under one Flight menu, with a sortable column for every key field | DataViews where a screen clearly gains from it |
| Zone block | `freewp-flight/zone`, with its script beside it | Blockstudio adds a block’s assets only to pages that render it |
| Decision, counting and preview addresses | Blockstudio `rpc.php`, three open functions: `decide`, which answers what each zone shows, `count`, which takes a token and what happened, and `read`, which answers a preview link | Open functions need no token, so a beacon works from a cached page. The script posts straight to the address and never uses Blockstudio’s own helper, which a browser can drop when a click leaves the page. Blockstudio adds a very small inline script to every page once any block has such a function |
| Totals, empty zones and used tokens | Flight’s own tables, one atomic statement per count | Flight talks to the database directly only here and for its locks |
| Candidate list | One stored value that isn’t autoloaded and has no address. No file is written anywhere | Rebuilt whole; the winner of every decision is read again from its own records |
| Scheduled jobs | Blockstudio `cron.php`: hourly rebuild of the candidate list, hourly tidy-up of used tokens | Switching Flight off unschedules its own jobs by name. Blockstudio’s own clean-up runs only when Blockstudio is switched off and would take the theme’s jobs too |
| Abilities | WordPress’s Abilities API |  |
| Checks | VIP coding standards with Human Made’s structure rules, PHPStan, unit tests, browser tests | Heavy unit tests on the one deciding function, written so tests can fix the random draw |

### Deploys and upgrades

- **Merges to `main` deploy to the site automatically,** and each release is also cut as a tagged version. A merge reaches sponsors at once, so every merge must be safe to ship.
- **Other sites update from the Plugins screen.** Flight carries Plugin Update Checker, the library Blockstudio uses, which reads a small file attached to the latest GitHub release and hands it to WordPress. Each of the two zips has its own file, so a site keeps the one it installed. The upgrade steps run on the next wp-admin visit or `wp flight deploy`. A copy deployed from the repository has no library and is never offered an update. The plugin header’s Update URI keeps WordPress from offering a WordPress.org plugin of the same name in Flight’s place.
- **Every pull request lists the plain `wp` commands to run after it deploys.** Flight provides one command that runs any upgrade steps and rebuilds the candidate list.
- **Upgrades never rely on activation,** which a deploy doesn’t trigger. Flight stores its data version and runs upgrade steps once, from that command or an administrator’s wp-admin visit, never on a visitor’s request.
- **Table changes only add.** No column is renamed or removed, so the previous version still runs after a rollback.
- **Any order is safe.** The theme without Flight renders nothing in a zone; Flight without zones does nothing; a cached page that names an address Flight no longer has closes its zones until the page cache turns over.

### What is kept, and removal

- **Kept until you delete them:** the records, their revisions and change logs, the totals table, the counts of empty zones, the filtered counts, the counting switch history and the settings.
- **Kept for about a day:** the hashes of used tokens. **For minutes, in the object cache only, when there is one:** repeat markers.
- **Switching Flight off** leaves the site working and the data in place.
- **Removing Flight** deletes its data only if you chose that in Settings: the table, the records, the sponsor terms, the settings and its scheduled jobs, and nothing of the theme’s.

### Privacy

Nothing personal is collected and nothing is stored on a reader’s device, so no consent banner change is expected. The privacy policy in iubenda should gain a line: sponsored messages, and places left empty, are counted in total, the counting requests appear in ordinary server logs, Fathom records sponsor clicks by name, and daily totals are kept until deleted. If an object cache is added, a shortened network address is also used for a few minutes to limit repeats and is never stored.

Other properties: translatable from day one; no build step; the repository gets this spec, a changelog and an `AGENTS.md` with the first commit.

## Engineering standards

Flight is held to WordPress VIP’s platform rules and Human Made’s (Altis) engineering standards, the same two the theme follows, so it would pass review on either host. Researched 2026-12-18 from their published docs. Three of the rules changed this design, and they are marked.

### Code style and structure (Human Made)

- **One namespace per feature,** under `Freewp\Flight\` (for example `Engine`, `Counting`, `Zones`), named for what it does, not the technology.
- **Files either declare things or run code, never both.** Only the main plugin file runs code. Functions live in `inc/<feature>/namespace.php`, classes in `class-<name>.php`.
- **Hooks only in `bootstrap()`.** Loading a file never hooks anything; the main file calls each `bootstrap()`.
- **Named callbacks, never anonymous functions, on hooks,** so any hook can be found and removed.
- **Type declarations everywhere they are safe,** short arrays, declared visibility, and docblocks written as instructions (“Build the list”).
- **Blockstudio’s own files** (`init.php`, `rpc.php`, `cron.php`, block templates) are the stated exception: they stay a few lines long and call into the namespaces.
- **JavaScript:** modern modules, `const` by default, no `var`, no jQuery, no library and no build step.

### Platform rules (WordPress VIP and Altis)

| Rule | What Flight does |
| --- | --- |
| No writes to the filesystem. Servers are read-only, and uploads is a remote store on both hosts | **Changed the design:** nothing is kept in a file. The candidate list is one stored value |
| Avoid uncached work on the front end; keep database writes off page views | **Changed the design:** counting never rides on a page view. Building a page never reads or writes the database for Flight. Deciding is its own small uncached request after the page has loaded, one for all the zones near the screen, reading a stored list and the winner’s records and writing nothing. Counts arrive as their own small requests, a few atomic statements each. This is the one deliberate exception to the rule, because a choice made for this moment can’t come from a cache |
| The visitor’s browser name and referring page aren’t reliably available to PHP behind the cache (Altis strips both) | **Changed the design:** crawler filtering can’t lean on the browser name. It leans on the script having run, the signed token and the daily ceiling |
| Cached pages are the same for everyone; never vary on person, device or address | Already the core of the design |
| No PHP sessions and no cookies for visitors | None are used |
| Custom tables: site prefix, created by an upgrade routine, indexes matched to the queries, prepared statements, cached reads | The tables are made by an upgrade routine; the totals have one unique key on day, flight, zone and target shown and an index by flight for goals; report queries are cached |
| Direct database access is flagged for review | Three areas do it, with each ignore naming the rule and the reason: totals and empty zones, used tokens, and the locks and marks several requests write at once, which WordPress’s own option functions can’t keep to one holder |
| Queries are bounded, skip counts they don’t need, and never filter front-end lists by a field’s value | Flight looks for flights only when a record is saved or on a schedule. A decision reads one stored list and the winner by its ID, and never searches |
| Stored values aren’t autoloaded unless every page needs them | The candidate list and settings are not autoloaded |
| Requests end within 60 seconds; longer work goes to scheduled jobs | List rebuilds and tidy-ups are small scheduled jobs; the CSV is streamed and capped |
| Scheduled jobs must behave under a real job runner (Cavalcade on Altis, VIP’s cron) | Jobs can run twice or late without harm, and every decision checks dates anyway |
| Sanitise input where it arrives, escape output where it is printed | Decision, counting and preview inputs are checked for shape, and against registered zones, signed tokens and stored hashes, before anything is touched |
| Admin actions check both a nonce and the person’s capability | Saving, revoking a preview link and exporting the CSV all do |
| Never put HTML into the page as a string from JavaScript | Standard formats are filled in as text only. The one stated exception, with its own tests, is a custom creative: HTML that Flight itself prepared and cleaned on the server. The script never joins strings into the page; it parses the creative inertly, keeps only allowed tags and attributes, and then places it |
| Use WordPress’s time zone, never change PHP’s | All date work goes through WordPress’s own time zone |
| No remote requests on the front end | Flight makes none at all |
| Sending mail is flagged for review | Flight sends no mail |

### How it is enforced

- **PHPCS** with the `WordPress-VIP-Go` standard, as in the theme, where warnings fail too, plus Human Made’s `HM` ruleset for the structure rules. Where the two disagree, VIP wins and the exception is written down.
- **PHPStan at its strictest level,** with no baseline: findings are fixed, not recorded.
- **A small repository check,** like the theme’s, for what no tool knows: every `bootstrap()` is called, no anonymous functions on hooks, the Blockstudio files stay thin.
- **No check is ever loosened to get green,** and no ignore goes in without naming the rule and saying why.
- **`AGENTS.md`** in the repository carries these rules, so every later change is held to them.

Sources: [VIP code analysis: errors](https://docs.wpvip.com/vip-code-analysis-bot/phpcs-report/errors/), [VIP PHPCS report](https://docs.wpvip.com/vip-code-analysis-bot/phpcs-report/), [VIP custom tables](https://docs.wpvip.com/databases/custom-tables/), [VIP page cache](https://docs.wpvip.com/caching/page-cache/), [Human Made PHP style](https://engineering.hmn.md/standards/style/php/), [Human Made JavaScript style](https://engineering.hmn.md/standards/style/javascript/), [humanmade/coding-standards](https://github.com/humanmade/coding-standards), [Altis page caching](https://docs.altis-dxp.com/cloud/page-caching/), [Altis limitations](https://docs.altis-dxp.com/cloud/limitations/).

## Build plan

Flight is built as a series of small pull requests. Each one is a changelog entry, passes every check, lists the `wp` commands to run after it deploys, and leaves the site in a working state, so the work can stop after any of them.

| # | Pull request | Repository | You can stop here with |
| --- | --- | --- | --- |
| 1 | Foundation: plugin skeleton, standards and checks, `AGENTS.md`, the test theme, dependency notices, the upgrade routine, the status line | Flight | A plugin that activates cleanly and does nothing |
| 2 | Records: sponsor term, creative and flight post types, field panels, the Flight menu, list columns, the privacy checks, warnings | Flight | A schedule you can enter and audit |
| 2b | Orders: the order record and its fields, the flight’s order link, the Orders list, their warnings | Flight | Orders you can enter and link to flights |
| 3 | Standard creative: the text ad format block, the block template, the standard-or-custom rule, field limits | Flight | Creatives you can write and preview in the editor |
| 4 | Delivery: the deciding function, the manifest, the zone block and its script, the order gates | Flight | A zone filled on the test theme |
| 5 | The `category-header` zone, its style, the Perfmatters handling, `freewp-flight/*` allowed | Theme | A House message live on a category page |
| 6 | Counting: the totals table, the counting address and its checks, the counting switch, production-only counting, the order recorded with each day’s totals | Flight | Served, viewable and click totals landing |
| 7 | Inspector and the read abilities | Flight | Every decision explained on the page and over MCP |
| 8 | Report with CSV, the order report, and the Overview, Zones and Settings screens | Flight | Numbers you can read and send |
| 9 | Sponsor previews | Flight | A link a sponsor can open before going live |
| 10 | Custom creatives, images and the image ad format | Flight | Creatives beyond the text ad |
| 11 | The `home-list` zone, the header on filtered `/offers/`, the Fathom event, the retired row label, the copy, the vendor line, `/sponsors/` | Theme | Sponsorship visible and explained across the site |
| 12 | Change log, the order status log, and the writing and destructive abilities | Flight | Full management over MCP with an audit trail |
| 13 | The `category-list` zone | Theme | The third zone |

**Changed since (0.24.0, 2026-12-21):** pull request 4 decided in the browser from a public list, the manifest. Vinny’s call: that exposed every option and sent content before deciding, so the decision moved to the server and the manifest is gone.

The open theme issues map across: #62 and #72 become Flight’s; #63 to #69 stay in the theme. Flight’s own issues are filed in its repository as the build starts.

### What the build must prove

Each of these is a test in the pull request named, not an assumption. Where there is a fallback it is stated.

| To prove | In | If it fails |
| --- | --- | --- |
| Signed-out requests to every private door are refused: records, revisions, autosaves, fields, the sponsor terms route, REST search | 2 | No fallback; fix |
| A creative prepared when saved matches what the editor shows | 3 | It is prepared by a request from the editor instead |
| A flight that starts or ends on the minute behaves correctly against an hour-old list | 4 | No fallback; fix |
| A burst of decisions stays quick on the site’s own host and leaves half its PHP workers free | 0.24.0 | A rate limit at the CDN, then more workers |
| No layout shift with scripts on, and no space taken with scripts off | 5 | No fallback; fix |
| A theme override can restyle the zone block and the format blocks | 5 | The blocks take their templates from the theme through a filter |
| Tailwind compiles the classes written inside a zone’s `<template>` | 5 | The zone is styled with plain CSS beside the block |
| With Remove Unused CSS left on for the site and the theme’s filter turning it off on pages that hold a zone, a filled zone keeps its styles, and the script isn’t delayed | 5 | No fallback; fix |
| With Flight absent the zone tag renders nothing and raises no notice, in the theme’s own tests | 5 | No fallback; fix |
| A beacon to an open Blockstudio function is accepted from a cached page and survives a common ad blocker, and the filled zone stays visible with the label wording in use | 6 | Flight registers its own REST addresses with neutral names |
| Decision, counting, preview and inspector answers are never cached by the CDN | 6, 7, 9 | No fallback; fix |
| The add-one statement keeps an exact count under a burst of parallel requests, on MySQL or MariaDB | 6 | No fallback; fix |
| Staging reports an environment other than production, so it doesn’t count | 6 | A setting turns counting off there |
| The site’s MCP connector lists Flight’s abilities | 7 | Flight states what the connector needs |
| A custom creative’s classes reach the page through Blockstudio’s sources filter | 10 | Custom creatives are styled with plain CSS |
| A list that loads more rows fills the zones that arrive in each batch | 11 | No fallback; fix |

## Later

Built after the plan above, when a sponsor needs one of them.

- **Even pacing toward a goal:** what is still owed, less what the days left should deliver, checked hourly, the Ethical Ad Server’s method. Stopping at the goal is built; pacing waits until a sponsor buys a fixed number of impressions.
- **Sponsor accounts:** a user account for a sponsor with read access to the numbers of one or more sponsors.
- **Competitor separation:** two sponsors marked as competitors never share a page, as Google’s exclusion labels do.
- **Time in view, and days and hours** on a flight.
- **Frequency caps:** the field is stored on every flight from the start and stays unenforced. Enforcing it beyond one page view needs storage on the reader’s device, which needs consent, so it waits for that decision.
- **Batching counts through an object cache,** if volume ever asks for it.
- **Impressions and clicks in the Flights and Sponsors lists,** a link from the Zones screen to a page with each zone, and a browser check with a common ad blocker.

### Email zones

Flight can serve creatives into emails, and the model already fits: an email zone is one more kind of zone, and a flight in it is an ordinary flight. What differs is delivery, because an email can’t run our script.

- **How it works:** the email holds an image address and a link address that share one key (the issue, and the slot in it). When a mail app asks for the image, Flight decides on the server with the same rules, draws the message as an image, and returns it. The link address looks up the same decision and forwards the reader to the sponsor.
- **What it reuses:** the records, tiers, weights, dates, totals table and report. The theme already draws share images in PHP. A standard creative can be drawn that way, because it is fields; a custom creative would need its own image or a text version.
- **What is new:** the deciding rules also running in PHP (kept as one small pure function on purpose, so the two can be tested against the same cases), an image address, and a forwarding link address. Email is the one place a forwarding link is needed.
- **Limits to state up front:** Gmail fetches and keeps images through its own proxy, and Apple Mail loads them whether or not the email is opened, so email “impressions” are image loads, not views, and are reported separately. Many mail apps block images until asked, so the email always carries the sponsor’s words and link as text too.
- **Privacy:** the key names the issue, not the reader, so every reader of an issue sees the same sponsor and nothing personal is collected.

## Outside the build

These are not built, and the build doesn’t wait for them.

- **Founding categories and price are not decided.** Once House messages run, the Zones screen shows real viewable impressions per category, which is a number to choose and price from.
- **Who may sponsor, and on what terms,** is yours to set. Flight enforces none of it.
- **What a sponsor should be told,** because the design makes it true: the numbers are a guide and not a traffic guarantee; Exclusive covers one zone and target, not the whole site; and a sponsorship doesn’t protect an offer from coming off the list.
- **A payment link and an agreement** don’t exist yet.

## Appendix: the contract between Flight and the theme

These three things are the whole surface between the two repositories. They carry a version number, and neither side changes them alone.

### 1. Registering a zone (the theme tells Flight)

```php
add_action( 'freewp_flight_zones', __NAMESPACE__ . '\\register_zones' );

function register_zones(): void {
	freewp_flight_register_zone( 'category-header', [
		'label'   => __( 'Category page header', 'freewp' ), // the one plain name used in admin, reports and CSV
		'target'  => 'taxonomy:freewp_category',             // what a flight may aim at; 'none' for a zone with no target
		'formats' => [ 'text' ],                             // the formats this zone has a style for; length limits belong to the format
		'landmark' => true,                                  // a labelled landmark; false for zones inside lists
		'size'    => 'fills its container',                  // a plain description for the editor preview and the Zones screen; the theme's CSS sets the real, responsive room
	] );
}
```

### 2. The zone in the page (Flight’s block prints it, the theme styles it, Flight’s script fills it)

The theme places `<bs:freewp-flight-zone zone="category-header" />` in a template. The block prints:

```html
<aside data-flight-zone="category-header" data-flight-target="142" data-flight-source="https://freewp.com/wp-json/blockstudio/v1/fn/freewp-flight/zone/decide" aria-label="Sponsored">
  <template data-flight-format="text">
    <!-- markup and classes come from the theme's override; this is the zone's style for the text ad format; Flight only fills the hooks; the label below is printed with freewp_flight_label(), never typed -->
    <span>Sponsored</span>
    <strong data-flight="sponsored"></strong>
    <p data-flight="desc"></p>
    <a data-flight="ctatext"></a>
    <a href="/disclosures/">How sponsorship works</a>
  </template>
</aside>
```

A theme’s override reads what to print from freewp\_flight\_zone( slug, target ), which returns the zone’s slug, target, decision address, label, landmark and formats for the page, or nothing when the zone isn’t registered or Flight can’t run; the override then prints nothing. A zone registered as a landmark prints as shown; any other zone prints as a plain div with no label. A zone prints one such template for each format it accepts, and, when its formats include custom, a plain frame with a creative slot (data-flight-slot) for custom creatives. The zone is not hidden in the page: its style reserves its room, and a style rule hides it where scripts are off. Flight fills a zone in place, hides it only when nothing can be shown, watches for zones added later, and announces what happened as page events the theme can listen to: `flight:filled`, `flight:seen` and `flight:click`, each naming the sponsor’s slug, the zone and the flight.

### 3. The decision (Flight’s script asks, Flight answers)

The script posts to the zone’s source address:

```json
{
  "params": {
    "zones": [
      { "zone": "category-header", "target": "142" },
      { "zone": "category-list", "target": "142", "token": "415.390.category-list.142.1798779650.9f2c….a41d…" }
    ],
    "shown": []
  }
}
```

and is answered, never cached:

```json
{
  "ok": true,
  "count": true,
  "again": 300,
  "zones": [
    {
      "keep": false,
      "flight": 412,
      "sponsor": "northwind",
      "token": "412.381.category-header.142.1798779660.51be….c07f…",
      "format": "text",
      "fields": {
        "sponsored": "Northwind",
        "desc": "Managed WordPress hosting with a free first month.",
        "ctatext": "Try Northwind free",
        "url": "https://northwind.example/"
      }
    },
    { "keep": true }
  ]
}
```

- **In the question,** `target` is a term’s number or `"any"`. `token` is what a zone already shows, when it is asked about again. `shown` holds the tokens of what the page’s other zones show, up to 60.
- **In the answer,** the zones are in the order asked. `{"keep": true}` leaves a zone as it is, `{"keep": false}` with no flight closes it (its `token`, when it has one, is only for counting that it stayed empty), and `{"keep": false}` with a flight fills it. `count` is the counting switch: when it is false the script fills zones and sends nothing. `again` is how many seconds to leave what is shown before asking again, 300 at most. `{"ok": false}` closes the zones.
- **Zones are never retargeted in place:** when a pill is picked the list prints new zones carrying the new target, and Flight fills them as it does any zone that arrives later. Each page event carries the flight’s number, the zone, the target and the sponsor’s slug.
- **An image ad** also carries its images under `images`: for img and icon, the address (the library’s large size for the main image, medium for the icon), width, height and alternative text. A custom creative carries its prepared HTML under `html`, in place of `fields`.
- **A counting message** is `{"params": {"token": "…", "k": ["served"]}}` and nothing else. It is trusted only as far as the server checks listed under Counting.

## Research: why build

Every ad server uses the four ideas in the model. Kevel’s glossary calls a flight “a collection of rules for one or more creatives that determine how an ad is served” and zones “saved placements that represent sections of a site”.

| Option | Cost | Why not |
| --- | --- | --- |
| Google Ad Manager | Free under about 90M impressions a month | Google’s script and cookies on every page; first thing ad blockers stop |
| Kevel | Roughly $9,000 to $140,000 a year | Priced for marketplaces |
| AdButler | From about $179 a month | Most of one sponsor’s fee; third-party script |
| Broadstreet | From about $299 a month | More than a sponsor pays; its WordPress plugin looks stale |
| Revive Adserver | Free, plus a second app to host | A separate app to patch, serving banners from another address |
| Ethical Ad Server | Free, plus a Django app to host | Closest in spirit, built to run a whole ad network |
| WordPress ad plugins | Free to about $90 a year | Can’t sit inside lists the theme draws; cache-safe delivery and tracking are paid add-ons |

**DataViews:** WordPress 7.1 finished it for core’s own Site Editor screens. Letting plugins register their own views was deferred, and core doesn’t share the script with plugins, so using it means bundling it with a build step.

**Reviews folded in (2026-12-18):** a parallel design from Gemini, and reviews of this spec from Muse, Gemini and Grok. From them: tiers and the weighted pick, reserved height, token previews, permanent flight IDs, private records, targets stored by term, the Any target, “flight” as the technical name, once-per-page picks, numbers described as a guide, the agreement points, tagged versions and building in small steps. Left out: a per-campaign disclosure label, a single campaign record, and contact emails on the site. **On 2026-12-21,** reviews from Grok and Muse of the move to server decisions: the winner read again before it is answered, a token bound to its creative and used once, one stored list and not two, and the load to prove.

Sources: [Blockstudio docs](https://blockstudio.dev/llms.txt), [Kevel glossary](https://dev.kevel.com/docs/kevel-glossary), [Kevel pricing on Vendr](https://www.vendr.com/marketplace/kevel), [AdButler pricing on Capterra](https://www.capterra.com/p/93247/Ad-Butler/pricing/), [Broadstreet pricing on TrustRadius](https://www.trustradius.com/products/broadstreet-ads/pricing), [Revive Adserver release notes](https://www.revive-adserver.com/categories/release-notes/), [Ethical Ad Server docs](https://ethical-ad-server.readthedocs.io/), [Google Ad Manager Small Business terms](https://www.google.com/doubleclick/publishers/small-business/terms), [Advanced Ads](https://wordpress.org/plugins/advanced-ads/), [AdRotate](https://wordpress.org/plugins/adrotate/), [DataViews in WordPress 7.1](https://github.com/WordPress/gutenberg/issues/76045), [Roadmap to 7.1](https://make.wordpress.org/core/2026/06/19/roadmap-to-7-1/). Prices from third-party listings are approximate.

## Research: what proven systems do

Flight’s rules are checked against the systems and standards that already do this work. Each row is something they do that Flight now does the same way.

| Source | What it does | What Flight takes |
| --- | --- | --- |
| MRC viewable impression guideline, and the IAB’s event names | A display ad is viewable when half its pixels are in view, in a visible tab, for one continuous second after it is drawn. “Impression” and “viewable impression” are separate events | Served and viewable are counted separately, a hidden tab never counts, and reports show the viewable rate |
| IAB OpenRTB Native 1.2 | Named assets with lengths: sponsored 25, title 25, 90 or 140, description 140, call to action 15; a square icon; a 1.91 to 1 main image; a privacy link | Field names and limits, the logo and image shapes, and the disclosure link as a fixed part of every style |
| Google Ad Manager | Formats apart from styles. Line items served by priority: Sponsorship, then Standard, then House. Exclusion labels keep competitors off one page. Ad space is reserved in CSS, never by script, and starts open where it is likely to fill | The format and style split, the three tiers, zones reserved in CSS and kept filled by House, competitor separation later |
| Kevel | Priorities as a waterfall, with a weighted lottery inside each (its defaults are Sponsorship, Premium, House). Impression addresses expire after 24 hours. Bot traffic is still served but counted as invalid. Clicks after the first on one impression aren’t counted | The same waterfall and weighted draw decided on the server for each request, tokens good for 24 hours, filtered counts kept by reason, one click per showing |
| Ethical Ad Server (Read the Docs) | Every ad offered carries a one-time number: a view counts once per offer, and a click only after a view and only once. Addresses are cut in half before hashing. Senders are rate-limited. A forced ad for testing is never billed. Pacing is what is owed less what the days left should deliver | A token for every showing with the same once-only rules, the shortened address, the inspector’s uncounted forced flight, and the pacing method for later |
| Advanced Ads (WordPress) | On cached pages it either embeds every candidate ad in the page or asks the server on each view. It counts in the browser after load, one click per ad per ten seconds. Advertisers get a private stats page and emailed reports. Known gaps: background tabs are counted and right-click opens are missed | Flight asks the server, for all the zones near the screen at once, and puts nothing about a sponsor in the page. A showing’s first click counts and no other, and a sponsor’s own view of its numbers is planned as sponsor accounts; the visible-tab rule closes the background tab gap; the right-click gap is stated |
| FTC native advertising guide | The label goes before the message, top left, in strong contrast, in one consistent term readers understand | The tag comes first in every style; it reads Sponsored unless changed in Settings |

**Deliberately not taken:** Kevel’s click redirect (Flight keeps the sponsor’s real address on the link), auctions and relevance scoring, per-person frequency caps and Advanced Ads’ visitor cookie (no cookies), and the Ethical Ad Server’s proxy and location databases (third-party data FreeWP doesn’t need at this size).

Sources: [MRC viewable impression guideline](https://www.iab.com/wp-content/uploads/2015/06/MRC-Viewable-Ad-Impression-Measurement-Guideline.pdf), [IAB OpenRTB Native 1.2](https://www.iab.com/wp-content/uploads/2018/03/OpenRTB-Native-Ads-Specification-Final-1.2.pdf), [Google Ad Manager line items](https://support.google.com/admanager/answer/177279), [Google on layout shift](https://developers.google.com/publisher-tag/guides/minimize-layout-shift), [Google on competitors](https://support.google.com/admanager/answer/6145371), [Kevel priorities](https://dev.kevel.com/docs/priorities), [Kevel tracking](https://dev.kevel.com/docs/tracking-overview), [Ethical Ad Server API](https://ethical-ad-server.readthedocs.io/en/latest/user-guide/api.html) and [source](https://github.com/readthedocs/ethical-ad-server), [EthicalAds client](https://ethical-ad-client.readthedocs.io/en/latest/), [Advanced Ads cache busting](https://wpadvancedads.com/manual/cache-busting/) and [tracking](https://wpadvancedads.com/manual/tracking-documentation/), [FTC native advertising guide](https://www.ftc.gov/business-guidance/resources/native-advertising-guide-businesses).
