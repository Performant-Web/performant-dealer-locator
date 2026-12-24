# SPEC: Performant Dealer Locator

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-dealer-locator` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | business-sites |
| Last updated | 2026-12-19 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-dealer-locator.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perfdealer_` (options, hooks, table, post type, meta); REST `performant-dealers/v1`; namespace `Performant\DealerLocator`; CLI `wp performant-dealers` |

## 1. One-liner

A dealer locator for manufacturers: import dealers from a CSV, and visitors find the nearest one. No Google key, no account.

(123 characters.)

## 2. The problem and who has it

A manufacturer sells through dealers and needs a "where to buy" page. The dealer list lives in a spreadsheet that changes every month. The existing locators are built for a retailer's own shops: they are good at maps, and they charge for the one thing a manufacturer does first, which is importing the list.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Marketing person at a manufacturer | Put the dealer spreadsheet on the site and keep it current | CSV in, page live in ten minutes; next month's CSV updates it without duplicates |
| Site visitor | Find the nearest dealer and how to reach them | Type a postcode or city, or tap "Use my location"; see a short list with phone and directions |
| Agency or developer | Add it to a client site without a Google account, a consent banner or a slow page | Nothing loads from another company until the visitor asks for the map |

## 3. Evidence: the pains we fix

From 191 one- and two-star reviews of the category's top plugins, keyword-tagged, 5% from the last 24 months (factory research, 2026-12-06), and the plugin pages read on the dates in §16. This category's users are mostly content (1–2★ share 7%), so the pains are few and specific.

