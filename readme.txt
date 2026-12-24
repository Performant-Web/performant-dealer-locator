=== Performant Dealer Locator ===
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

== External services ==

This plugin contacts OpenStreetMap services only when a visitor or the site owner asks, and the site owner can change both addresses in the settings.

= OpenStreetMap map tiles (tile.openstreetmap.org) =
Draws the map. The visitor's browser asks for map tiles after the visitor chooses "Show map" (or on page load if the owner chose to show the map with the page). The request carries the tile position and the visitor's IP address. [Tile usage policy](https://operations.osmfoundation.org/policies/tiles/), [copyright](https://www.openstreetmap.org/copyright) (www.openstreetmap.org).

= Nominatim geocoder (nominatim.openstreetmap.org) =
Turns an address into a location. The address is sent when the owner clicks "Look up" on a dealer, or when a visitor searches by address (if the owner turned that on). [Usage policy](https://operations.osmfoundation.org/policies/nominatim/), [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).

== Changelog ==

= 0.1.0 =
* New: CSV import runs in batches (matching by key, then name and postcode), with a dry run first.
* New: CSV export in batches, with every dealer and private field, guarded against formulas, downloaded through an administrator-only route.
* New: a daily clean-up deletes import and export files older than 24 hours and geocode cache rows older than 90 days.
* New: the Import and export tab on the Dealer Locator screen: upload, column mapping, dry-run report, import with progress and Cancel, and export with a download link.
* In development.
* New: the Dealer Locator block and the `[performant_dealer_locator]` shortcode, with a no-JavaScript dealer list.
