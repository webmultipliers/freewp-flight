# Running Flight day to day

How to do the common jobs in wp-admin, and what each field really does. The
why behind every rule is in the [spec](spec.md). Apart from adding sponsors
and changing Settings, everything here can also be done by a program, over
the [abilities](abilities.md).

Before the first booking, your site needs at least one [zone](zones.md), and
each zone needs [House cover](#house-cover). On a new site, the Overview's
"Get started" tab makes both.

A flight or a creative that is live, or that already has counts, says so on
its edit screen. A new message is a new creative, and a new place or order is
a new flight, so each keeps its own numbers.

Problems never stop a save. Flight saves what you enter and lists what is
wrong as a warning: on the record's own edit screen after saving, in the
Problems column of its list, and on the Overview's Problems tab. Check the
Problems tab after any booking.

## Package what you sell

Flight, Packages: write down each thing you sell once, and book it as often
as you like.

- **Runs for** is the usual term, such as one month. "Starts on the 1st" lets
  the calendar and the booking screen offer the 1st of the month. You can
  always book other days.
- **Zones** and **Only on these pages** say where a sponsor's message goes.
- **Places** is how many sponsors share the package at once. One is the only
  sponsor. Four is a quarter each when all four are sold, and more while they
  aren't.
- **Price** may be empty, which reads "Ask".
- **Tier** is Exclusive or Paid. An Exclusive package with more than one place
  is listed as a problem, because its sponsors would share it.

Changing a package never changes a booking already made from it. A package
that has been booked can't be deleted; switch it off instead, and it takes no
new bookings.

## See what is open

Flight, Calendar shows your packages down the side and months across. Each
cell says how many places are taken and by whom.

- **Booked** is a published order that is Authorized, Paused or Completed.
- **Held** is a booking that is still a draft. Give it a "Hold until" day and
  its places open again by themselves after that day. Without one it is held
  until you publish or cancel it.
- **Overbooked** means more places are taken than the package has. It is a
  warning, never a block, and every booking it touches says so. It is counted
  on the days that really overlap, so two half months in one place are fine.

Only bookings made from a package are on the calendar.

## Book a sponsor

Flight, Bookings, New booking, or Book in an open cell of the calendar:

1. Choose the sponsor, or type a new one's name.
2. Choose the package and the first day. The last day follows from the
   package unless you enter one. The screen says at once how many places are
   taken on those days.
3. Leave the price empty to use the package's, or enter what you agreed.
4. Write a text ad, choose a creative the sponsor has, or leave the message
   for later.
5. **Book it.** This makes a draft order and a draft flight for each zone.
   Nothing shows yet.
6. **Publish everything** on the booking authorizes its order and publishes
   its flights and messages. Flight lists what is still missing first.

A booking isn't a record of its own. It is an order with its flights and
messages on one screen, and All orders and All flights beside the title open
the full lists.

On the booking you can also:

- **Add a message.** Beside the one there, the two take turns and share the
  sponsor's place: a sponsor with two messages shows no more often than a
  sponsor with one. In place of another, the new message takes over its
  flight and dates.
- **Change the dates.** The order and its flights move together.
- **Pause, resume, end or cancel** it. Ending and cancelling ask for a
  reason, which is kept in the order's status log.
- **Renew.** Enter the first day of the new term. Flight copies the sponsor,
  the places, the messages and the price into a new draft booking. Messages
  that were never published are left out.

### Without a package

You can still build an order and its flights by hand:

1. **Sponsor.** Flight, Sponsors: add the sponsor once, with its website.
   Its slug locks at the first counted impression; its name can always change.
2. **Order.** Flight, Bookings, All orders: one order per agreement, filed under that
   sponsor. Choose the kind (Paid, or Comp for barter), the amount in the
   currency's smallest unit (75000 is 750.00), the term (first and last day,
   both included) and the status Authorized. Give a reason for the status
   change; it goes into the order's status log. Publish it.
3. **Creative.** Flight, Creatives: the message, in the format the zone
   takes (text, image or custom). Send the sponsor its preview link from the
   editor's panel before it goes live.