| # | Pain | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Importing the list costs extra. All three plugins read put CSV import in a paid add-on or the paid version | [WP Store Locator](https://wordpress.org/plugins/wp-store-locator/), [Agile Store Locator](https://wordpress.org/plugins/agile-store-locator/), [WP Go Maps](https://wordpress.org/plugins/wp-google-maps/) | CSV import, update and export are free (F2, F3) |
| P2 | "Broken Adware": promotion in the admin (38% of low-star reviews are crash, bloat or "does nothing" reports) | [review](https://wordpress.org/support/topic/broken-adware/), [review](https://wordpress.org/support/topic/super-buggy-5/) | STANDARDS N1 to N3: one submenu, no notices, no promotion; the org pain suite tests it |
| P3 | Billing and licensing complaints (37% of low-star reviews) | factory research, theme counts | No account, no card, no key of ours; nothing in the free plugin stops working (STANDARDS N6, N11) |
| P4 | A map needs a Google key, a consent tool, or both | plugin pages (§16): keys for Google Maps and Places; consent placeholders and consent-plugin integrations offered as features | No Google at all. The map loads only when the visitor asks for it, so nothing is sent to a map provider before then (Must never 1, F6) |
| P5 | Contact details shown that shouldn't be | factory research ("Never expose dealer contact details the manufacturer marked private") | Private fields are never in the public data; each public contact field has its own "show" switch (Must never 3) |

## 4. Competitors and our angle

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [WP Go Maps](https://wordpress.org/plugins/wp-google-maps/) | 200,000+ on the page read 2026-12-19; 300,000+ in the API on 2026-12-06 | 2026-11-26 (API, 12-06); "3 weeks ago" on the page | 4.8/5 (3,078: 2,843 five-star, 64, 16, 31, 124 one-star; 5% are 1–2★) | A general map builder with many engines, no Google key needed | A map plugin first: the free store locator is basic, and bulk CSV import, categories and clustering are Pro |
| [WP Store Locator](https://wordpress.org/plugins/wp-store-locator/) | 40,000+ | 2026-11-13 (API, 12-06); "2 weeks ago" on the page copy of 2026-12-19 | 4.8/5 (312: 289, 9, 3, 3, 8; 4% are 1–2★) | The closest product, and a strong one: OpenStreetMap by default with no key, radius and category search, opening hours, markers, landing pages, a consent placeholder | CSV import, the search widget and search statistics are paid add-ons |
| [Agile Store Locator](https://wordpress.org/plugins/agile-store-locator/) | 10,000+ | 2026-11-27 (API, 12-06); "2 weeks ago" on the page | 4.9/5 (59: 56, 1, 2, 0, 0; none are 1–2★) | Well liked; OpenStreetMap without a key; many map options | CSV import, radius search, category filters and lead forms are in the paid version; requires WordPress 3.3.2, no PHP version stated |

**Our angle in one sentence:** the locator for a manufacturer's dealer list: the spreadsheet goes in for free, the visitor's location never leaves their browser, and nothing loads from a map company until the visitor asks for the map.

This is a well-served category. We do not try to out-feature the leader on maps; we are the simpler, more private choice for one job.

**Parity with the closest competitor's free version** (WP Store Locator, page copy of 2026-12-19; the description only, the plugin was not installed).

| Their free version | Ours | Where |
| --- | --- | --- |
| OpenStreetMap by default, no API key | v0.1 | F6 |
| Google Maps, Mapbox, Stadia Maps as alternatives | v0.1 for any provider of standard raster map tiles, through the tile address setting; no Google Maps | F6, Must never 2 |
| Unlimited locations | v0.1 up to 5,000 dealers, raised by a filter (STANDARDS N8 asks for a cap) | F1, §9 |
| Search by address | v0.1, as an option the owner switches on, because it sends the typed place name to a geocoding service | F5 |
| Search by postcode, city, state, country, store name, current location | v0.1, with no outside service | F4 |
| Address suggestions while typing (not on OpenStreetMap) | not doing: OpenStreetMap's geocoder forbids it | — |
| Search radius, max results, category filter with AND/OR | v0.1: radius, max results, category filter (any of the ticked categories); AND later | F4 |
| Sort by distance, name, address, city and others | v0.1: distance, or name when there is no origin | F4 |
| Whole-country or state searches, nearest-store fallback, country restriction | v0.1 | F4, F5 |
| Result count | v0.1 | F4 |
| Directions links | v0.1 | F4 |
| Per-location landing pages | later | §7 |
| Address, phone, fax, email, URL, description, image, categories | v0.1 except fax, description and image | F1 |
| Structured opening hours, Open now badge, special hours, closed states | later; v0.1 has one free-text hours field | F1 |
| Custom fields manager and section editor | later | §7 |
| Draggable markers or manual coordinates | v0.1 | F1 |
| Custom, per-category, numbered markers; clusters; colours | v0.1: numbered markers matching the list; the rest later | F6 |
| Map shapes | not doing: a locator needs none | — |
| Layouts and an appearance editor | v0.1: one layout that follows the theme's fonts and colours, with CSS custom properties; no editor | F6 |
| Info windows on hover or click | v0.1 on click | F6 |
| Editable labels, keyboard and accessibility work, RTL | v0.1: every label translatable and filterable; keyboard and screen-reader use is an acceptance criterion; RTL | F4, F6 |
| Consent placeholder; consent-plugin integrations; server-side geocoding | v0.1 by design: the map is not loaded until the visitor asks, so no consent tool is needed; geocoding, when on, is server-side | F5, F6 |
| Blocks (locator, map) and four shortcodes | v0.1: one block and one shortcode | F7 |
| Setup wizard, settings import and export, admin alerts, 50+ filters, template overrides, WPML and Polylang | v0.1: the filters in §9; no wizard (the empty state is the guide); the rest later | §9 |
| *Paid add-on:* CSV import, export, update | **free** in ours | F2, F3 |
| *Paid add-on:* search widget | later | §7 |
| *Paid add-on:* search statistics | later | §7 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | Dealer Locator |
| Tags (up to 5) | dealer locator, store locator, where to buy, openstreetmap, csv import |
| Other phrases for the readme | store locator for manufacturers; where to buy map; dealer map; find a dealer; store locator without google maps |

How these were chosen: the category's plugins are named "store locator"; "dealer locator" says who it is for and was free as a slug (factory research). `openstreetmap` names a product we work with (NAMING rule 4). Volumes were not measured (METHOD.md, known limits).

## 6. Must never

On top of STANDARDS §1. Checked against §4: rule 1 changes the default the category's leader uses (its map loads with the page); the owner can switch that default, so the product is not worse.

1. **Send anything about a visitor to another company before the visitor asks.** On a page with the locator, no request goes to any other host until the visitor presses "Show map" (then map tiles load from the tile address), unless the owner has chosen "Show the map with the page". The visitor's own position from "Use my location" is used in their browser only: it is never sent to the site or anywhere else (request-log test).
2. **Need a Google key, or load anything from Google.** No Google Maps, Places, Fonts or Geocoding code path exists.
3. **Publish a private field.** The public data contains only the fields listed in F1 as public, and a phone or email only when its "show" switch is on. Private email, notes and the import key never appear in the public data, the page HTML, REST responses to logged-out users or the CSV a non-administrator could reach (whitelist test).
4. **Geocode in bulk or while typing.** Dealer addresses are looked up one per owner click, or in an owner-started run of at most 100, one request every 1.5 seconds. Visitor address search, when on, makes at most one lookup per search, never per keystroke, with results cached (OpenStreetMap's geocoding policy, §16).
5. **Do unbounded work** (STANDARDS N8). Import, export, the public data build and bulk lookups run in the job runner in batches. Dealers and the geocode cache have row caps (§9).
6. **Contact anything before the owner asks.** Activation makes no request. The only hosts the site itself ever contacts are the geocoder's (default `nominatim.openstreetmap.org`), for the three actions in §13.
7. **Change or delete dealers the import didn't name.** An import adds and updates. It removes dealers only when the owner ticks "Remove dealers that are not in this file", and then it moves them to the trash, never deletes them.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Dealers: add, edit, categories, place on a map, public and private fields | yes, up to 5,000 |
| CSV import, update by key, dry run, export | yes |
| Locator: search by postcode, city, region, country, name; "Use my location"; radius; categories; list and map | yes |
| Address search through a geocoding service | yes, when the owner switches it on |
| WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole "where to buy" job for one site, and all of it is free: no account, no card, no key of ours.

**Not doing (v1), and why:**
- **Enquiry forms and lead email.** Sending a visitor's message to a dealer is email and personal data leaving the site: it needs its own design, a log and an eraser. v0.1 shows each dealer's own public phone, email and website.
- **Per-dealer pages, opening hours with "open now", custom fields, images, a search widget, template overrides, WPML or Polylang integration, marker clusters and custom markers:** each is a parity row marked later; added from support requests.
- **Google Maps in any form** (Must never 2).
- **Routes drawn on the map:** the Directions link opens a map site instead.
- **Dealers as WooCommerce customers or users:** dealers are records, not accounts, in v0.1.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\DealerLocator`, under `src/`; front-end script under `assets/`), its empty and error states, and what it leaves out. Capability for every admin screen, route and action: `manage_options` (filter `perfdealer_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, `DealerType`, the dealer editor (F1), `Dataset` and the public data route, `Rest`, the screen's shell with its Dealers and Display tabs, the settings route and the status header's first lines (F8), the locator's list and text search (F4, F7), the dealer-locator lab (§12). Milestone 2: CSV import and export with the screen's Import and export tab (F2, F3). Each later milestone adds its own status-header lines. Milestone 3: the map (F6) and the editor's map picker. Milestone 4: the geocoder: "Find on map", bulk lookup, visitor address search (F5). Milestone 5: WP-CLI, Copy diagnostics, the multisite suite (F8).

**Words used below.** A *dealer* is a post of type `perfdealer`; only published dealers are in the public data and count toward the cap. Drafts are dealers too (matched by the import, included in the export); trashed ones are not, until restored. A dealer is *located* when it has a latitude and a longitude. *The public data* is the JSON built by `Dataset` (F1). *The origin* is the point distances are measured from (F4).

**F1 Dealers and the public data.** Code: `DealerType` (post type, taxonomy, meta), `Admin\DealerEditor`, `Dataset`, `Jobs\DatasetJob`. A dealer is a post of type `perfdealer` (not public, not queryable on the front end, no archive, `show_ui` on, `show_in_rest` off so the edit screen is the classic one with our meta box, supports the title only, no revisions; the list and edit screens are WordPress's own, reached from our screen). Categories are the taxonomy `perfdealer_category` (flat). Fields, all registered post meta except the name:

| Field | Meta key | Public | Rules |
| --- | --- | --- | --- |
| Name | the post title | yes | required: a dealer published without a name is saved as a draft, with "Enter a name" on the dealer screen |
| Address line 1, line 2 | `_perfdealer_address1`, `_perfdealer_address2` | yes | text, 200 characters |
| City | `_perfdealer_city` | yes | text, 100 |
| Region (state, province) | `_perfdealer_region` | yes | text, 100 |
| Postcode | `_perfdealer_postcode` | yes | text, 20 |
| Country | `_perfdealer_country` | yes | ISO 3166-1 two-letter code, upper case; the editor offers the names from `Countries` |
| Latitude, longitude | `_perfdealer_lat`, `_perfdealer_lng` | yes | decimal degrees, 6 places; −90 to 90 and −180 to 180; both or neither |
| How the location was set | `_perfdealer_geo` | no | `none`, `manual` (typed or pin dragged), `csv`, `lookup`, `failed` |
| Phone | `_perfdealer_phone` | when `_perfdealer_show_phone` is 1 (default 1) | text, 40 |
| Email | `_perfdealer_email` | when `_perfdealer_show_email` is 1 (default 1) | a valid address |
| Website | `_perfdealer_website` | yes | `http` or `https` URL |
| Hours | `_perfdealer_hours` | yes | plain text, 500 |
| Private email | `_perfdealer_private_email` | never | a valid address |
| Private notes | `_perfdealer_private_notes` | never | plain text, 2,000 |
| Import key | `_perfdealer_key` | never | text, 100; unique among published and draft dealers when not empty; restoring a trashed dealer whose key another dealer now has clears the restored dealer's key, with an error on the screen |

`Countries` is our own data file (`src/data/countries.php`): the ISO 3166-1 codes with their English names, translatable like any other string. It serves the editor's list, the import's validation, and the public data.

The editor is one meta box on the dealer edit screen with those fields, the two "show" boxes, and a location section: the two coordinate fields, "Find on map" (F5) and "Place on map" (F6's picker). A dealer that isn't located is saved normally; it appears in text-search results and never on the map or in distance results. When a field breaks its rule (one coordinate without the other, a coordinate out of range, an import key another dealer has), the dealer is still saved, that field keeps its earlier value, and an error on the dealer screen names the field.

`_perfdealer_geo` changes like this, and in no other way:

| Event | New value |
| --- | --- |
| A new dealer | `none` |
| Coordinates typed, or the pin dragged, in the editor | `manual` |
| "Find on map" returned a point and the dealer is saved | `lookup` |
| Coordinates cleared in the editor | `none` |
| An address field edited in the editor, coordinates untouched | unchanged, except `failed` becomes `none` |
| Import row with coordinates that differ from the dealer's | `csv` |
| Import row with coordinates equal to the dealer's | unchanged |
| Import row that clears both coordinates with `-` | `none` |
| Import row without coordinates whose address differs from the dealer's | coordinates cleared, `none` |
| Bulk lookup found the address | `lookup` |
| Bulk lookup did not find it, or the dealer has neither a city nor a postcode (no call is made) | `failed` |

"The address" sent to the geocoder is address line 1, line 2, city, region, postcode and the country's English name, joined with ", ", empty parts left out. "Find on map" on a dealer with neither a city nor a postcode makes no call and shows the "No place found" message.

`Dataset` builds the public data: one JSON object `{ "version": "<hash>", "dealers": [ … ], "categories": [ { "id", "name" } ], "countries": { "<code>": "<name in the site's language>" } }` (only the countries in use). Each dealer has `id`, `name`, and those of these keys that are public and not empty: `address1`, `address2`, `city`, `region`, `postcode`, `country` (the code), `lat`, `lng`, `phone`, `email`, `website`, `hours`, `categories` (term ids); nothing else. It is stored in the option `perfdealer_dataset` (autoload off) with its hash in `perfdealer_dataset_version`. Saving, trashing, restoring or deleting a dealer, or editing a category, starts `DatasetJob` (batches of 500 dealers), which rebuilds it; until the job finishes, the old data is served. An import and a bulk lookup switch that trigger off while they run and start one build when they finish or are cancelled. `GET /dealers` returns it to anyone, with an `ETag` of the version and `Cache-Control: public, max-age=300`; a matching `If-None-Match` gets 304. At 5,000 published dealers the "Add New" screen and the import refuse more, and publishing a draft or restoring a trashed dealer leaves it as it was, each with the cap message and the fix (the `perfdealer_max_dealers` filter).
- [ ] Given a dealer with every field filled, private ones included, and "show email" unticked, when the public data is rebuilt, then its entry has the public fields and the phone, and has no email, private email, notes, import key or `geo` value.
- [ ] Given a dealer saved with a new phone and a latitude but no longitude, then the phone is saved, both coordinates keep their earlier values, and the dealer screen shows "Enter both latitude and longitude, or neither".
- [ ] Given a dealer is trashed, when `DatasetJob` finishes, then `GET /dealers` no longer contains it and the version has changed.
- [ ] Given no change since the last request, when `GET /dealers` is sent with the current `ETag` in `If-None-Match`, then the answer is 304 with no body.
- [ ] Given 5,000 published dealers, when "Add New" is opened, then no editor is shown, only the cap message with the fix.
- [ ] Empty state (no dealers): our screen says "No dealers yet. Add one, or import your list from a CSV file." with both buttons and a link to download the template CSV.

**F2 CSV import.** Code: `Import\Parser`, `Import\Mapper`, `Import\Runner`, `Import\RowWriter` (`Jobs\ImportJob`), the Import tab of `Admin\Screen`. The owner uploads a `.csv` file (5 MB at most, UTF-8 with or without a byte-order mark; comma or semicolon, detected from the header line; quoted fields per RFC 4180). The file is kept in `wp_upload_dir()/performant-dealer-locator/` under a random name until the import finishes or 24 hours pass, then deleted.

*Columns.* Recognised headers, case and spaces ignored: `key`, `name`, `address1`, `address2`, `city`, `region`, `postcode`, `country`, `latitude`, `longitude`, `phone`, `email`, `website`, `hours`, `categories` (names separated by `|`), `show_phone`, `show_email` (`1`/`0`, `yes`/`no`), `private_email`, `private_notes`. Common synonyms map automatically (`zip`, `postal code`, `state`, `province`, `lat`, `lng`, `lon`, `url`, `company`, `dealer`, `id`); the owner can change the mapping for every column before the dry run, and unmapped columns are ignored. `name` is the only required column.

*Matching*, among published and draft dealers. A row with a `key` updates the dealer that has that key. A row with no key, or with a key no dealer has, updates the dealer that has no key, or only the key the export gave it (`d<its own post id>`, F3), and the same name and postcode (compared case-insensitively, the postcode without spaces; a row or dealer with an empty postcode never matches this way; when several match, the lowest id). Otherwise the row adds a dealer, published, with the row's key. An import never changes a dealer's status. Two rows in one file that match the same dealer: the later row wins and the earlier is reported as a duplicate.

*Dry run.* Always first, and it changes nothing: it reports how many rows would be added, updated, left unchanged and skipped, and lists the first 100 skipped rows with the line number and the reason. When the file has a `key` column it also says how many keyed dealers are not in the file, beside the "Remove dealers that are not in this file" box. Row errors: no name; a latitude or longitude that isn't a number or is out of range, or only one of the two; an email that isn't valid (the field is skipped, the row still imports, reported as a warning); a country that isn't a two-letter code, or the English or site-language name of one in `Countries`, ignoring case (warning, field skipped); more rows than the cap allows (the rows beyond it are skipped). Any other cell that breaks its field's rule (a website that isn't `http` or `https`, a `show_` value that isn't one of the four, a `-` in `name`) is a warning and that field is skipped, except that over-long text is cut to its limit with a warning. A `categories` cell replaces the dealer's categories.

*Run.* "Import" after the dry run starts `ImportJob`: batches of 200 rows or 20 seconds, progress (rows done of total), Cancel (finished rows stay). A row with coordinates sets `_perfdealer_geo` to `csv`; a row whose address changed and has no coordinates clears the old coordinates and sets `none`. Categories that don't exist are created. Empty cells leave the dealer's existing value alone; the literal cell `-` clears it. With "Remove dealers that are not in this file" ticked (off by default, and only offered when the file has a `key` column), dealers whose key is not in the file are moved to the trash at the end. The finished import shows its counts, the skipped rows, and "N dealers have no location" with the "Look up missing locations" button (F5); one summary entry goes to the event log.
- [ ] Given the template CSV with 3 rows, when it is imported, then 3 dealers exist with every mapped field, and the public data is rebuilt once.
- [ ] Given the same file imported again, then the dry run reports 3 unchanged and the run changes nothing.
- [ ] Given a file where one row has no name and one has latitude 123, then the dry run lists both with their line numbers and reasons, and the run imports the others.
- [ ] Given a row with `key` equal to an existing dealer's and a new phone, then that dealer's phone changes and no dealer is added.
- [ ] Given a semicolon-separated file with a byte-order mark and a quoted field containing a line break, then it parses to the right rows and columns.
- [ ] Given "Remove dealers that are not in this file" is ticked and the file lacks one keyed dealer, then that dealer is in the trash and dealers with no key are untouched.
- [ ] Given a 6 MB file or a file that isn't CSV, then the upload is refused with the reason and nothing is stored.
- [ ] Given Cancel mid-run, then the job stops within one batch, the finished rows stay, and the screen says how many were imported.

**F3 CSV export.** Code: `Export`, `Jobs\ExportJob`. "Export CSV" on our screen builds a file with the F2 columns for every dealer (drafts and private fields included, since only an administrator can reach it), in batches of 500, into the same uploads folder under a random name, and offers it through an authenticated download route; the file is deleted after 24 hours. Before writing, the export gives every dealer that has no import key the key `d<post id>` and saves it, so the file always matches by key. A cell that begins with `=`, `+`, `-` or `@` is prefixed with an apostrophe, unless the whole cell is a plain number (`-79.383200`); the import removes one leading apostrophe that is followed by one of those four characters. Importing an exported file changes nothing.
- [ ] Given 3 dealers, when the export finishes, then the file has a header and 3 rows, and importing it reports 3 unchanged.
- [ ] Given a logged-out request or a subscriber, then the download route answers 401 or 403, and the file's own URL in uploads is not guessable or listed (random 32-character name, `index.php` and deny rules in the folder).

**F4 The locator: list and search without any service.** Code: `Front\Locator` (markup), `assets/locator.js` (search, list), `assets/locator.css`. On a page with the block or shortcode (F7), the server prints a form (a text field labelled "Postcode, city or dealer name", a radius select, category checkboxes when categories exist, a Search button, a "Use my location" button, a "Show map" button) and an empty results region with `aria-live="polite"`. The script fetches `GET /dealers` once, when the visitor first focuses the form or presses a button, and does all searching in the browser.

*Search.* The query is trimmed and lower-cased with diacritics removed; for postcode comparison, spaces and hyphens are removed too. The first rule that matches at least one dealer decides the result:

| # | Rule | Applies when | Matched dealers | Origin |
| --- | --- | --- | --- | --- |
| 1 | Postcode | the query has a digit, two words at most, and 10 characters at most once spaces and hyphens are removed | those sharing the longest common postcode prefix with the query, 2 characters at least | the centre of the matched, located dealers |
| 2 | City | the query has 3 characters or more | city equals the query, or starts with it | the centre of the matched, located dealers |
| 3 | Region | — | region equals the query | none |
| 4 | Country | — | the country's code or its name in the public data equals the query | none |
| 5 | Name | the query has 2 characters or more | name contains the query | none |
| 6 | Address search (F5) | the owner has switched it on, and rules 1 to 5 matched no dealer | — | the point the geocoder returned |

Ticked categories, and the block's own `categories`, narrow the set of dealers **before** the rules run.

"The centre" is the mean of the latitudes and of the longitudes. With an origin, the result is every located dealer within the radius, nearest first by great-circle distance, each with its distance (kilometres or miles, the owner's setting), followed by the dealers the rule matched that are not located, by name, without a distance. When no located dealer is within the radius, the three nearest are shown under "No dealer within <radius>. The nearest are:". Without an origin (rules 3 to 5, or rules 1 and 2 when no matched dealer is located), the matched dealers are shown by name with no distance. "Use my location" asks the browser for the position and uses it as the origin; the position stays in the browser. At most 25 results are shown (setting, 10 to 100), with "Showing 25 of N".

*Each result:* name, address lines, city, region, postcode, country name, distance, phone (a `tel:` link), email (a `mailto:` link), website, hours, and "Directions" (a link to `https://www.openstreetmap.org/directions?to=<lat>,<lng>`, filterable, opened by the visitor; shown only for located dealers).

*States.*

| State | Shown |
| --- | --- |
| Before a search | the form only |
| Loading the data | "Loading dealers…" in the results region |
| The data request failed | "The dealer list could not be loaded. Try again." with a Retry button |
| Search pressed with an empty query | every dealer in the ticked categories, by name, up to the results limit |
| No rule matched, or there is an origin and no dealer is located | "No dealer found for '<query>'. Try a postcode or a city, or use your location." |
| The browser refused or has no position | "Your browser didn't share a location. Type a postcode or city instead." |
| No dealers exist | "No dealers are listed yet." and no form |
| No JavaScript | the form is replaced by the full dealer list by name, 100 at most, printed by the server |

- [ ] Given dealers in postcodes M5V 2T6, M4C 1A1 and V6B 1A1 (all located), when "m5v" is searched with a 50 km radius, then the origin is the M5V dealer, the two Toronto dealers are listed nearest first with distances, and the Vancouver dealer is not listed.
- [ ] Given the same dealers, when "Vancouver" is searched, then the Vancouver dealer is listed first with distance 0.
- [ ] Given a search whose origin has no dealer within the radius, then the three nearest are shown under the "No dealer within" line.
- [ ] Given "Use my location" with the lab's fixed position, then results are sorted from that position, and the request log shows no request carrying the position.
- [ ] Given a category is ticked, then only dealers in that category are listed, and a postcode search's origin is computed from that category's dealers only.
- [ ] Given a city search matching one located and one unlocated dealer, then the located one is listed first with its distance, and the unlocated one after it without a distance and without Directions.
- [ ] Given the query "100 King St W Toronto" with address search off, then rule 1 does not apply (more than two words), and "No dealer found" is shown unless a dealer's name contains it.
- [ ] Given each line of the states table, then that text is shown; with JavaScript off, the server-printed list is shown.
- [ ] Given keyboard-only use and a screen reader (axe-core: no serious or critical violations), then the form, the results and every link are reachable in order, and new results are announced.

**F5 The geocoder: finding a place by its address.** Code: `Geocoder` (the one class that calls out), `GeoCache`, `Rest` (`/geocode`), `Jobs\LookupJob`. One Nominatim-compatible endpoint, set in the option `perfdealer_geocoder_url` (default `https://nominatim.openstreetmap.org/search`; its own option, autoload off, 300 characters at most, because the address may hold a provider's key). Every call goes through CORE C7 with C7's retries set to 0, a 10-second timeout, `format=jsonv2&limit=1`, the query, and a User-Agent of `PerformantDealerLocator/<version> (<site host>)`; at most one call every 1.5 seconds per site (a lock): in a job or for "Find on map" a call that would be early waits for the gap to pass; in a visitor request it is refused. A result is the first item's `lat` and `lon`.

Three uses, each started by the owner (§13):
1. **"Find on map"** in the dealer editor: one call with the dealer's address joined by commas. Found: the coordinates are filled in and `_perfdealer_geo` is `lookup` when the dealer is saved; an open "Place on map" picker moves its pin to the point and re-centres on it. Not found: "No place found for this address. Check it, or use Place on map."
2. **"Look up missing locations"** on our screen and after an import: `LookupJob` takes up to 100 published dealers whose `_perfdealer_geo` is `none`, one call each, 1.5 seconds apart; found sets `lookup`, not found sets `failed` (shown in the dealer list as "Location not found"). A press with more than 100 waiting does the first 100 and says how many remain.
3. **Visitor address search**, only when the owner has switched on "Let visitors search by address" (off by default). The locator sends the query to `GET /geocode?q=`; the route answers from `GeoCache` when it can, otherwise makes one call, stores the answer (found or not) for 90 days, and returns `{ "found": true, "lat", "lng" }` or `{ "found": false }`. The script calls it once per pressed search, never while typing, and only when rules 1 to 5 of F4 matched no dealer. `countrycodes` is added when the owner has listed countries in the setting.

| Geocoder answer | "Find on map" | Bulk lookup | Visitor search |
| --- | --- | --- | --- |
| 200 with a result | coordinates filled | `lookup` | 200 `found: true`, cached |
| 200, empty list | "No place found" | `failed` | 200 `found: false`, cached |
| 403 (blocked) | "The map service refused this site. See the status header." | the job stops; rows stay `none` | 200 `found: false`, not cached; address search is paused for 24 hours |
| 429 | "The map service is busy. Try again in a minute." | the job stops; rows stay `none` | 200 `found: false`, not cached; paused for 10 minutes |
| 5xx, timeout, connection error, anything else | "The map service didn't answer." | that row stays `none`; after 3 in a row the job stops | 200 `found: false`, not cached |

The visitor route checks in this order and stops at the first that applies: the query's length (shorter than 3 or longer than 100 characters: 400); the cache (a stored answer is returned, even during a pause); a pause (200 `found: false`); 30 outside calls already made for visitor searches in the current clock minute, UTC (429; refused requests are not counted); the last outside call less than 1.5 seconds ago (429). None of the refusals makes an outside call. In every refusal or `found: false`, the locator shows the "No dealer found" state.
- [ ] Given the lab geocoder returns a point for "100 King St W, Toronto", when "Find on map" is pressed, then the coordinate fields hold that point and one request was made, with our User-Agent.
- [ ] Given 150 dealers with `geo` `none`, when "Look up missing locations" is pressed, then exactly 100 calls are made at least 1.5 seconds apart, and the screen says 50 remain.
- [ ] Given address search is off (the default), when a visitor searches, then `/geocode` answers 404 and no outside call is made.
- [ ] Given address search is on and the lab returns a point, when "100 King St W Toronto" is searched twice, then one outside call is made, the second answer comes from the cache, and results are sorted from that point.
- [ ] Given each column and line of the answer table from the lab, then the editor, the job and the route behave as that cell says.
- [ ] Given a test clock stepped 1.5 seconds at a time and 31 different uncached queries inside one clock minute, then 30 outside calls are made, the 31st gets 429 with no outside call, and the locator shows the "No dealer found" state.

**F6 The map.** Code: `assets/map.js`, the bundled Leaflet library (`assets/vendor/leaflet/`, BSD 2-Clause, loaded from the site itself), `Front\Locator`. Pressing the form's "Show map" button loads Leaflet and `map.js`, then draws the map with tiles from the setting `tile_url` (default `https://tile.openstreetmap.org/{z}/{x}/{y}.png`) and an attribution that is always visible on the map: the plain text of the setting `tile_attribution` (default "© OpenStreetMap contributors") linked to the setting `tile_attribution_url` (default `https://www.openstreetmap.org/copyright`). With the owner's setting "Show the map with the page" on (off by default), the map is drawn when the locator scrolls into view instead.

The map shows a numbered marker for each located dealer in the current results (before a search: the first 500 located dealers by name, unnumbered), fitted to their bounds. Pressing a marker opens a popup with the dealer's name, address and Directions, and highlights the list entry; once the map is drawn, each located list entry gets a "Show on map" control that centres its marker (it is not shown before, and never loads the map by itself). The map is one tab stop with Leaflet's keyboard controls; everything a marker offers is also in the list. The same map, without results, is the editor's "Place on map" picker: it appears only when the owner presses that button, shows a draggable pin, and writes the coordinates into the two fields (`_perfdealer_geo` becomes `manual` on save).
- [ ] Given the default settings, when a page with the locator is loaded and a search is run, then the request log shows no request to any host but the site, and no Leaflet file was loaded.
- [ ] Given "Show map" is pressed, then Leaflet loads from the site, tiles are requested from the tile address, the attribution is visible, and the markers match the listed dealers by number.
- [ ] Given "Show the map with the page" is on, then tiles are requested when the locator scrolls into view, without a press.
- [ ] Given the tile address is changed to the lab's tile server, then tiles come only from there.
- [ ] Given Leaflet's files fail to load, or a tile fails and none has loaded, then the list still works and the map area says "The map could not be loaded."
- [ ] Given the editor's "Place on map" and a dragged pin, then the coordinate fields change to the pin's position.

**F7 Putting it on a page.** Code: `Front\Embed`: the block `performant/dealer-locator` (server-rendered) and the shortcode `[performant_dealer_locator]`. Both take: `radius` (default from settings), `categories` (ids or slugs, to limit the locator to them), `show_map` (`button` or `page`, default from settings). Styles and scripts are enqueued only on a request that renders the block or shortcode. Two locators on one page work independently.
- [ ] Given a page without the block or shortcode, then the page has no markup, style or script of ours and +0 queries.
- [ ] Given the block with `categories` set to one category, then only its dealers can be found.
- [ ] Given the block in a block theme, in Elementor's shortcode widget and in the classic editor (shortcode), then the locator renders and searches in each.

**F8 Screen, WP-CLI, status.** Code: `Admin\Screen` (CORE C3), `Admin\ImportTab`, `Rest`, `Status`, `Cli`. Tools → Dealer Locator, one screen, rendered by the server:
- **Status header** (`Status`), the first matching line:

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the geocode cache table could not be created | "The plugin's table could not be created: <database error>" | creation succeeds (tried on each visit) |
| red | the geocoder answered 403 | "The map service refused this site's requests. Check its usage policy, or set your own geocoder address." | a geocoder call succeeds, or the address setting changes |
| amber | the last public data build failed | "The dealer list on your site may be out of date: <error>" with "Rebuild now" | a build finishes |
| amber | the cap is reached | "5,000 dealers is the limit" + fix | the count is under the cap |
| amber | published dealers that aren't located exist | "<n> dealers have no location and won't appear on the map or in distance results", with a link to the filtered list; "Look up missing locations" is offered when any of them is `none`, and for those that are `failed` the line adds "<m> addresses were not found: correct the address or place the dealer on the map" | none remain |
| green | dealers exist | "<n> dealers listed. Data last built <date>." | — |
| grey | otherwise | the F1 empty state | — |

- **Dealers tab:** counts (published, without a location, by category) and buttons: All dealers and Add dealer (WordPress's own screens for the post type), Categories, Look up missing locations.
- **Import and export tab:** F2 and F3.
- **Display tab** (the only settings; design-guidance 13): distance unit (km, default; mi); default radius (50; choices 10, 25, 50, 100, 250); results shown (25); "Show the map with the page" (off); tile address and attribution; "Let visitors search by address" (off) with the countries to limit it to; geocoder address. Under the tile and geocoder fields: one line each linking to OpenStreetMap's tile and geocoding policies, saying the default services are free, shared and not guaranteed, and that a busy site should use its own provider.
- **Foot of the screen, every tab:** "Keep data when the plugin is deleted" (off), and Copy diagnostics (CORE C8), also in Site Health → Info: dealer counts, data version and build date, the settings above with the geocoder address reduced to its host, the geocoder's last response code, cache rows. Log lines carry no dealer details and no visitor queries.

WP-CLI (a person at the shell counts as the owner):
- `wp performant-dealers import <file> [--dry-run] [--delete-missing]`: the same parser, mapping by header only, and job batches run to the end in the CLI process.
- `wp performant-dealers export <file>`.
- `wp performant-dealers list [--missing-location] [--format=table|json|csv]`; columns `id`, `key`, `name`, `city`, `region`, `postcode`, `country`, `latitude`, `longitude`, `geo`.
- `wp performant-dealers geocode [--limit=<n>]` (1 to 100, default 100): the bulk lookup.
- `wp performant-dealers rebuild`: the public data.
- Exit codes: 0 when the command finished (`import` with skipped rows included; they are printed); 1 when it stopped on an error (unreadable file, a failed build, the geocoder refusing); 2 for a value we check and refuse (`--limit` out of range, an unknown `--format`, a file that doesn't exist); WP-CLI's own argument errors exit 1 before our code runs.

- [ ] Given a subscriber or a logged-out request, then the screen and every REST route except `GET /dealers` and `GET /geocode` answer 403 or 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given `wp performant-dealers import dealers.csv --dry-run`, then nothing changes and the counts and skipped rows are printed.

## 9. Design

- **Components** (22, one job each; CORE excluded): `DealerType` (post type, taxonomy, meta registration and sanitising), `Countries` (the country list), `Admin\DealerEditor` (the meta box and list-table columns, with its private helper `Admin\DealerEditorLocation` for the rows and columns; `assets/dealer-editor.js`, the "Find on map" and "Place on map" buttons), `Dataset` (build, store, serve the public data), `Import\Parser` (CSV to rows), `Import\Mapper` (headers to fields, validation), `Import\Runner` (starts a dry run or import, the report), `Import\RowWriter` (matching, diff, writing), `Export`, `Geocoder` (the outside call and its pacing), `GeoCache` (the table), `Front\Locator` (server markup and the no-JavaScript list), `Front\Embed` (the block and the shortcode), `assets/locator.js` (data fetch, search rules, list), `assets/map.js` (map, markers, picker), `Jobs` (the job definitions on CORE C5: `DatasetJob`, `ImportJob`, `ExportJob`, `LookupJob`, and the daily `CleanupJob`), `Admin\Screen` (the three tabs), `Admin\ImportTab` (the Import and export tab's markup and starting data), `Rest` (the routes), `Status` (header, Site Health, diagnostics content), `Cli`, `Lifecycle` (activation, migrations, uninstall, privacy text).
- **CORE:** C1, C2, C3, C4, C5, C6, C7, C8, C12, C13. Built in this repo under `src/Core/` until the core package exists (C5 is `src/Core/Jobs.php`; C7 is `src/Core/Http.php`, with the named lock `src/Core/Lock.php` and the clock `src/Core/Clock.php` that the geocoder's pace uses). It is our own code; Leaflet is the one third-party library, bundled in `assets/vendor/` at a pinned version with its licence file, and loaded only when a map is shown.
- **Search runs in the browser** on the public data, so a search makes no request at all (address search apart) and the visitor's position never leaves the device. The rules of F4 live in `assets/locator.js` only; the server never ranks dealers.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Dealers | posts of type `perfdealer` with the meta of F1; terms of `perfdealer_category` | none | yes unless "Keep data" |
| Public data and its version | options `perfdealer_dataset`, `perfdealer_dataset_version` (autoload off) | empty | yes |
| Display settings: `unit`, `radius`, `results`, `map_with_page`, `tile_url` (300 bytes at most), `tile_attribution` (200 bytes), `tile_attribution_url` (300 bytes), `address_search`, `countries` (10 codes at most) | option `perfdealer_settings` (autoload on; one array) | as F8 | yes |
| Geocoder address | option `perfdealer_geocoder_url` (autoload off; masked in diagnostics) | OpenStreetMap's | yes |
| Schema version | option `perfdealer_db_version` (autoload on; CORE C12) | set on activation | yes |
| Run state (the last build's result and time, the geocoder's last code and any pause, the uncached-lookup counter) | option `perfdealer_state` (autoload off) | empty | yes |
| Geocode cache | table `{prefix}perfdealer_geocache`, cap 10,000 rows (oldest dropped); rows older than 90 days are deleted by the daily `CleanupJob` | empty | yes |
| Import and export files | `wp_upload_dir()/performant-dealer-locator/`; deleted by the daily `CleanupJob` once 24 hours old, and all of them on deactivation | none | yes, the folder too |
| The dry run's report, and a data build in progress | CORE C5 job state | none | yes |
| Job progress | CORE C5 | none | yes |
| Event log | CORE C6, 30 days, cap 1,000 | empty | yes unless "Keep data" |
| Keep data on uninstall | option `perfdealer_keep_data` (autoload off) | off | yes |

Table `{prefix}perfdealer_geocache`: `id` BIGINT UNSIGNED primary key; `query_hash` CHAR(32) unique (MD5 of the normalised query and the countries setting); `query` VARCHAR(100); `found` TINYINT(1); `lat`, `lng` DECIMAL(9,6), null; `created` DATE (UTC), indexed.

- **REST**, under `performant-dealers/v1`. Admin routes need `manage_options` and the REST nonce; errors use CORE C4's shape. The tabs are rendered by the server; routes are for actions and progress.

| Method and path | Who | Does | Refuses with |
| --- | --- | --- | --- |
| `GET /dealers` | anyone | the public data, with `ETag` | 304 when unchanged |
| `GET /geocode?q=` | anyone, only while address search is on | F5 use 3 | 404 when off; 400 bad length; 429 over the limits |
| `POST /import` (file) | admin | stores the file, returns the detected mapping | 400 with the reason |
| `POST /import/dry-run` (mapping) | admin | starts the dry run | 409 `perfdealer_busy` |
| `POST /import/run` (`delete_missing`) | admin | starts the import | 409 busy; 400 when no dry run was made for this file |
| `POST /export` | admin | starts the export | 409 busy |
| `GET /export/file` | admin | the finished file | 404 when none |
| `POST /lookup` | admin | starts the bulk lookup | 409 busy |
| `POST /geocode-dealer` (address) | admin | "Find on map": one call, returns the point or the F5 message | 409 busy when a lookup job runs |
| `POST /dataset/rebuild` | admin | starts `DatasetJob` | — |
| `POST /jobs/cancel` | admin | stops the running import, export or lookup | 200 even when none runs |
| `GET /status` | admin | job progress, the status header, and the last dry run's or import's report (counts, skipped rows, dealers not in the file) | — |
| `POST /settings` | admin | the Display tab and "Keep data" | 400 with the field |

One import, export or lookup runs at a time (`perfdealer_busy`); `DatasetJob` may run beside them and restarts itself when dealers changed during a build.

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perfdealer_capability`; `perfdealer_max_dealers`; `perfdealer_public_fields( array $fields, int $dealer_id )` (may remove public fields, never add private ones: the result is intersected with the public list); `perfdealer_directions_url( string $url, array $dealer )`; `perfdealer_labels( array $labels )` (every front-end string). Action: `perfdealer_dataset_built( string $version, int $count )`.
- **Admin UI.** One submenu, Tools → Dealer Locator (STANDARDS N2); the post type has no menu of its own. No dashboard widget, no admin-bar item, no notice outside our screen and the dealer screens.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/DealerType.php`, `src/Countries.php`, `src/Admin/DealerEditor.php`, `src/Admin/DealerEditorLocation.php` | F1, F2, F5 (Find on map), F6 (picker) | administrator |
| `src/Dataset.php` | F1, F4 | administrator, logged-out visitor |
| `src/Import/*` | F2 | administrator |
| `src/Export.php` | F3 | administrator, subscriber (refused) |
| `src/Geocoder.php`, `src/GeoCache.php` | F5 | administrator, logged-out visitor |
| `src/Front/*`, `assets/locator.js`, `assets/locator.css` | F4, F6, F7 | logged-out visitor |
| `assets/map.js`, `assets/vendor/leaflet/` | F6 | logged-out visitor, administrator (picker) |
| `src/Jobs/*` | F1, F2, F3, F5, §14 (clean-up) | administrator |
| `src/Admin/Screen.php`, `src/Admin/ImportTab.php`, `src/Status.php` | F8, F2, F3, F5 | administrator, subscriber (refused) |
| `src/Rest.php` | F1 to F5, F8 | administrator, subscriber and logged-out (refused, two public routes apart) |
| `src/Cli.php` | F8 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page without the locator (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A page with the locator, before any interaction | +2 queries of ours or fewer; our script and style only: `locator.js` 12 KB or less and `locator.css` 4 KB or less, gzipped; no Leaflet, no data request, no request to another host | a test on that page; the build's size check |
| `GET /dealers` at 5,000 dealers | 2 queries of ours or fewer; under 100 ms server time (nightly); the body is the stored JSON, not built in the request | large product fixture |
| A search in the browser at 5,000 dealers | under 50 ms on the CI runner (nightly) | Playwright timing on the large fixture |
| Showing the map | Leaflet 1.9.4's files, gzipped: `leaflet.js` 42,356 bytes and `leaflet.css` 3,534 bytes (they may only change with a version bump), plus `map.js` 6 KB or less | the build's size check |
| Saving a dealer (an edit that changes one field) | 6 queries or fewer issued by code in our namespace, not counting those WordPress makes inside its own post and meta functions; no HTTP request; starts one `DatasetJob` | a test on the save request, using the perf mu-plugin's per-caller query count |
| `DatasetJob` | 500 dealers or 20 seconds per batch | job runner test |
| Import and export batches | 200 rows (import) or 500 (export), or 20 seconds | job runner test |
| Bulk lookup | one call every 1.5 seconds, 100 per run at most | job runner test with the lab |
| Our screen | 10 queries of ours or fewer; under 300 ms (nightly) | large product fixture |
| Autoloaded options | the two autoloaded values together under 1,500 bytes with every field at its maximum length | autoload test (STANDARDS §4.3) |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix.
- Runs alongside the factory conflict set, plus LiteSpeed Cache with page caching and JavaScript deferral on (the locator still initialises; `GET /dealers` may be cached for its 5 minutes).
- Themes and builders: a block theme, a classic theme, Elementor (shortcode widget), and Oxygen (shortcode; checked by hand at release, QUALITY.md §7, not in CI); the locator's CSS is scoped to its container and uses the theme's fonts and colours.
- Multisite: supported, each site with its own dealers, settings and cache table. The table for a new site is created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for an older site, `Lifecycle` creates it the first time our screen is opened or a WP-CLI command of ours runs there with no `perfdealer_db_version`.
- Editors: the block in the block editor; the shortcode in the classic editor and builders.
- WooCommerce: nothing specific.

## 12. Tests that prove it

**The dealer-locator lab.** The sandbox has no network, so a dev-only mu-plugin provides: recorded geocoder answers through `pre_http_request` (a point, an empty list, 403, 429, 500, a timeout); a tile address on the dev site that answers every tile with one small image; a fixed browser position for Playwright's geolocation; and a request log that records every host the browser and the site contact. The product fixture `tests/fixtures/dealers` creates 12 dealers across Canada and the United States (two not located, one with private fields, one with "show email" off), and 5,000 for the large runs. Live services are never called from CI (QUALITY.md §4).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F2, F3 | PHPUnit `Import/ParserTest`, `MapperTest`, `RunnerTest`, `ExportTest`; Playwright `import.spec` | every F2 and F3 criterion; an exported file re-imports as unchanged; no licence code is in the build |
| P2 | the org pain suite (`tests/e2e/org/`) | one submenu, no notices, no promotion |
| P3 | the org pain suite; `fresh-install.spec` | nothing asks for an account, a key of ours or a card |
| P4, Must never 1, 2 | Playwright `privacy.spec` with the request log | no request to another host before "Show map"; none carrying the visitor's position; no request to any Google host in any suite |
| P5, Must never 3 | PHPUnit `DatasetTest`; Playwright `private-fields.spec` | the public data, the page HTML and logged-out REST contain only whitelisted fields, for every dealer in the fixture |
| Must never 4 | PHPUnit `GeocoderTest`; Playwright `address-search.spec` | never more than one call per 1.5 seconds; 100 per run; one `/geocode` request per pressed search and none while typing |
| Must never 5 | large fixture, nightly | every batch inside §10 at 5,000 dealers; the caps hold |
| Must never 6 | request log; `fresh-install.spec` | activation and a visit to every tab make no outbound request; only the geocoder's host is ever contacted by the site |
| Must never 7 | PHPUnit `Import/RunnerTest` | dealers not in the file are untouched unless the box is ticked, and then trashed, not deleted |
| F1 | PHPUnit `DealerTypeTest`, `DatasetTest` | field rules, the both-or-neither coordinates rule, the ETag and 304, the cap |
| F4 | Jest `locator.test.js` (the rules as pure functions); Playwright `locator.spec`, `a11y.spec` | every F4 criterion and state; axe-core clean |
| F5 | PHPUnit `GeocoderTest`, `GeoCacheTest`, `RestTest`; Playwright `address-search.spec` | every cell of the F5 answer table; cache hits make no call; the limits |
| F6 | Playwright `map.spec` | every F6 criterion |
| F7 | Playwright `embed.spec` | block, shortcode, two locators on a page, the three editors |
| F8 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `StatusTest`, `CliTest` | the status-header table; 401, 403 and 409 answers; exit codes |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall: no dealers, terms, options, table or files |

Edge cases to test, each with its expected result: a dealer at latitude 0, longitude 0 (located, shown); a query of one character (rules 2 and 5 don't apply; "No dealer found" unless it equals a region or country code); a postcode with lower case and a hyphen (matches as if upper case without it); two dealers at the same point (both listed, markers overlap, both reachable from the list); results spanning the 180° meridian (distances are still great-circle; the origin's mean is not corrected, a known limit); a CSV with 5,001 rows on an empty site (5,000 imported, 1 skipped with the cap reason); a CSV with only a header (0 rows, no error); a dealer name with quotes, commas and an emoji (round-trips through export and import); a category renamed (the public data rebuilds); the job runner on Action Scheduler and on plain WP-Cron.

## 13. Privacy, security and outside connections

- **Requests made by the site itself**, each started by the owner (STANDARDS N4), listed in the readme's "External services" section. All go to the geocoder's address (default `nominatim.openstreetmap.org`, OpenStreetMap's geocoder):
  - "Find on map": one dealer's address, when the owner presses it.
  - "Look up missing locations": up to 100 dealer addresses, when the owner presses it.
  - Visitor address search, only while the owner has "Let visitors search by address" on: the place name the visitor typed, sent by the site, so the geocoder sees the site's address and not the visitor's.
- **Requests made by a browser:** map tiles from the tile address (default `tile.openstreetmap.org`), when a visitor presses "Show map" or, in the admin, the owner presses "Place on map"; with "Show the map with the page" on, when the locator scrolls into view. The tile provider then sees that browser's IP address and the page it came from; the readme and the suggested privacy-policy text say so. The Directions link opens `openstreetmap.org` only when pressed.
- Nothing is ever sent to us. No account with us, no card, no email address asked for.
- **Personal data stored:** dealer records are business contact details the owner entered; private email and notes may name people. They are not tied to WordPress users, so no exporter or eraser is registered; deleting a dealer deletes all of it. The geocode cache holds place names visitors typed, with no IP address, user or time finer than the row's date; it is dropped after 90 days. `Lifecycle` registers privacy-policy text (CORE C13) naming the tile provider and the geocoder.
- **Security beyond STANDARDS §3:** the two public routes are read-only; `GET /geocode` can only call the configured geocoder with a length-checked query, and is rate-limited (F5). The geocoder and tile addresses are settings only an administrator can change. Each must be `https`, or any address on the site's own host (which is what the lab uses). The geocoder address may hold a key, so it is masked in diagnostics. CSV cells are treated as text: no formula is evaluated, and exported cells are guarded as F3 says. Uploaded files are checked by content, not name, stored under random names with `index.php` and deny rules, and deleted after 24 hours.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the cache table, sets `perfdealer_db_version`, registers the post type. Makes no request and shows no notice. When dealers exist and the public data is empty (a reinstall after "Keep data"), it starts `DatasetJob`.
- **Upgrade:** versioned, idempotent migrations keyed on `perfdealer_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** stops the jobs and deletes any import and export files (a stated exception to STANDARDS §5.3, because those files hold private fields and nothing would delete them while the plugin is off). Keeps everything else. A page with the block shows nothing in its place; a page with the shortcode shows the shortcode's text, as WordPress does for any shortcode whose plugin is off (the readme says so).
- **Uninstall:** deletes the dealers (posts and meta), the categories, every option, the cache table, the uploads folder and the scheduled jobs. With "Keep data" ticked, the dealers, categories and event log stay.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.

## 15. Open questions

1. **Leaflet's version and gzipped size.** *Answered 2026-12-24 (#43, approved by Mike): 1.9.4, the current stable release; sizes in §10.*

## 16. Sources

- WP Store Locator: https://wordpress.org/plugins/wp-store-locator/ (version 3.1.2, installs, ratings by star, free features, the three paid add-ons; page copy of 2026-12-19). Last-updated 2026-11-13 from factory `research/performant-dealer-locator.md` (API, 2026-12-06).
- Agile Store Locator: https://wordpress.org/plugins/agile-store-locator/ (version 1.8.12, installs, ratings by star, free and paid features, requirements; read 2026-12-19). Last-updated 2026-11-27 from the factory research.
- WP Go Maps: https://wordpress.org/plugins/wp-google-maps/ (version 10.2.07, installs, ratings by star, free and Pro features; read 2026-12-19). Installs of 300,000+ and last-updated 2026-11-26 from the factory research.
- Low-star review themes and the linked reviews: factory `research/performant-dealer-locator.md` (191 reviews, 2026-12-06).
- OpenStreetMap tile usage policy (heavy use needs permission; access may be blocked without notice; attribution and a Referer are required; the standard tile address): https://operations.osmfoundation.org/policies/tiles/ (read through search results on 2026-12-19; the page itself could not be opened from this session).
- Nominatim usage policy (one request a second for the whole application; identify the application; cache; no autocomplete; no bulk geocoding beyond small one-off jobs): https://operations.osmfoundation.org/policies/nominatim/ and its summary at https://wiki.openstreetmap.org/wiki/Nominatim (read through search results on 2026-12-19).
- CSV format: RFC 4180, https://www.rfc-editor.org/rfc/rfc4180 (cited from the standard; not re-read on 2026-12-19).
