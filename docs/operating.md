# Running Flight day to day

How to do the common jobs in wp-admin, and what each field really does. The
why behind every rule is in the [spec](spec.md). Apart from adding sponsors
and changing Settings, everything here can also be done by a program, over
the [abilities](abilities.md).

Before the first booking, your theme needs at least one
[zone](themes.md), and each zone needs [House cover](#house-cover).

A flight or a creative that is live, or that already has counts, says so on
its edit screen. A new message is a new creative, and a new place or order is
a new flight, so each keeps its own numbers.

Problems never stop a save. Flight saves what you enter and lists what is
wrong as a warning: on the record's own edit screen after saving, in the
Problems column of its list, and on the Overview's Problems tab. Check the
Problems tab after any booking.

## Check availability first

Flight, Zones, Check availability: enter the zone, the page (Any, or one
category), the dates, the tier and the weight you have in mind. Nothing is
saved or booked. You get:

- **Its share** of what shows there over those dates, and which sponsors it
  shares with. A sponsorship is a share of a place for a term, so this is the
  answer, and it needs no traffic: a new site can sell half a zone.
- **What stands in the way,** such as an Exclusive already booked there.
- **Who is booked** on those days, with each one's share now and with the new
  flight, so you know whose falls. Drafts, and flights their order holds
  back, are listed apart: they are not booked.

Under the share, a zone with enough history also shows an estimate of the
viewable impressions. It comes from a typical day, the middle one of the last
28, so a single busy day doesn't raise it. It is not a promise, so don't write
it into an agreement as a guarantee. With fewer than 7 counted days there is
no estimate, and the rest of the answer stands.

Readers who find a zone empty are counted from 0.31.0 on; before that, a day
when nothing showed is left out. The page names other sponsors, so keep it to
yourself.

## Book a sponsor

None of this needs traffic. An order records the agreement and its term, and a
flight its place and weight; a goal of impressions is optional.

1. **Sponsor.** Flight, Sponsors: add the sponsor once, with its website.
   Its slug locks at the first counted impression; its name can always change.
2. **Order.** Flight, Orders: one order per agreement, filed under that
   sponsor. Choose the kind (Paid, or Comp for barter), the amount in the
   currency's smallest unit (75000 is 750.00), the term (first and last day,
   both included) and the status Authorized. Give a reason for the status
   change; it goes into the order's status log. Publish it.
3. **Creative.** Flight, Creatives: the message, in the format the zone
   takes (text, image or custom). Send the sponsor its preview link from the
   editor's panel before it goes live.
4. **Flight.** Flight, Flights: choose the creative, the order, the zone, the
   target (Any, or one category), the dates, the tier and the weight.
   Publish it.

A Paid or Exclusive flight shows only while its order is published,
Authorized, of kind Paid or Comp, for the same sponsor, and today is inside
both the flight's dates and the order's term. Its creative must be complete,
filed under exactly one sponsor and in a format the zone has a style for.
When one of those fails the flight is never called Live: its state is "Can't
run", or stays Draft or Scheduled before its first day, and its problems say
which one failed.

## Book Exclusive

Exclusive means the flight wins its zone and target over every Paid and
House flight. It covers one zone and one target, never the whole site: an
Exclusive on the category page header for Hosting says nothing about any
other category or zone.

- Before booking, open Flight, Zones: "Booked by page" names any Exclusive
  already booked for each zone and page in the coming months.
- In the flight's Schedule panel, choosing Exclusive with a zone, target and
  dates that another published Exclusive flight already has shows a warning
  at once, before saving.
- Two Exclusive flights for the same zone, target and days are a warning,
  not a block. While both are live they take turns by weight, so neither
  sponsor gets what Exclusive promised. Move one's dates or target.
- An Exclusive flight also keeps every Paid flight for its zone and target
  from showing on the days they share, and one on Any does so for every page
  of the zone. Both flights list that as a problem, so you can tell the Paid
  sponsor or move one.

## Paid flights sharing a zone

Paid flights for the same zone and target share it by weight: two flights at
weight 1 take turns evenly, and a flight at weight 3 next to one at weight 1
shows three times as often. The Zones screen counts how many Paid and
Exclusive flights are booked per zone each month, and per page under
"Booked by page".

## House cover

A House flight is your site's own message, such as an invitation to sponsor. Give every zone one House flight on
target Any with no end date: it shows whenever nothing Paid or Exclusive is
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
  next 14 days, so you can renew, extend or close them in time. After the
  end, mark the order Completed.
- **Payment never stops delivery.** Unpaid and Overdue are records for you.
  An Authorized order marked Overdue is listed as a problem so it isn't
  forgotten; pause the order if its flights should stop.

## What the fields do

| Field | What it does today |
| --- | --- |
| Tier | Exclusive wins over Paid, Paid over House |
| Weight | The flight's share among live flights of the same tier, zone and target |
| Dates | First and last day the flight may show, in the site's time zone. Inside its order's term only |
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