4. **Flight.** Flight, Bookings, All flights: choose the creative, the order, the zone, the
   dates, the tier and the weight, and where it runs if that isn't everywhere
   ([Aim a flight](#aim-a-flight)). A zone that asks for a category also has a
   target: Any, or that category. Publish it.

A Paid or Exclusive flight shows only while its order is published,
Authorized, of kind Paid or Comp, for the same sponsor, and today is inside
both the flight's dates and the order's term. Its creative must be complete,
filed under exactly one sponsor and in a format the zone has a style for.
When one of those fails the flight is never called Live: its state is "Can't
run", or stays Draft or Scheduled before its first day, and its problems say
which one failed.

## Aim a flight

A flight runs everywhere its zone is, unless its Schedule panel says otherwise
under "Where it runs". Each of these is optional, and they all have to fit:

- **Show it on:** any number of pages, posts, categories, tags, whole post
  types, their lists, the home page or search results. A category or tag means
  its own page, every post in it, and those in the categories under it.
- **But not on:** the same choices, left out. This always wins.
- **Devices:** phone (a window under 768 pixels wide), tablet (up to 1024) or
  desktop. None ticked is every device.
- **Days and hours:** in the site's time zone. A "To" earlier than "From" is
  on the next day, and those hours belong to the day they start on.

Within a tier, a flight aimed at the page comes before one that runs anywhere.
Limiting the device or the hours doesn't change who comes first. So a Paid
flight on one post takes that post from the Paid flights that run anywhere.

To see why a flight is or isn't on a page, open the page with the inspector
(the admin bar's Flight inspector). It names the rule that keeps a flight out,
and tries another device, day or hour.

## Book Exclusive

Exclusive means the flight wins its zone and target over every Paid and
House flight. It covers one zone and one target, never the whole site: an
Exclusive on the category page header for Hosting says nothing about any
other category or zone.

- Before booking, open Flight, Zones and the zone: its months name any
  Exclusive already booked, page by page.
- In the flight's Schedule panel, choosing Exclusive with a zone, target and
  dates that another published Exclusive flight already has shows a warning
  at once, before saving.
- Two Exclusive flights for the same zone, target and days are a warning,
  not a block. While both are live they take turns by weight, so neither
  sponsor gets what Exclusive promised. Move one's dates or target. Two whose
  pages, devices, days or hours never meet are fine.
- An Exclusive flight also keeps every Paid flight for its zone and target
  from showing on the days they share, and one on Any does so for every page
  of the zone. Both flights list that as a problem, so you can tell the Paid
  sponsor or move one.

## Paid flights sharing a zone

Paid flights for the same zone and target share it by weight: two flights at
weight 1 take turns evenly, and a flight at weight 3 next to one at weight 1
shows three times as often. The flights of one package booking count as one
in that draw, with the weight of the heaviest, and then take turns inside it. The Zones screen counts how many Paid and
Exclusive flights are booked per zone each month, and per page under
"Booked by page".

## House cover

A House flight is your site's own message, such as an invitation to sponsor. Give every zone one House flight on
target Any with no rules and no end date: it shows whenever nothing Paid or Exclusive is
live, so the zone never closes empty. The Overview lists every zone without
one; a House flight that can't show doesn't count. A House flight needs no order; link it to a House order only to put a
value on that inventory for the sell-through report.

## Make-goods

When a flight under-delivered or ran late, give the sponsor more time rather
than a new order, so every number stays on the same order:

1. Set the order back to Authorized if it was Completed, with the reason
   ("Make-good: two days down").
2. Extend the order's term.
3. Extend the flight's end date to match.

The flight shows only on days inside both, so changing just one of them does
nothing.

## Ending, pausing and renewing

- **Pause** an order to stop all of its flights at once. A page already open
  takes them down within five minutes. Authorize it again to restart them.
- **The term ends** by itself: the order's flights stop after its last day.
  The Overview's Coming up tab lists Authorized orders whose term ends in the
  next 14 days, each with a Renew button, so you can renew, extend or close
  them in time. After the
  end, mark the order Completed.
- **Payment never stops delivery.** Unpaid and Overdue are records for you.
  An Authorized order marked Overdue is listed as a problem so it isn't
  forgotten; pause the order if its flights should stop.

## What the fields do

| Field | What it does today |
| --- | --- |
| Tier | Exclusive wins over Paid, Paid over House |
| Weight | The flight's share among live flights of the same tier, zone and target. Flights of one package booking share one |
| Package, Places and Held until (on an order) | What the booking takes on the calendar, and until when a draft keeps it |
| Dates | First and last day the flight may show, in the site's time zone. Inside its order's term only |
| Show it on, But not on, Devices, Days, From and To | Where and when it runs within its zone and dates. See [Aim a flight](#aim-a-flight) |
| Frequency cap | Stored, not enforced. A reader sees the same creative at most once per page when another can fill the zone; limits across pages would need storage on the reader's device, which Flight never uses |
| Goal | Served impressions to deliver. Once the flight has served that many, it stops showing at once, and is listed as a problem until you raise the goal or end it. Progress shows on the Report's Orders tab. Empty means it runs to its end date, which is the safer choice for a Paid flight unless the sponsor bought a number: a script that loads your pages can use up a goal. A flight that serves half its goal in one day is listed as a problem |
| Payment state | A record for you. Never changes what shows |

## Counting

Counting runs only on a production site with the counting switch on (Flight,
Settings). The status line says how many impressions, viewable impressions,
clicks and refused messages were counted today. When refused messages pass
half of the impressions served on a day with at least 100 of them, the
status line and the Overview warn: something may be flooding the counting
address, or a page may be broken. The Report's Filtered table gives the
reason for each.

Each time a creative is drawn in a zone is one showing, and it counts at
most once as served, once as viewable and once as clicked. The same flight in
two zones on a page is two showings. Before 0.24.0 that was one, so numbers
from before and after that day don't compare exactly; the Report marks it.

Without a persistent object cache there is no limit on how many messages one
sender may post. The status line and the Report say so.
