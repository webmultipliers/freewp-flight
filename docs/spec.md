<!--
What Flight does and why, in full. It was written to build Flight for
freewp.com, so it names FreeWP's own zones, theme and plans; the guides in
this folder are the way in for any other site. To change what it says, open an
issue first. (Maintainer: this is a copy of a Claude Doc, rev 514,
https://claude.ai/artifact/CNyTyaZXSMms4Tr5h9Hn9m; change both together.)
-->

# FreeWP Flight: spec

Started December 18, 2026

**FreeWP Flight is everything a WordPress site needs to sell and run its own sponsorships.** You create the places a sponsor can appear, package and price them, take requests, book the sponsor, get their message approved, run it, and show them what it did. It all happens on your own site, with no ad network, no outside script and no cookies.

The running, counting and reporting are built and live on freewp.com. Release 1 (0.31.0) added zones without code, Release 2 (0.32.0) added aiming, and Release 3 (0.33.0) adds packages, the calendar and booking on one screen. The sponsor page and working with sponsors come next.

## Who it is for

A site owner who sells directly: a directory, a blog, a local news site, a community, a plugin or theme shop. They may have one sponsor or thirty, and a lot of traffic or almost none. They install Flight, and don’t need a developer to use it.

What a sponsor buys is **a share of a place for a term**, not a number of views. Flight can sell and record a sponsorship on a site’s first day. Views are reported afterwards, and are never needed to book.

## What Flight does

| Job | What you can do | Status |
| --- | --- | --- |
| Create places | Make a zone in wp-admin, drop it in as a block, or have it inserted for you | Built |
| Aim | Choose the pages, sections, devices, days and hours a sponsor runs on | Built |
| Package and book | Price a package, see what is open on a calendar, book it on one screen, renew it | Built |
| Sell | Publish a sponsor page and take requests | Release 4 |
| Work with sponsors | Give a sponsor a sign-in to see results, send a message, approve it and ask to renew | Releases 5 and 6 |
| Run | Decide on the server what each zone shows: Exclusive, then Paid, then your own House messages | Built |
| Prove | Count served and viewable impressions and clicks, and report them | Built |
| Automate | Do all of it through WordPress’s Abilities API, so an AI agent can run it over MCP | Built, and grows with each release |

### Why choose it

| Instead of | What it does well | What Flight does differently |
| --- | --- | --- |
| [Ad Inserter](https://wordpress.org/plugins/ad-inserter/), [Advanced Ads](https://wordpress.org/plugins/advanced-ads/) and similar plugins | Place ad code anywhere, without theme work | Matches that for sponsor messages, and adds the deal, the calendar, the sponsor’s own view and viewable counts |
| [Advanced Ads’ Selling Ads](https://wpadvancedads.com/add-ons/selling-ads/) | Checkout through WooCommerce, then the advertiser uploads and you approve | Sells a relationship and a term: request, agree, book, approve, renew |
| [Sponsy](https://getsponsy.com/) and [Broadstreet](https://broadstreetads.com/) | Calendar, sponsor portal, reports | The same jobs inside WordPress, with the data on your own site and no monthly fee |

### Principles

- **Useful in ten minutes.** Install, create a zone, add your own message, see it on the site. No code.
- **A share, never a view count, is what is sold.** No screen asks for traffic before it lets you sell.
- **What you enter is what is saved and shown.** Flight fills in no zone, tier, price or word. A booking copies values only from the package you wrote.
- **Problems are warnings, never blocks.** You can always save.
- **Every page stays the same for every visitor.** Page caches keep working.
- **A sponsored message is always labeled,** and no message can remove the label.
- **Flight sets no rules on who may sponsor** or where their links go.
- **One screen, one job.** Each screen fits a laptop without page scrolling: a list beside its detail, with tabs and panels rather than stacked sections. On a phone, the list and the detail are separate views.

### Never in scope

Ad networks, auctions and AdSense. Raw HTML or script from a sponsor. Targeting by person or location. Cookies, or anything else stored on a reader’s device. Popups, sticky ads and ad-blocker workarounds. Card details, checkout and invoices: payment happens outside Flight, and a separate add-on could connect it.

## The model

| Thing | What it is | Status |
| --- | --- | --- |
| **Sponsor** | The organization | Built |
| **Zone** | A named place on the site that shows one creative at a time. A theme can register one, or you create one in wp-admin | Built |
| **Creative** | The message: text ad, image ad, or custom | Built |
| **Flight** | One placing: this creative, in this zone, aimed here, from this date to that one, at this tier and weight | Built |
| **Order** | The agreement that lets flights run: kind, amount, term, status | Built |
| **Package** | What you offer for sale: which zones, for how long, how many sponsors share it, and the price | Built |
| **Request** | Someone asking for a package. Accepting it makes a draft booking | Release 4 |
| **Person** | A WordPress user who belongs to one or more sponsors | Release 5 |

A **booking** is not another record. It is the name on screen for an order with its flights and creatives, shown and edited together.

## Zones: create, place, aim

### Create a zone

Flight > Zones > New zone asks for a name, the formats it takes (text ad, image ad, custom) and where it goes. A zone made this way works like one a theme registers: same decision, counting, reports and previews.

- **Two sources, one list.** Theme zones and your zones sit together. A theme zone shows “Set by your theme” and can’t be moved from wp-admin.
- **The slug is permanent**. It is made from the first name you give the zone. The name can change. A zone with no flights and no counts can be deleted; any other can only be switched off.
- **It looks right without styling.** Flight’s plain style takes the site’s own fonts, colours and widths from `theme.json`, and reserves the zone’s room so the page doesn’t jump. A theme can still replace it.
- **Switching a zone off** hides it and keeps its flights and totals.

### Place it

| Way | Where it goes |
| --- | --- |
| Block | The Flight zone block, in the editor or the Site Editor, with an entry for each of your zones |
| In an article | After paragraph N, before heading N, in the middle, before the content or after it. Skips articles shorter than a length you set |
| In a list of posts | After every Nth post in a blog, archive or search list |
| Around the page | Under the header, above the footer, or in a widget area |
| Shortcode or PHP | For page builders and classic themes |

- **You choose which content gets it:** post types, categories, or everything except what you name.
- **One post can opt out,** with a switch in its editor sidebar.
- **It never splits something it shouldn’t:** not inside a list, table, quote or gallery, nor straight after a heading.
- **“Show me where”** opens a real page with every zone outlined, using the inspector that exists today.

### Aim a flight

A flight can carry rules for where and when it runs, and all of them have to fit. A flight with none runs everywhere its zone appears.

| Rule | Choices |
| --- | --- |
| Pages | Any number of categories, tags or other terms, single posts, post types, their lists, the home page, search. A term covers its own page, its posts, and the terms under it |
| Except | The same choices, left out. An exception always wins |
| Device | Phone, tablet, desktop |
| Days and hours | Days of the week and a start and end time, in the site’s time zone. Hours past midnight belong to the day they start on |

- **The closest match wins within a tier.** A flight aimed at the page beats one that runs anywhere. A device or an hour doesn’t make a match closer.
- **How it stays cache-safe.** The page prints which page it is, the same for everyone. The server looks up that page’s categories, tags and type itself. A page cached before 0.32.0 doesn’t say which it is, so flights with page rules stay off it.
- **Device** is the window’s width in three bands (under 768 pixels, up to 1024, and wider), sent with the question and never stored. It is the only thing Flight is told about a reader’s screen.
- **The inspector gives the reason** for each new rule: wrong page, left out here, wrong device, outside its hours.
- **Existing flights don’t change.** One category or Any keeps meaning what it does now.

### On freewp.com

The theme keeps its three zones: `category-header`, `category-list` and `home-list`. No offer row is ever sponsored or pinned, a zone is never an offer row, and a sponsored message never looks like one. Those are FreeWP’s rules, kept in its theme. Flight doesn’t impose them on other sites.

## Selling

### Packages

A package is what you offer. You write it once and book from it many times. Changing it never changes a booking already made. Once booked it can be switched off, not deleted.

| Field | Example |
| --- | --- |
| Name and description | “Hosting category sponsor” |
| Zones and pages | Category header and category list, on Hosting |
| Term | One month, starting on the 1st |
| Places | How many sponsors share it at once. One means the only sponsor. Four means a quarter each when all four are sold, and more when they aren’t |
| Price and currency | $250, or left empty to say “Ask” |
| Tier | Exclusive or Paid, chosen by you |
| On the sponsor page | Shown or hidden, from Release 4 |

**Places are how a share is sold.** A sponsor buys one of four places for March. Nobody has to guess a view count.

### The calendar

Flight > Calendar shows packages down the side and months across. Each cell says how many places are taken and by whom: open, held, booked or full. Click an open cell to book it, or a booked one to open the booking.

- **Held** keeps a place for a sponsor who hasn’t agreed yet, until a date you set. It then opens again by itself. Without a date, a draft keeps its places until you publish or cancel it.
- **Overbooking is a warning,** not a block, and every booking it touches says so. Only days that really overlap count.
- **It shows places, not forecasts.** A new site’s calendar is as useful as a busy one’s.

### Book it on one screen

Pick the sponsor, the package and the start. Flight makes a draft order and one draft flight for each zone, all filled from the package. You add the message, or ask the sponsor for it, then publish everything with one button.

- **Two messages in one booking** become two flights that take turns, so each keeps its own numbers. They share the sponsor’s place, so two messages show no more often than one.
- **Renew** copies a booking to a new term as a draft: the sponsor, places, messages and price. You enter the new dates.
- **Pause, extend, end or swap the message** from the same screen.
- **Without a package** you can still build an order and flights by hand, as today.

### The sponsor page

A Sponsor page block lists the packages you chose to show, each with its description, price and next open month, and a request form. Put it on any page and write what you like around it.

- **What is public:** the package, its price if you gave one, and the next month it is open. Never who holds a place.
- **The next open month can be hidden** in Settings, because it hints at how much is sold.
- **The page is cached** like any other. After a booking, the open month catches up when the site’s page cache does.

### Requests

The form asks for a name, work email, company, website, the package, a start month and a message. It lands in Flight > Requests as New, and you accept, reply or decline.

- **Accept** makes the sponsor, if it is new, and a draft booking from the package. Nothing goes live until you publish it.
- **Requests from elsewhere.** A form plugin, an add-on or an AI agent can add one through an ability.
- **Spam** is held back by a hidden field, a time check and a daily limit, with no outside service.
- **Payment is yours to arrange.** The order records Unpaid, Paid or Overdue, as today.

## Working with sponsors

### The workspace

A Workspace block turns one page of the site into the place where sponsorships are handled, outside wp-admin. You see every sponsor. A sponsor sees only their own.

| View | What a sponsor sees | What you see as well |
| --- | --- | --- |
| Sponsorships | Theirs, in plain words: Live, Starts March 3, Needs your approval, Ended | Every sponsor’s, and what needs you |
| One sponsorship | The message as readers see it, where and when it runs, its results | Order, tier, weight, history and every action |
| Messages | Write a text or image ad with a live preview, send it, answer changes | Approve, or ask for changes with a note |
| Results | Served, seen and clicks by day, place and message, with a CSV and a page that prints as a report | The same for any sponsor, and money on its own screen |
| People | Who has access, and invitations | The same for any sponsor |

**Never shown to a sponsor:** money reports, tier, weight, problems, the change log, or that another sponsor exists.

### From booking to renewal

1. You book, and invite the sponsor’s person by email.
2. They sign in, write their message or upload an image, and send it.
3. You approve it or ask for a change. An approved version is locked: a later edit is a new version that needs approval.
4. It runs for the term. They can see the results at any time.
5. Near the end they press Ask to renew. It arrives as a request with the old booking attached.

A sponsor never makes anything live. Everything they do is a draft or a request.

### Signing in

- **Invitation only.** There is no open sign-up.
- **No password.** They type their email and get a link and an 8-character code, good for 15 minutes. The link opens a page with a Sign in button, so an email scanner can’t use it up.
- **The answer is the same** whether or not an address is known, and codes are limited per account each day.
- **A sponsor person is a WordPress user** with one role that can do nothing in wp-admin. Anyone with another role keeps their usual sign-in.
- **One person can belong to several sponsors,** and a sponsor can have several people. A manager can invite and remove others.
- **Uploads** are PNG, JPEG, WebP or AVIF, have their metadata stripped and stay out of the public media address list until approved. Someone who already has a file’s exact address can still open it.
- **Their own visits are never counted.**

### Email

Flight sends only what someone is waiting for: an invitation, a sign-in code, “your message was approved” or “please change this” to the sponsor, and “new request” or “message to approve” to you. Each kind can be switched off, except sign-in. There are no newsletters, digests or tracking in any of them. They go through the site’s own mail setup, and Settings has a Send a test button.

### Before there is an account

Preview links stay as they are: a private link to one message in its real place, that expires after 14 days unless you change it and can be turned off. No sign-in is needed.

## The engine

Everything in this section is built and running, except where a release is named.

### Creatives

- **Two standard formats,** with the field names of IAB OpenRTB Native 1.2. The text ad has sponsored by (25 characters), description (140), call to action (25) and link. The image ad adds a title (90), a main image near 1.91 to 1 and a square icon. Limits stop as you type, so nothing is cut.
- **A custom creative** is built from paragraph, heading, image, buttons and group in the block editor. Flight prepares its HTML when it is saved and keeps only allowed tags. Everything else is left out and named as a problem.
- **The format is apart from the look.** Each zone has its own style for each format, so one message fits every zone.
- **One message, one creative.** Changed words are a new creative, so each message keeps its own numbers.
- **A link is served as entered,** marked `rel="sponsored nofollow noopener"`. Only a link that isn’t a web address is left out.
- **The label** reads Sponsored unless you change it in Settings. It comes first in every zone.
- **Release 7 adds a logo format** and zones with several places side by side, for a “Supported by” row. Each place is decided and counted on its own.

### Orders

| Field | Meaning |
| --- | --- |
| Sponsor | Must be the sponsor of every flight on the order |
| Kind | Paid, Comp (nothing charged, or a trade) or House (your own message, with a value if you want one) |
| Amount and currency | One whole number in the smallest unit, and an ISO currency code |
| Status | Draft, Authorized, Paused, Completed or Cancelled. Only Authorized runs |
| Payment | Unpaid, Paid or Overdue, with an optional due date. It never stops a flight |
| Term | Start and end, both days included. Flights show only within it |
| Reference | A plain ID, such as an invoice number. Never a link |

Exclusive and Paid flights need an Authorized Paid or Comp order. House flights can run without one. A make-good extends the original order. Every status change asks for a short reason and is logged.

### What can show

A flight can show when it and its creative are published, its zone exists and takes the creative’s format, the creative is complete and has one sponsor, today is inside its dates and its order’s term, its order allows it, its rules match the page, and it hasn’t reached its goal if it has one. Scheduled, Live and Ended are worked out from that, never stored.

### The decision

1. **The page holds an empty zone,** the same for everyone, with nothing about any sponsor in it.
2. **Flight’s script asks** about the zones on or near the screen, up to 20 in one request that is never cached.
3. **The server decides.** It keeps the flights that can show, takes the highest tier that has any (Exclusive, then Paid, then House), prefers those aimed at this page, avoids repeating a creative on the page, and makes one weighted draw, in which the flights of one package booking count as one. It then reads the winner again from its own records, and draws again if it may no longer show.
4. **The answer is the winner and nothing else:** its fields, its flight’s number, its sponsor’s slug and a signed token. No tier, weight, date, goal, price or competing flight ever leaves the server.
5. **The script draws it as text,** never as HTML. A custom creative’s prepared HTML is checked against the allowed tags a second time.

- **The list it decides from** is one private stored value, rebuilt when a record changes and every hour.
- **A page left open** asks again after five minutes, or when what it shows ends or its hours close.
- **With no answer in three seconds** the zone closes and the page carries on.
- **A goal is optional.** It stops a flight after that many served impressions. Leave it empty when you sell a share for a term.
- **The frequency cap field** is stored and not enforced, because enforcing it needs storage on the reader’s device.

### Counting

| Number | Meaning |
| --- | --- |
| Served | The message was drawn in a zone |
| Viewable | At least half of it was in view, in a visible tab, for one continuous second (the MRC’s rule) |
| Clicks | The first click, middle click or keyboard press on its link |
| Filtered | What the server refused, by reason |

- **Each showing counts once.** Its signed token is good for one served, one seen and one click. Served must arrive within five minutes, the others within 24 hours.
- **Refused and recorded:** a token Flight didn’t sign, an expired one, a repeat, a seen or click with no served, another site, a prefetch, and anything over the flight’s daily ceiling.
- **Stored as totals** by day, flight, zone and target, with the sponsor, creative and order as they were. No reader is identified and no cookie is set.
- **Only production counts.** Staging, previews and the inspector don’t, nor will signed-in sponsors from Release 5.
- **A guide, not billing-grade.** Every report says so.

### Reports

- **Delivery:** by sponsor, creative, zone, page and day, with a CSV for the sponsor that uses plain zone names and never shows money, tier or weight.
- **Money:** Cash, Assigned House Value and Foregone Value, never added together or across currencies, with cost per thousand and per click worked out per order.
- **Release 5 adds the report a sponsor sees:** what they booked first (term, places, share), then the results. A quiet month still reads as a delivered sponsorship.

### Previews and the inspector

- **A preview link** shows one message in its real place, whatever the dates. Its secret sits after the `#`, is stored only as a hash and is never counted.
- **The inspector** outlines every zone for a signed-in administrator, and says which flights were considered, why each was in or out, and what each one’s share is. It runs the same code readers get.

## Running it

### wp-admin

One Flight menu: Overview, Calendar, Requests, Bookings, Sponsors, Creatives, Zones, Packages, Report and Settings. Flights and Orders stay as full lists behind Bookings, for auditing. Requests joins the menu in Release 4.

- **Overview** answers three questions: what is live, what needs you, and what ends soon.
- **First run** walks through one zone, one message of your own and a look at it live on the site.
- **Problems** are listed in plain words, each with the button that fixes it.
- **The change log** keeps who changed what and when, on flights and orders. Creatives keep WordPress revisions.

### Abilities

Every action has an ability, so a program or an AI agent can do what the screens do, with the same checks, warnings and log. Today’s abilities cover zones, sponsors, creatives, flights, orders, previews, reports and status. Each release adds its own:

| Release | Abilities added |
| --- | --- |
| 1 | Create, update and switch off a zone |
| 2 | Rules in the flight abilities that exist |
| 3 | List, create and update packages; read the calendar; book, renew and hold |
| 4 | List, add, accept and decline requests |
| 5 and 6 | Invite and remove a person; approve a message or ask for a change |

They are for administrators. Any that changes something can be switched off in Settings. Names start with `freewp-flight/` and never change.

### For developers

- **Theme zones stay.** A theme registers a zone on `freewp_flight_zones`, places the zone block and gives it a style. The appendix is that contract. Releases add to it and never break it: Release 2 added the page and the device to the question.
- **Hooks for add-ons,** in Release 8: a request arrived, a booking was made, approved, started, ended or renewed, and a filter on the answer to “is this place open?”. A WooCommerce or Stripe add-on can take payment and mark an order Paid without Flight holding a card.
- **Page events:** `flight:filled`, `flight:seen` and `flight:click`, for any analytics tool.

## How it is built

| Part | How |
| --- | --- |
| Needs | WordPress 7.1, PHP 8.2 and Blockstudio 7.7.15 or later. The bundled download includes Blockstudio |
| Works with | Block themes, classic themes and page builders, from Release 1 |
| Front end | One small script, no library and no build step |
| wp-admin and workspace | WordPress’s own screens and controls, with small scripts of ours and no build step |
| Records | Private post types and one sponsor term, with values as ordinary meta. Signed-out requests get nothing |
| Totals | Flight’s own tables, one atomic statement for each count |
| Upgrades | Run once, by `wp flight deploy` or an administrator’s visit, never on a reader’s request. They only add |
| Releases | Two zips on GitHub, offered on the Plugins screen |

### New stored data

| Record | Holds |
| --- | --- |
| Zone, `flight_spot` | Name, slug, formats, where it is placed and on which content |
| Package, `flight_package` | The fields in the Packages table |
| Request, `flight_request` | What the form asked for, its state and the booking it became |
| Flight, new fields | Its rules: where it runs, where not, devices, days and hours |
| Order, new fields | Its package, the places it takes and a hold date |
| User, new fields | The sponsors they belong to, and which they manage |

Names already stored never change: `flight_brand`, `flight_creative`, `flight_placement`, `flight_order`, the totals tables, meta keys, zone slugs and ability names.

### Privacy

- **Readers:** nothing personal is collected and nothing is stored on their device.
- **People who ask or sign in:** Flight keeps the name and email they gave. WordPress’s export and erase tools cover both, and a declined request is deleted after 90 days unless you change that.
- **Removing Flight** deletes its data only if you chose that in Settings.

### Standards

- **Code:** WordPress VIP’s platform rules with Human Made’s structure. No file writes, no remote requests on the front end, hooks only in `bootstrap()`, named callbacks, logic in pure tested functions.
- **Checks:** PHPCS with warnings failing, PHPStan at its strictest with no baseline, unit tests, and browser tests against a fresh WordPress with both zips.
- **Access:** every new screen meets WCAG 2.2 AA and works by keyboard.
- **Languages:** every word can be translated.

## Rules this changes

Five earlier decisions change with this spec. Each is needed for the release beside it.

| Until now | From now on | Release |
| --- | --- | --- |
| Only the theme decides where zones go | You can also create and place zones in wp-admin | 1 |
| The question a page asks says nothing about the reader | It also says phone, tablet or desktop | 2 |
| Flight keeps no contact details | It keeps the name and email of someone who sends a request or signs in | 4 and 5 |
| Flight sends no email | It sends the few listed under Email | 4 to 6 |
| Sponsor sign-in waits for the first paying sponsor | It is part of the plugin, because it is part of what the plugin offers | 5 |

## Releases

Each release is useful alone and changes nothing for a site that doesn’t use it. freewp.com’s zones, bookings and totals carry on untouched through all of them.

| # | Release | Done when |
| --- | --- | --- |
| 1 | **Zones without code:** create, place, plain style, block, shortcode, first run | Someone with a stock WordPress theme sees their own message live in ten minutes, with no code |
| 2 | **Aiming:** pages, exceptions, device, days and hours | One flight covers three categories but not one post, on phones, on weekdays, and the inspector explains each |
| 3 | **Packages and bookings:** packages, calendar, one-screen booking, hold, renew | A four-place monthly package is booked in under two minutes, and renewed in one step plus the dates |
| 4 | **Sponsor page and requests** | A stranger asks for a package, and accepting it makes a complete draft booking |
| 5 | **Workspace, part one:** your view, sponsor sign-in, results | A sponsor signs in from their phone and sees only their own sponsorships and results |
| 6 | **Workspace, part two:** send, approve, ask to renew | A message goes from sponsor to live with one approval and no wp-admin |
| 7 | **More to sell:** logo format, several places in a zone, newsletter zones | A “Supported by” row and a newsletter spot are booked like anything else |
| 8 | **Add-ons and reach:** hooks, one example add-on, a WordPress.org listing if its rules allow the bundled Blockstudio | An outside plugin marks an order Paid without touching Flight’s code |

Releases 1 to 4 make Flight a complete way to sell. Releases 5 and 6 make it one a sponsor enjoys using.

### Newsletter zones

An email can’t run a script, so a newsletter zone is an image address and a link address with a shared key for the issue. The server decides once for each issue, draws the message as an image, and forwards the click. The sponsor’s words and link also go in as text. Image loads are reported apart from views, because Gmail and Apple Mail load images on their own. The key names the issue, never the reader.

### What must be proven

| To prove | Release | If it fails |
| --- | --- | --- |
| A zone inserted into an article or a post list keeps valid HTML in block themes, classic themes and two page builders | 1 | That way of placing is left out for that kind of site |
| Flight’s plain style looks right in the last three default WordPress themes | 1 | Fix before release |
| Looking up a page’s terms for each decision adds under 10 ms. Measured on a test site with nothing cached: 1.2 ms typical, 2.4 ms at the 95th percentile | 2 | They are stored with the candidate list |
| Two people booking the last place at once leaves one warned. Tested with two at the same moment: both bookings are kept, and both are warned | 3 | Fix before release |
| The request form holds up against a day of bot traffic | 4 | A hook lets a site add its own challenge |
| A sponsor can’t reach another sponsor’s records by any address, ability or REST route | 5 | No fallback; fix |
| Sign-in email arrives within a minute on ordinary hosting | 5 | The Send a test button says so, and names what to set up |
| An unapproved image can’t be found through the site | 6 | Uploads wait outside the media library until approved |

### Later, if someone needs it

Even pacing toward a goal, keeping two competitors off one page, booking every zone on a page at once, time in view, and one Flight for several sites.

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

A theme’s override reads what to print from `freewp_flight_zone( slug, target )`, which returns the zone’s slug, target, decision address, label, landmark and formats for the page, or nothing when the zone isn’t registered or Flight can’t run; the override then prints nothing. A zone registered as a landmark prints as shown; any other zone prints as a plain div with no label. A zone prints one such template for each format it accepts, and, when its formats include custom, a plain frame with a creative slot (data-flight-slot) for custom creatives. The zone is not hidden in the page: its style reserves its room, and a style rule hides it where scripts are off. Flight fills a zone in place, hides it only when nothing can be shown, watches for zones added later, and announces what happened as page events the theme can listen to: `flight:filled`, `flight:seen` and `flight:click`, each naming the sponsor’s slug, the zone and the flight.

### 3. The decision (Flight’s script asks, Flight answers)

The script posts to the zone’s source address:

```json
{
  "params": {
    "zones": [
      { "zone": "category-header", "target": "142" },
      { "zone": "category-list", "target": "142", "token": "415.390.category-list.142.1798779650.9f2c….a41d…" }
    ],
    "shown": [], "page": "term:142", "device": "phone"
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

- **In the question,** `target` is a term’s number or `"any"`. `token` is what a zone already shows, when it is asked about again. `shown` holds the tokens of what the page’s other zones show, up to 60. The page is what Flight printed in the page’s head, and the device is phone, tablet or desktop. Either can be missing; then no flight with a rule about it shows.
- **In the answer,** the zones are in the order asked. `{"keep": true}` leaves a zone as it is, `{"keep": false}` alone closes it, and `{"keep": false}` with a flight fills it. `count` is the counting switch: when it is false the script fills zones and sends nothing. `again` is how many seconds to leave what is shown before asking again, 300 at most. `{"ok": false}` closes the zones.
- **Zones are never retargeted in place:** when a pill is picked the list prints new zones carrying the new target, and Flight fills them as it does any zone that arrives later. Each page event carries the flight’s number, the zone, the target and the sponsor’s slug.
- **An image ad** also carries its images under `images`: for img and icon, the address (the library’s large size for the main image, medium for the icon), width, height and alternative text. A custom creative carries its prepared HTML under `html`, in place of `fields`.
- **A counting message** is `{"params": {"token": "…", "k": ["served"]}}` and nothing else. It is trusted only as far as the server checks listed under Counting.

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
