=== Performant Dealer Locator ===
Contributors: performantweb
Tags: dealer locator, store locator, where to buy, openstreetmap, csv import
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A dealer locator for manufacturers: import dealers from a CSV, and visitors find the nearest one. No Google key, no account.

== Description ==

Performant Dealer Locator is in development and not yet released.

The map uses Leaflet 1.9.4 (BSD 2-Clause), bundled with the plugin and loaded from your site. Its source: https://github.com/Leaflet/Leaflet/tree/v1.9.4

== External services ==

This plugin contacts OpenStreetMap services only when a visitor or the site owner asks. Nothing is ever sent to us. The site owner can change both addresses below in the settings.

= Requests made by the site: Nominatim geocoder (nominatim.openstreetmap.org) =
Turns an address into a location. The site itself sends the request to the geocoder's address, in three cases:

* "Find on map": one dealer's address, when the owner presses it.
* "Look up missing locations": up to 100 dealer addresses, when the owner presses it. The WP-CLI command `wp performant-dealers geocode [--limit=<n>]` sends the same dealer addresses, only when someone runs it.
* Visitor address search, only while the owner has "Let visitors search by address" on: the place name the visitor typed. The site sends it, so the geocoder sees the site's address and not the visitor's.

[Usage policy](https://operations.osmfoundation.org/policies/nominatim/), [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).

= Requests made by a browser: OpenStreetMap map tiles (tile.openstreetmap.org) =
Draws the map. A browser asks the tile address for map tiles when a visitor presses "Show map", when the owner presses "Place on map" in the dealer editor, or, with "Show the map with the page" on, when the locator scrolls into view. The tile provider sees that browser's IP address and the page it came from. [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/), [copyright](https://www.openstreetmap.org/copyright) (www.openstreetmap.org).

= Directions link (www.openstreetmap.org) =
The "Directions" link on a dealer opens openstreetmap.org only when the visitor presses it.

== Changelog ==

= 0.1.0 =
* New: with Polylang or WPML and two or more languages, a dealer page asked for in a language the dealer isn't in answers 404; its category names come from the current language, and "Find other dealers" and the Dealer Search Box go to the locator page's translation in the visitor's language when it is published.
* New: settings export and import, server side: `GET /settings/export` gives the Display settings and the custom field definitions as `performant-dealer-locator-settings.json` (never the geocoder address, "Keep data", category colours or any dealer). `POST /settings/import` checks a file with the same rules as the Display tab and lists what would change and what is ignored; with `apply` it stores the values that pass, then runs the `perfdealer_settings_imported` action. A file over 100 KB, from another plugin or from a newer version is refused. The Display tab has an "Export settings" button and an "Import settings" file choice that shows what would change before you press Apply.
* New: a marker colour (one of eight swatches from WordPress's own palette) or a Media Library image for each dealer category, on the category's add and edit screens. The public data's categories carry `color`, `text` (black or white, for contrast) and `icon`. The `perfdealer_marker_colors` filter changes the swatches. The map draws each dealer's marker with the colour or image of its first styled category, the number on top; the image loads only after "Show map" and only from your site.
* New: map clusters: with more than 50 dealers on the map, markers close together are grouped into a numbered circle you can press (or reach with the keyboard and Enter) to zoom in. Drawn by our own small `cluster.js`, which loads only then. A "Group nearby markers" setting on the Display tab turns it off; the `perfdealer_cluster_radius` filter changes the grouping distance in pixels.
* New: dealer pages, off by default (Settings > Display > Dealer pages): each published dealer gets a public page at `/dealers/<slug>/` (the address is a setting, filterable with `perfdealer_pages_base`), built only from the public fields, with no map and nothing loaded from another host. Locator results get a "View page" link, and a "Locator page" setting adds "Find other dealers". Override the markup with `performant-dealer-locator/dealer-page.php` in your theme. Deactivation removes the addresses. Dealer pages are listed in the site's sitemap.
* New: the Dealer Search Box block and the `[performant_dealer_search page="12" label="…" button="…"]` shortcode: a small form that sends the visitor to the locator's page, where the locator runs the search. The query travels in the address's fragment, so it never reaches a server; it is not stored.
* New: template overrides: put `performant-dealer-locator/result.php` in your theme or child theme to change the markup of a result, for the script and for the list without JavaScript. The `perfdealer_template_path` filter changes the file. A template that fails is skipped, and ours is used. The status header and Copy diagnostics list the files found. If a page cache or minifier strips the result `<template>` from the page, the search still lists each dealer's name, address, distance and Directions.
* New: "Any or all" of the ticked categories: a Display setting, overridable on the block and with the shortcode attribute `category_match`; with "all", a dealer must be in every ticked category.
* New: opening hours for visitors: an "Open now" / "Closed now, opens …" / "Temporarily closed" badge worked out in the visitor's browser (no request anywhere; `hours.js` loads only when a dealer has weekly hours), an "Opening hours" table in each result with special dates for the next 30 days, and the weekly table in the list for visitors without JavaScript. CSV import and export carry `timezone`, `temporarily_closed`, `hours_mon` to `hours_sun` and `hours_special`.
* New: custom field values: a "More details" section in the dealer editor, a `custom_<key>` CSV column per field (import and export), and "Label: value" in each result after the description. Link fields show the label as a link.
* New: CSV import and export carry `fax`, `show_fax` and `description`; the image is never in the CSV. The result, the map popup and the list for visitors without JavaScript show the image at the top, then "Fax: …" and the description after the phone.
* New: the map: "Show map" loads Leaflet from this site and draws tiles from the tile address with a numbered marker for each located result, popups with Directions, and a "Show on map" button on each located entry. Nothing loads before the visitor asks, unless "Show the map with the page" is on.
* New: an event log (kept 30 days, at most 1,000 lines, no dealer details) records each import's summary and a job that stopped on errors; the newest lines are in Copy diagnostics. It is kept with "Keep data", like the dealers.
* New: WP-CLI: `wp performant-dealers geocode [--limit=<n>]` looks up missing locations (1 to 100 dealers, default 100, one call every 1.5 seconds), rebuilds the public data and prints found / not found counts; exit 1 when the map service refuses or doesn't answer, 2 for a bad `--limit`.
* New: WP-CLI: `wp performant-dealers import <file> [--dry-run] [--delete-missing]`, `export <file>`, `list [--missing-location] [--format=table|json|csv]` and `rebuild`, with exit codes 0, 1 and 2.
* New: visitor address search, off until the owner switches on "Let visitors search by address": when no dealer matches a pressed search, the site looks the place up once (restricted to the listed countries), keeps the answer for 90 days, and lists dealers from that point. At most 30 lookups a minute and one every 1.5 seconds; a refusal from the map service pauses it.
* New: "Look up missing locations" on the Dealers tab, in the status header and after an import: up to 100 dealers without a location per press, one geocoder call every 1.5 seconds, with progress, Cancel and a found / not found report. "Find on map" waits while it runs.
* New: "Find on map" in the dealer editor looks the address up once with the geocoder (at most one call every 1.5 seconds) and fills in the coordinates; the status header says when the map service refuses the site.
* Changed: "Find on map" with the "Place on map" picker open moves the pin to the found point and re-centres the map on it.
* New: CSV import runs in batches (matching by key, then name and postcode), with a dry run first.
* New: CSV export in batches, with every dealer and private field, guarded against formulas, downloaded through an administrator-only route.
* New: a daily clean-up deletes import and export files older than 24 hours and geocode cache rows older than 90 days.
* New: the Import and export tab on the Dealer Locator screen: upload, column mapping, dry-run report, import with progress and Cancel, and export with a download link.
* Fix: a skipped duplicate row names the line that is used ("Line 4 of this file updates the same dealer; that later line is used.").
* In development.
* Fix: the External services section now lists each request the site or a browser makes, with its host, what is sent and when.
* New: the Dealer Locator block and the `[performant_dealer_locator]` shortcode, with a no-JavaScript dealer list.
