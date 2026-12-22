# Zones in your theme

Zones can be made in wp-admin with no code: see [Zones](zones.md). A theme, or
a small plugin of your own, registers its own when a zone belongs to the
design: at an exact spot in a template, aimed at the page's category, or with
your site's look. A theme's zones can't be moved from wp-admin.

## 1. Register the zone

On the `freewp_flight_zones` action:

```php
add_action( 'freewp_flight_zones', 'mytheme_flight_zones' );

function mytheme_flight_zones(): void {
	freewp_flight_register_zone( 'sidebar', [
		'label'    => __( 'Sidebar', 'mytheme' ),
		'target'   => 'taxonomy:category',
		'formats'  => [ 'text', 'image' ],
		'landmark' => true,
		'size'     => 'fills the sidebar',
	] );
}
```

| Argument | Meaning |
| --- | --- |
| The slug (`sidebar`) | The zone's permanent name: flights and totals are stored against it, so never change it. Lowercase letters, numbers and dashes, starting with a letter, 40 characters at most |
| `label` | Its name in wp-admin, in reports and in the CSV a sponsor gets. Required |
| `target` | What a flight in this zone may aim at: `taxonomy:<name>`, such as `taxonomy:category`, or `none`. Required |
| `formats` | The formats your style can show: `text`, `image`, `custom`. At least one |
| `landmark` | `true` prints a labelled landmark for screen readers. Use `false` inside lists, where many would repeat one name |
| `size` | A plain description of its room, shown in wp-admin |

## 2. Place the zone

In a block template:

```html
<!-- wp:freewp-flight/zone {"blockstudio":{"attributes":{"zone":"sidebar"}}} /-->
```

In a PHP template:

```php
<?php
if ( function_exists( 'freewp_flight_print_zone' ) ) {
	freewp_flight_print_zone( 'sidebar' );
}
?>
```

The page needs a real `<head>` with `wp_head()`, so the zone's style and
script load.

The block prints an empty zone, the same for every visitor, and Flight's
script fills it. On a term's page a zone asks for flights aimed at that term,
and everywhere else for flights aimed at Any. The block's `target` attribute
overrides that with a term's ID or `any`.

A zone closes when nothing can show in it. Give each one a House flight, your
own message with no end date, so it never does:
[Running Flight](operating.md#house-cover).

With Flight switched off, or a zone that isn't registered, the block prints
nothing and the page works as before.

## 3. Give it your look

Flight ships a plain style. There are two ways to change it.

**With CSS.** Style the plain markup: `.flight-zone`, `.flight-zone__label`,
`.flight-zone__image`, `.flight-zone__words` and the others in
[`blocks/zone/style.css`](../blocks/zone/style.css). Reserve the zone's room
with a `min-height` at each width, so the page doesn't move when it fills.

**With your own markup.** In a theme that has a Blockstudio folder, override
the block. `blockstudio/flight-zone/block.json`:

```json
{
	"$schema": "https://blockstudio.dev/schema/block",
	"name": "freewp-flight/zone",
	"blockstudio": { "override": true }
}
```

Beside it, `index.php` prints the zone and `style.css` styles it. Start from
Flight's own [`blocks/zone/index.php`](../blocks/zone/index.php), and see
[freewp-theme's](https://github.com/webmultipliers/freewp-theme/tree/main/blockstudio/flight-zone)
for a full example. What to keep:

- **Read what to print from `freewp_flight_zone( $slug, $target )`.** It
  returns `slug`, `target`, `source`, `label`, `landmark` and `formats`, or
  null: then print nothing.
- **The zone's three attributes:** `data-flight-zone`, `data-flight-target`
  and `data-flight-source`.
- **One `<template data-flight-format="...">` for each format** the zone
  takes. The script fills the elements marked `data-flight`: `sponsored`,
  `desc` and `ctatext` for a text ad; those and `title`, `img` and `icon` for
  an image ad. A custom creative goes into one element marked
  `data-flight-slot`.
- **The label, never typed:** print `label` from above, or
  `freewp_flight_label()`. Its wording is set in Flight's settings.

These hooks are the whole contract between a theme and Flight. The
[spec's appendix](spec.md#appendix-the-contract-between-flight-and-the-theme)
gives it in full.

This look is used for every zone, the ones made in wp-admin too. Flight wraps
those it places itself in `<div class="flight-spot">`, with room above and
below.

## Aiming

A theme does nothing for flights to be aimed at pages. Flight prints which page
it is from `wp_head`, so the theme must call `wp_head()`, as every theme does.
A zone's own target counts too: a list filtered to a category without loading a
new page is about that category once its zones carry the target.

## Lists that load more

Flight fills zones that arrive after the page has loaded. The first response
must already hold one zone, so that the script and style are on the page. A
zone is never pointed at another target in place: print a new one.

## Events

The script announces what happens on the zone. The events bubble, so one
listener on `document` hears them all:

| Event | When |
| --- | --- |
| `flight:filled` | A creative was drawn |
| `flight:seen` | At least half of it was in view for one second |
| `flight:click` | A link in it was clicked |

`event.detail` holds `flight`, `zone`, `target` and `sponsor` (the sponsor's
slug). Send them to your analytics if you like:

```js
document.addEventListener( 'flight:click', ( event ) => {
	myAnalytics.track( `Sponsor: ${ event.detail.sponsor } ${ event.detail.zone }` );
} );
```

Flight itself sends nothing anywhere but your own site.

## Checklist

- [ ] Every zone is registered, with a slug you will never change
- [ ] `target` names the taxonomy your term pages use, or `none`
- [ ] `formats` lists only what your style can show
- [ ] A zone is never one of a list's own rows, and never looks like one
- [ ] Its room is reserved in CSS at each width
- [ ] Every zone has a House flight
- [ ] With Flight switched off, every page still renders
