# Zones

A zone is a named place on your site where one sponsored message shows at a
time. Make one under Flight > Zones: no code, and any theme.

A theme can register zones too, and give them its own look. Those are in the
same list, marked "Set by your theme": see [Zones in your theme](themes.md).

## Make one

1. Open **Flight > Zones > New zone**. On a new site, the Overview's "Get
   started" tab does this and your first message in three steps.
2. **Name it.** Sponsors see the name in their report. Its slug is made from
   this first name and never changes, because flights and counts are stored
   against it.
3. **Choose where it goes** and on which pages.
4. **Choose what it can show:** text ads, image ads, custom creatives.
5. **Open "Show me where."** It takes you to a real page at the zone.
6. **Give it a House flight,** your own message with no end date, so it never
   closes empty: [House cover](operating.md#house-cover).

If a page cache keeps your pages, clear it once after you make, move or switch
off a zone.

## Where a zone can go

| Place | What it does |
| --- | --- |
| After a paragraph | After the paragraph with the number you give. Empty paragraphs, and ones inside a quote or a list, aren't counted |
| Before a heading | Before the heading with that number |
| In the middle | Between the two blocks nearest half of the words, never straight after a heading |
| Before or after an article's content | At its very start or end |
| In a list of posts | After every so many posts on the blog page, archives or search results |
| Under the header, above the footer | Once a page, outside the article |
| Where I put it | With the block "Zone: (its name)" in the editor, the Site Editor or a widget area; with `[freewp_flight_zone zone="its-slug"]`; or in a template with `<?php freewp_flight_print_zone( 'its-slug' ); ?>` |

- **A zone goes only between whole blocks,** never inside a list, a table, a
  quote or a gallery.
- **An article too short for its place doesn't get the zone.** You can also
  skip articles under a number of words.
- **Limit it by category:** only some, or every one except some. A category
  covers the ones under it.
- **Keep zones off one post** with the "Sponsored zones" switch in the editor's
  sidebar. A zone you placed yourself still shows there.

## Switch one off

Off takes the zone off every page and keeps its flights and counts. A zone
with neither can be deleted; one with either can't, so reports stay whole.

## When a zone doesn't show

| What you see | Why |
| --- | --- |
| "Show me where" says it isn't on the page | The page is cached: clear the cache |
| Nothing, and the inspector says closed | No flight can show in it now. The inspector says why for each one |
| No "Show me where" button | No published page has that place yet, the zone is off, or something is missing: the screen says what |
| Not inside a page made with Elementor, Beaver Builder or a similar tool | The whole page is one block to Flight. Use before or after the content, or put the shortcode in the builder |
| Not under the header or above the footer | The theme prints no `<header>` or `<footer>` element, or never calls `wp_body_open()`. Place it by hand |
