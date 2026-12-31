# SPEC: Performant Dealer Locator

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-dealer-locator` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | business-sites |
| Last updated | 2026-12-25 |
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
| Setup wizard, settings import and export, admin alerts, 50+ filters, template overrides, WPML and Polylang | v0.1: the filters in §9; no wizard (Pro candidate, §7; the empty state is the guide); the rest later | §9 |
| *Paid add-on:* CSV import, export, update | **free** in ours | F2, F3 |
| *Paid add-on:* search widget | later | §7 |
| *Paid add-on:* search statistics | Pro candidate (§7, #208) | §7 |

**v0.2 parity rows.** Each *later* row above becomes a feature in v0.2 (§8, F9 to F17), except where the last column says it stays later. The v0.1 rows above are unchanged.

| Their free version | Ours in v0.2 | Where |
| --- | --- | --- |
| Search by category with AND | **v0.2**: the owner chooses "any" or "all" of the ticked categories, in settings or on the block | F12 |
| Per-location landing pages | **v0.2**: one page per published dealer, off until the owner switches it on | F14 |
| Fax, description, image | **v0.2** | F9 |
| Structured opening hours, Open now badge, special hours, closed states | **v0.2**: a weekly table, special dates, a "temporarily closed" switch, and an Open now badge worked out in the visitor's browser; the v0.1 free-text field stays | F10 |
| Custom fields manager | **v0.2**: up to 10 extra public text or link fields | F11 |
| Custom, per-category, numbered markers; clusters; colours | **v0.2**: a colour or an image from the Media Library for each category, and clusters drawn by our own code | F13 |
| Section editor | not in v0.2: the result's layout is changed with a template override (F16), not an editor | F16 |
| Template overrides | **v0.2**: the result and the dealer page, from the theme | F16 |
| Settings import and export | **v0.2**: the Display settings and the custom field definitions as a JSON file | F17 |
| *Paid add-on:* search widget | **v0.2**: a search box block and shortcode that send the visitor to the locator's page | F15 |
| *Paid add-on:* search statistics | Pro candidate (§7, #208): it stores what visitors typed, which is new personal data | — |
| Setup wizard, admin alerts | Pro candidate (§7, #208): alerts break STANDARDS N1 to N3 (pain P2), and the empty state is the guide | — |
| WPML and Polylang | **v0.3**: the post type and taxonomy translatable, the labels as strings, one public data file per language (§15, question 2) | F18 |
| More filters | **v0.2**: the new hooks listed in §9 (v0.2 hooks), added with the feature that needs each | F16 |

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

**v0.2 scope** (written 2026-12-25 from the later list; v0.1's table and text above are unchanged). Everything is free, needs no outside connection, no new Composer or npm dependency, and stores no new personal data.

| Capability | In v0.2 |
| --- | --- |
| Fax, description and one image for a dealer (F9) | yes |
| Structured opening hours, special dates, temporarily closed, Open now (F10) | yes |
| Custom fields: up to 10 public fields (F11) | yes |
| Category filter: any or all of the ticked categories (F12) | yes |
| Marker colour or image for each category; clusters (F13) | yes |
| A page for each dealer (F14) | yes, off by default |
| Search box block and shortcode (F15) | yes |
| Template overrides and the new hooks (F16) | yes |
| Settings import and export (F17) | yes |

**Not in v0.2** (Mike, 2026-12-31, #208: not in the free plugin): search statistics (stores visitor queries); a setup wizard and admin alerts; WPML and Polylang (v0.3, F18); private custom fields (a new way to leak a private field, Must never 3); importing images from a URL (an outside request, Must never 6); a marker-cluster library (a new dependency; we write a small clusterer instead); a section editor. The v0.1 "not doing" list stands, except that the items it marks **later** are the v0.2 features above.

**Pro candidates** (Pro repo, not built; Mike, 2026-12-31, #208): search statistics; a setup wizard and admin alerts; private custom fields; importing dealer images from a URL. Each needs its own design before it is built: search statistics a retention limit and an eraser; the wizard and alerts stay out, the empty state remains the guide (design-guidance 6 and 13); private custom fields extend the whitelist tests first (Must never 3); images from a URL are the owner's choice (DECISIONS row 136), and free images come from the Media Library only.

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

**F2 CSV import.** Code: `Import\Parser`, `Import\Mapper`, `Import\CellCleaner`, `Import\Runner`, `Import\RowWriter` (`Jobs\ImportJob`), the Import tab of `Admin\Screen`. The owner uploads a `.csv` file (5 MB at most, UTF-8 with or without a byte-order mark; comma or semicolon, detected from the header line; quoted fields per RFC 4180). The file is kept in `wp_upload_dir()/performant-dealer-locator/` under a random name until the import finishes or 24 hours pass, then deleted.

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

**v0.2 flows (F9 to F17).** Written 2026-12-25 from the later list. v0.2 is done when every box below is ticked, on top of v0.1's. v0.2 issues do not wait for the v0.1 release. Same rules as above: `manage_options` for every admin screen, route and action; no outside request is added (§13); a field that breaks its rule keeps its earlier value, the dealer is still saved, and the dealer screen names the field. Nothing here changes a v0.1 behaviour when its setting is off or its field is empty.

**v0.2 build order.** Milestone 6: F9 (the new fields and the public data's new keys) and F11 (custom fields), because every later feature reads the entry `Dataset` builds. Milestone 7: F10 (hours) and F12 (any or all). Milestone 8: F16 (templates and hooks), then F15 (search box) and F14 (dealer pages), which use the templates. Milestone 9: F13 (marker colours, images, clusters) and F17 (settings import and export). Each milestone ends with its lab tests (§12) green.

**F9 Fuller dealer records.** Code: `DealerType`, `Admin\DealerEditor`, `Dataset`, `Import\Mapper`, `Export`. Three fields join F1's table; all registered post meta.

| Field | Meta key | Public | Rules |
| --- | --- | --- | --- |
| Fax | `_perfdealer_fax` | when `_perfdealer_show_fax` is 1 (default 1) | text, 40 |
| Description | `_perfdealer_description` | yes | plain text, 1,000; line breaks kept, no markup |
| Image | `_perfdealer_image` | yes (as `image`, a URL, and `image_alt`) | the id of an image in the Media Library, chosen with WordPress's own media dialog; the public data holds the URL of the "medium" size and the image's alt text |

CSV: columns `fax`, `show_fax`, `description` (the F2 rules: empty leaves alone, `-` clears, over-long text is cut with a warning). The image is not in the CSV and an import never changes it: setting it from an address would be an outside request (Must never 6). The export writes the three columns; importing the export changes nothing. The public data gets `fax`, `description`, `image`, `image_alt` when public and not empty. The result and the info window show them in this order after the phone: fax, description, image at the top of the result, with its alt text. The export puts the three columns after `show_email`, before the private ones. The fax is plain text with the label "Fax: %s" (`fax` in `perfdealer_labels`), not a link; the description keeps its line breaks and is never HTML.
- States: no image → no image markup; an image deleted from the Media Library → the field is empty in the data and the editor shows "The image was removed from the Media Library" beside "Choose image". A user who can't use the editor can't change it (permission as F1).
- [x] Given a dealer with a fax and "show fax" unticked, when the data is rebuilt, then its entry has no `fax`.
- [x] Given a dealer with an image, when the data is rebuilt, then the entry has `image` on the site's own host and `image_alt`, and the page makes no request to any other host for it.
- [x] Given the image is deleted from the Media Library, then the entry has no `image` after the next build and the dealer still saves.
- [x] Given a 1,200-character description is imported, then it is cut to 1,000 with a warning.
- [x] Given an export of dealers with the new fields, then re-importing it reports them all unchanged.

**F10 Opening hours.** Code: `Hours` (rules, normalising, the text form), `Admin\HoursEditor` (the editor's rows), `Import\Mapper` (columns), `Import\CellCleaner` (cleans the cells), `Front\ResultLines` (the server's week table), `assets/hours.js` (the badge and the table, in the browser). Added to the dealer's meta (all public):

| Field | Meta key | Rules |
| --- | --- | --- |
| Weekly hours | `_perfdealer_hours_week` | JSON text: for `mon` to `sun`, up to 3 intervals of `HH:MM` to `HH:MM`, 24-hour, `00:00` to `24:00`; a day with none is closed |
| Special dates | `_perfdealer_hours_special` | JSON text: up to 40 entries, each a date `YYYY-MM-DD` and either "closed" or up to 3 intervals; replaces that date's weekly hours |
| Time zone | `_perfdealer_tz` | an identifier from PHP's `timezone_identifiers_list()`; empty means the site's time zone |
| Temporarily closed | `_perfdealer_closed` | 0 or 1 |

An interval whose end is before its start runs past midnight into the next day. Two intervals in one day may not overlap, and start may not equal end. A break of the rules keeps the earlier value of that whole field and names it. The v0.1 free-text `_perfdealer_hours` is untouched and stays public; it is shown under the table, and alone when there is no structured hours (an upgrade changes nothing for a dealer that has only text).

The editor shows seven rows (each with "Closed" or its intervals, "Add interval"), a list of special dates ("Add date"), a time-zone select, and the "Temporarily closed" box. CSV columns, after `hours`: `timezone`, `temporarily_closed` (`1`/`0`, `yes`/`no`), `hours_mon` to `hours_sun` (`closed`, or intervals like `09:00-12:00,13:00-17:00`) and `hours_special` (`2026-12-25=closed|2026-12-24=09:00-12:00`). A day's cell changes only that day of the stored week, and the whole week is checked again. The export writes `closed` for a closed day only when the dealer has weekly hours, and empty day cells otherwise. F2's rules apply: empty leaves alone, `-` clears; a cell that breaks the format is a warning and is skipped. The public data gets `hours_week`, `hours_special` (only dates from 7 days ago on), `tz` and `closed` when set.

*The badge.* `assets/hours.js` is loaded with the locator only when the public data holds at least one dealer with `hours_week`; it works out the state from the visitor's device clock in the dealer's time zone, using the browser's own `Intl` support, and sends nothing anywhere. Per dealer, the first line that applies:

| State | Shown |
| --- | --- |
| `closed` is set | "Temporarily closed" |
| Inside an interval today (a special date replaces the weekly day; an interval from yesterday that runs past midnight counts) | "Open now" and "until 17:00" |
| Closed now and an interval opens later today | "Closed now" and "opens at 13:00" |
| Closed now, and one opens in the next 7 days | "Closed now" and "opens Mon 09:00" |
| Otherwise | "Closed" |
| No structured hours | no badge; the free text only |

Times use the visitor's locale (24-hour clock) and short day names. The badge is a text-only `<span class="perfdealer-hours-state">` after the name. A day `00:00`–`24:00` shows "Open 24 hours" in the table, and the badge says "Open now" with no "until" while the next day also opens at `00:00`; today's row is bold with "Today" before the day name (provisional, 2026-12-25). The table is a `<details>` element after the phone, fax and description lines and before the v0.1 text. A result also has "Opening hours": the weekly table and the special dates in the next 30 days, with today marked. Without JavaScript the server prints the weekly table (times as stored, no special dates) and no badge. A time zone the browser doesn't know shows the table and no badge. A dealer whose public data has no time zone, or one the browser doesn't know, shows the table and no badge.
- [x] Given a dealer open 09:00 to 17:00 in `America/Toronto` and a test clock at 12:00 there, then "Open now until 17:00"; at 18:00, "Closed now, opens Mon 09:00" or "opens at 09:00 tomorrow's day name"; at 12:00 with a special date of that day "closed", then "Closed now".
- [x] Given an interval `22:00` to `02:00` on Friday and a clock at 01:00 Saturday, then "Open now until 02:00".
- [x] Given `closed` set and a clock inside an interval, then "Temporarily closed".
- [x] Given hours with an end that equals the start, or two overlapping intervals, then the field keeps its earlier value and the dealer screen names it.
- [x] Given a dealer that has only the v0.1 text hours, then the result looks as in v0.1 and `hours.js` is not loaded when no dealer has structured hours.
- [x] Given JavaScript off, then the weekly table is in the list and there is no badge.
- [x] Given the clock at a daylight-saving change in the dealer's zone, then the state matches that zone's local time.

**F11 Custom fields.** Code: `CustomFields` (definitions, sanitising, values), `Front\ResultLines` (the custom lines under a result), `Import\CellCleaner` (cleans the cells), `Admin\FieldsTab` (the screen's fourth tab, "Fields"). The owner defines up to 10 fields: a label (50 characters), a type (`text`, 200 characters; or `link`, an `http` or `https` URL shown as a link with the label as its text), and the order. The key is made from the label once (`a` to `z`, `0` to `9`, `_`, 30 characters at most, unique, never changed by a later rename). Definitions are in the option `perfdealer_fields` (autoload off). A value is post meta `_perfdealer_cf_<key>`. Every custom field is public: there is no private kind (Must never 3; §6 and the pull request). The dealer editor gets a "More details" section with one input per field; the CSV gets a column `custom_<key>` per field (F2 rules); the public data has `custom`: `{ "<key>": "<value>" }` for the values that are not empty, and the labels come with the data (`custom_fields`: in the order set on the Fields tab, each with `key`, `label`, `type`). The result shows each as "Label: value" after the description.
- Removing a definition removes the field from the editor, the data and the CSV, and leaves the values in the dealers; adding a field with the same key brings them back. An import column `custom_<key>` for a key that isn't defined is ignored, and the dry run says so.
- States: no fields defined → the tab says "No extra fields. Add one to show more about each dealer." with "Add field"; an 11th field → "Add field" is disabled with "10 fields is the limit"; a label that makes a key already in use gets a number added ("hours_2" style: `_2`). Saving needs `manage_options`; a subscriber gets 403.
- [x] Given a field "Brands" and a dealer with the value "Acme, Bolt", then the data has `custom.brands` and the result shows "Brands: Acme, Bolt".
- [x] Given a `link` value `javascript:alert(1)`, then it is rejected with the field named and the earlier value kept.
- [x] Given the field is removed and added again with the same label, then the dealers' values are back.
- [x] Given a CSV with `custom_brands`, then the values import; given `custom_unknown`, then the dry run reports the column as ignored.
- [x] Given a subscriber, then the Fields tab and `POST /fields` answer 403.

**F12 Any or all categories.** Code: `assets/locator.js` (rule), `Front\Locator` (the option), `Front\Embed` (the attribute). New setting `category_match` (`any`, the default and v0.1's behaviour, or `all`) on the Display tab; the block and shortcode take `category_match` to override it (F7). With `all`, a dealer passes the ticked categories only when it is in every one of them. The block's own `categories` limit stays "any of these": it decides which dealers can be found at all, and `category_match` applies to what the visitor ticks inside that set. With nothing ticked, no filter. If `all` and two or more are ticked and no dealer is in all of them, the results region says "No dealer is in all of the ticked categories." instead of the "No dealer found" line.
- [x] Given dealers A (red), B (blue), C (red and blue) and `all` with red and blue ticked, then only C is listed; with `any`, A, B and C.
- [x] Given the default settings after an upgrade, then `any` applies and v0.1's tests pass unchanged.
- [x] Given `all` and the "all ticked categories" empty state, then that text is shown, and a postcode search's origin is computed from the filtered dealers only.
- [x] Given the shortcode with `category_match="all"` while the setting is `any`, then `all` applies on that page.

**F13 Markers: colours, images, clusters.** Code: `Admin\CategoryMarker` (the fields on the category's own add and edit screens; `assets/category-marker.js`, "Choose image" with WordPress's media dialog), `Dataset` (the category's `color`, `text` and `icon`), `assets/map.js`, `assets/cluster.js`. Each category has two optional term meta values: `perfdealer_color` (one of eight swatches, WordPress's own default palette: Red, Orange, Amber, Green, Blue, Purple, Pink, Black; stored as the key; a fixed list that `perfdealer_marker_colors` may change; no free colour input, so the number's text colour, black or white, is chosen by us for contrast) and `perfdealer_icon` (the id of an image in the Media Library, shown at 32 pixels high). A dealer's marker uses the first of its categories, by term id, that has an icon, else the first that has a colour, else the default marker; the number stays on top in a badge. The public data's `categories` entries gain `color`, `text` and `icon` (the image's URL on the site's own host) when set.

*Clusters.* New setting `clusters` (on by default; Display tab). `cluster.js` is loaded with `map.js` when the setting is on and more than 50 markers are to be drawn. It groups markers whose pins are within 60 pixels of each other at the current zoom, on a simple grid, draws a cluster as a circle with the count, and on press or Enter zooms to the cluster's bounds. A cluster is a button with the label "<n> dealers. Zoom in." and is reachable by keyboard. Numbered markers inside a cluster show again when it opens; the list is never clustered and holds everything the map does. At 50 markers or fewer, or with the setting off, nothing clusters.
- States: no categories or none styled → the default marker, as in v0.1; an icon image deleted from the Media Library → that category falls back to its colour or the default; `cluster.js` fails to load → the markers are drawn unclustered and the list works.
- [x] Given a category with a colour, then its dealers' markers carry that colour, the number is readable (contrast at least 4.5:1) and the list entry's number matches.
- [x] Given a category with an icon, then the marker shows the icon, and the request log shows the image only from the site's host.
- [x] Given 120 located dealers in results, then clusters are drawn, a cluster's count equals the markers it covers, and pressing it zooms in.
- [x] Given 40 dealers, or `clusters` off, then every marker is drawn separately.
- [x] Given the default settings, a page with the locator still makes no request for `cluster.js` or any category image before "Show map".
- [x] Given a keyboard only, then a cluster is reachable and opens with Enter.

**F14 A page for each dealer.** Code: `Front\DealerPage`, `Front\Templates` (F16), `DealerType` (the post type's visibility), `Lifecycle` (rewrite rules). New settings `dealer_pages` (off by default) and `pages_base` (the first part of the address, `dealers` by default, 50 characters, filterable with `perfdealer_pages_base`). While off, nothing changes: the post type stays not public (F1). While on, the post type is publicly queryable with the address `/<base>/<dealer slug>/`; only published dealers have a page (WordPress's own rule for drafts, trashed and private posts); the page uses the theme's single-post template, and our code replaces the content with the template `dealer-page.php` (F16). The content is made from the dealer's public entry, produced by the same `Dataset` function that builds the public data, so it can have no private field (Must never 3): name as the title, image, address, phone, fax, email, website, hours with the badge, description, custom fields, categories and Directions. It has no map and loads no outside host; it has a "Find other dealers" link when the owner has set `locator_page` (a setting, a published page's id; 0 means no link). A base that is one of WordPress's own first parts (`wp-admin`, `wp-json`, `feed`, `page`, `search` and the like) is refused with "That address is reserved by WordPress." Dealers stay out of the site's own search results (provisional). In the locator, each result gets a "View page" link when pages are on. Switching the setting or the base starts one rewrite-rule flush on the next page load; deactivation flushes them too (§14). Pages take the theme's and WordPress's search-engine behaviour, so with pages on they join the site's sitemap; the setting's help says so.
- States: pages off → every dealer address answers 404; a dealer that is a draft or in the trash → 404; a base that clashes with an existing page's address → the setting is refused with "That address is already used by <page>"; pages on and the base changed → old addresses answer 404.
- [x] Given pages on and a published dealer with private email and notes, then the page's HTML contains neither, and the key's value appears nowhere.
- [x] Given pages off, then `/dealers/<slug>/` answers 404 and no rewrite rule of ours exists.
- [x] Given a draft dealer and pages on, then a logged-out request answers 404.
- [x] Given pages on, then a locator result has "View page" to the dealer's address.
- [x] Given the page's template is overridden in the theme (F16), then the override is rendered with the same data.
- [x] Given a dealer page, then the request log shows no request to any host but the site's, and the page makes at most 3 queries of ours.

**F15 The search box.** Code: `Front\SearchBox` (the block `performant/dealer-search`, server-rendered, and the shortcode `[performant_dealer_search]`; it works as a block widget). Attributes: `page` (the id of the page that holds the locator; required), `label` (default "Find a dealer"), `button` (default "Search"). It prints one form: a text field and a button, whose action is that page's address. With JavaScript, the small script `assets/search-box.js` (1 KB or less gzipped) sends the visitor to `<page address>#perfdealer_q=<query>`; the fragment never goes to any server, so the site's logs never see what was typed. The locator's script, on load, reads `perfdealer_q` from the fragment (or from the query string, which a no-JavaScript form sends) once, fills the field, fetches the data and runs the search as if the visitor had pressed Search; the query is not stored and not sent anywhere except by F5's rules, which treat this as one pressed search. With JavaScript off, the form is a plain GET to the page and the page shows the server-printed list (F4).
- States: `page` empty or not a published page → nothing is printed for visitors, and in the block editor "Choose the page that has the locator"; the page has no locator → the form still goes there (the owner's choice); an empty query → the page opens with the form only.
- [x] Given the box with a page chosen and "m5v" typed, when it is submitted, then the browser is on that page, the field holds "m5v", the results match the same search typed on that page, and the request log has no request carrying "m5v".
- [x] Given no `page`, then nothing is printed for a logged-out visitor.
- [x] Given a page without the box, then no markup, style or script of it is on the page, and +0 queries.
- [x] Given the box and the locator on one page, then both work independently.

**F16 Template overrides and hooks.** Code: `Front\Templates`; the default files in `templates/` (`result.php`, `dealer-page.php`). A theme or child theme may put `performant-dealer-locator/result.php` or `performant-dealer-locator/dealer-page.php` in its folder; the child theme wins, then the parent, then ours. `result.php` is the markup of one result; the server prints it once inside a `<template>` element for the script, and once per dealer in the no-JavaScript list. `locator.js` fills an element that has `data-perfdealer="<key>"` with that field's text (never as HTML), sets the link of an element with `data-perfdealer-link="phone|email|website|directions|page"`, and hides an element with `data-perfdealer-if="<key>"` when that field is empty (besides the entry's own keys, the script knows `country_name`, `place`, `distance`, `fax_line`, `image`, `custom`, `hours_state`, `hours_table`, each made from public data); an element it doesn't know is left alone, and an override that leaves one out simply omits it. A template receives only the dealer's public entry and the labels: `$dealer` and `$labels`, never the post, so an override can't print a private field. Our default `result.php` reproduces F4's result exactly. A template is trusted code in the theme, like any theme file; a file we can't find or that fails to run is skipped and ours is used, with a line in the event log. The status header and Copy diagnostics list the template files found, by name.

*v0.2 hooks* (public API, STANDARDS N7; each is added with the feature that needs it): filters `perfdealer_template_path( string $path, string $name )` (F16), `perfdealer_marker_colors( array $colors )` (F13), `perfdealer_cluster_radius( int $pixels )` (F13), `perfdealer_pages_base( string $base )` (F14), `perfdealer_custom_field_types( array $types )` (F11: may only remove `link`; a new type must come with its own sanitiser); action `perfdealer_settings_imported( array $changed )` (F17).
- States: no override → ours; an override file with a PHP error → ours, and the line in the log; the theme changes → the next page load uses the new theme's files.
- [x] Given no override, then the locator's results, the no-JavaScript list and every v0.1 test are unchanged.
- [x] Given a child theme's `result.php` that omits the phone element, then no phone is shown, and no error.
- [x] Given an override that prints `$dealer`, then it holds no private email, notes or key.
- [x] Given an override with a syntax error, then the default renders and the log has a line.
- [x] Given `data-perfdealer="name"` with a name that contains `<script>`, then it is shown as text.

**F17 Settings import and export.** Code: `SettingsTransfer`, the Display tab (two buttons at its foot), `Rest`. "Export settings" downloads `performant-dealer-locator-settings.json`: `{ "plugin", "format": 1, "settings": { … }, "fields": [ … ] }`, the Display settings of F8 and the new v0.2 ones, and the custom field definitions (F11). It leaves out the geocoder address (it may hold a key), "Keep data", category colours and every dealer. "Import settings" reads a `.json` of 100 KB or less in the browser and sends its text to `POST /settings/import` without `apply`, which checks every value with the same rules as `POST /settings`, and shows what would change ("9 settings change, 1 is ignored: <reason>"); "Apply" sends it again with `apply`. Nothing is stored from the file. A value that breaks its rule, or a key we don't know, is ignored and listed; a file with a different `plugin` or a `format` we don't know is refused. Importing never touches dealers. After applying, `perfdealer_settings_imported` runs.
- States: no file → nothing; not JSON → "That isn't a settings file."; subscriber → 403.
- [x] Given settings exported and imported on a fresh site, then the Display tab matches except the geocoder address.
- [x] Given a file with `tile_url` set to `http://example.com/`, then that value is ignored with the reason and the others apply.
- [x] Given a file of 200 KB or another plugin's file, then it is refused with the reason and nothing changes.
- [x] Given the preview without `apply`, then nothing changes.
- [x] Given the exported file, then it holds no geocoder address, no dealer and no private field.

**F18 WPML and Polylang (v0.3).** Written 2026-12-30 from the later row (#199, SPEC §15 question 2; sources in §16). Code: `Multilingual` (detects the active plugin, registers the post type and taxonomy as translatable, registers the labels and custom field names as strings, and returns the current language), `Dataset` (one public data file per language), `Front\Locator` and `Front\DealerPage` (read the current language's file), and a `wpml-config.xml` in the plugin's folder. Registration, each through the plugin's documented means: WPML reads `wpml-config.xml`, which marks `perfdealer` and `perfdealer_category` with `translate="1"` and lists the custom field names as translatable; Polylang gets the same two names from its `pll_get_post_types` and `pll_get_taxonomies` filters, and the labels of `perfdealer_labels` and the F11 field names as strings through `pll_register_string`. Where WPML reads a plugin's file from is checked in the F18 build, not assumed (its documentation names the theme's root as the usual place). `Dataset` builds one file per language, each from that language's published dealers (a dealer counts for a language when its translation in that language is published); the whitelist of F1, F9 and F11 is the same in every file. The file name carries the language code. The locator and the dealer pages read the current language's file. No new Composer or npm dependency, no outside request, and nothing loads unless the multilingual plugin is active.
- Unverified, to confirm by hand with real WPML at the release gate: that WPML reads `wpml-config.xml` from the plugin's root folder (not checked from the build sandbox), and a way to mark the owner-made `_perfdealer_cf_<key>` values at run time; until then they are left to WPML's own Custom Fields Translation screen.
- States: no multilingual plugin, or one with one language → nothing registered and one file, as v0.2; two or more languages and a language with no published dealers → its file is empty and the locator says "No dealer found" (F4), with no fall back to another language's dealers; a dealer with no translation in the current language → not listed there, and its dealer page (F14) answers 404 in that language (the dealer post's own language differs from the current one: WordPress's 404, whatever the multilingual plugin would show); the plugin deactivated → the next build returns to one file and no dealer changes.
- Links to the locator page (provisional, #205): a dealer page's "Find other dealers" (F14) and the search box's form (F15) go to the locator page's published translation in the current language, found through the multilingual plugin's own lookup (`pll_get_post`, WPML's `wpml_object_id` filter), else to the page as set. The page's address base (`pages_base`) stays one setting for every language.
- Out of scope: any other translation plugin; machine translation (an outside request, Must never 6); translating dealer records on our own screens.
- [ ] Given no multilingual plugin, then there is one data file and no registration is made.
- [ ] Given Polylang with two languages, when the visitor switches language, then the locator lists only that language's published dealers and the request log shows no new host.
- [ ] Given a language with no published dealers, then its file is empty and the locator says "No dealer found".
- [ ] Given a dealer with no translation in a language, then it is absent from that language's file, and every file holds only whitelisted fields.

**v0.3 build order.** F18 alone, after milestone 9, in its own milestone, ending with its lab tests (§12) green.

## 9. Design

- **Components** (24, one job each; CORE excluded): `DealerType` (post type, taxonomy, meta registration and sanitising), `Countries` (the country list), `Admin\DealerEditor` (the meta box and list-table columns, with its private helper `Admin\DealerEditorLocation` for the rows and columns; `assets/dealer-editor.js`, the "Find on map" and "Place on map" buttons), `Dataset` (build, store, serve the public data), `Import\Parser` (CSV to rows), `Import\Mapper` (headers to fields, validation), `Import\CellCleaner` (cleans each CSV cell; F2, F10, F11), `Import\Runner` (starts a dry run or import, the report), `Import\RowWriter` (matching, diff, writing), `Export`, `Geocoder` (the outside call and its pacing), `GeoCache` (the table), `Front\Locator` (server markup and the no-JavaScript list), `Front\ResultLines` (the week table and custom lines printed under a result; F10, F11), `Front\Embed` (the block and the shortcode), `assets/locator.js` (data fetch, search rules, list), `assets/map.js` (map, markers, picker), `Jobs` (the job definitions on CORE C5: `DatasetJob`, `ImportJob`, `ExportJob`, `LookupJob`, and the daily `CleanupJob`), `Admin\Screen` (the three tabs), `Admin\ImportTab` (the Import and export tab's markup and starting data), `Rest` (the routes), `Status` (header, Site Health, diagnostics content), `Cli`, `Lifecycle` (activation, migrations, uninstall, privacy text).
- **CORE:** C1, C2, C3, C4, C5, C6, C7, C8, C12, C13. Built in this repo under `src/Core/` until the core package exists (C5 is `src/Core/Jobs.php`; C7 is `src/Core/Http.php`, with the named lock `src/Core/Lock.php` and the clock `src/Core/Clock.php` that the geocoder's pace uses). It is our own code; Leaflet is the one third-party library, bundled in `assets/vendor/` at a pinned version with its licence file, and loaded only when a map is shown.
- **Search runs in the browser** on the public data, so a search makes no request at all (address search apart) and the visitor's position never leaves the device. The rules of F4 live in `assets/locator.js` only; the server never ranks dealers.
- **Data.**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Dealers | posts of type `perfdealer` with the meta of F1; terms of `perfdealer_category` | none | yes unless "Keep data" |
| Public data and its version | options `perfdealer_dataset`, `perfdealer_dataset_version` (autoload off) | empty | yes |
| Display settings: `unit`, `radius`, `results`, `map_with_page`, `clusters` (on by default), `tile_url` (300 bytes at most), `tile_attribution` (200 bytes), `tile_attribution_url` (300 bytes), `address_search`, `countries` (10 codes at most) | option `perfdealer_settings` (autoload on; one array) | as F8 | yes |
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


**v0.2 design additions** (v0.1's text above is unchanged).

- **New components** (11, one job each): `Hours` (hours rules and the text form), `Admin\HoursEditor` (the editor's hours rows), `CustomFields` (definitions, values), `Admin\FieldsTab` (the Fields tab, with its script `assets/fields-tab.js`), `Admin\CategoryMarker` (colour and image on the category screen, with its script `assets/category-marker.js` for the media dialog), `Front\DealerPage` (a dealer's own page), `Front\SearchBox` (the search box block and shortcode), `Front\Templates` (finds and renders the overridable templates), `SettingsTransfer` (settings export and import), `Admin\SettingsTransferBox` (its two controls on the Display tab) with `assets/settings-transfer.js` (reads the file, previews, applies), `assets/hours.js` (the badge and the table), `assets/cluster.js` (clusters), with the small `assets/search-box.js`. `Dataset` gains one function that makes one dealer's public entry, used by the build and by `Front\DealerPage`, so there is one whitelist. Each stays under the file limits of AGENTS.md.
- **New stored data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Fax, description, image id, hours, time zone, temporarily closed, custom values | post meta of F9, F10, F11 | empty | yes with the dealers unless "Keep data" |
| Custom field definitions | option `perfdealer_fields` (autoload off) | empty | yes |
| v0.2 settings: `category_match`, `clusters`, `dealer_pages`, `pages_base` (50 characters), `locator_page` | in the option `perfdealer_settings` | `any`, on, off, `dealers`, none | yes |
| A category's colour and image | term meta `perfdealer_color`, `perfdealer_icon` | none | yes unless "Keep data" (with the terms); the images in the Media Library are never deleted |

  Nothing here needs a table change or a data migration: the upgrade to v0.2 sets `perfdealer_db_version` and adds defaults (§14). The v0.2 public data adds keys to each dealer entry (`fax`, `description`, `image`, `image_alt`, `hours_week`, `hours_special`, `tz`, `closed`, `custom`), to the data (`custom_fields`) and to each category (`color`, `text`, `icon`); every one is on the public list, and `perfdealer_public_fields` still intersects with it. The new keys make the public data larger: the 5,000-dealer budget in §10 is re-measured with all of them filled.
- **v0.2 REST routes** (admin, `manage_options` and the REST nonce, C4's error shape):

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /fields` | saves the custom field definitions (F11) | 400 with the field; 403 |
| `GET /settings/export` | the settings file (F17) | 403 |
| `POST /settings/import` (`json`, `apply`) | checks, or applies, a settings file | 400 with the reason; 403 |

  `POST /settings` also takes the v0.2 settings. The public routes are unchanged: no new public route.
- **Admin UI.** A fourth tab, "Fields" (F11); no new menu, notice or widget (STANDARDS N2). The category fields are on WordPress's own category edit screen.
- **Component → flows map (v0.2).**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Hours.php`, `src/Admin/HoursEditor.php`, `assets/hours.js` | F10 | administrator, logged-out visitor (the badge) |
| `src/CustomFields.php`, `src/Admin/FieldsTab.php`, `assets/fields-tab.js` | F11 | administrator, subscriber (refused) |
| `src/Admin/CategoryMarker.php`, `assets/cluster.js` | F13 | administrator, logged-out visitor (the map) |
| `src/Front/DealerPage.php` | F14 | logged-out visitor |
| `src/Front/SearchBox.php`, `assets/search-box.js` | F15 | logged-out visitor |
| `src/Front/Templates.php`, `templates/*.php` | F16, F14 | logged-out visitor |
| `src/SettingsTransfer.php` | F17 | administrator, subscriber (refused) |
| `src/Multilingual.php` | F18 | logged-out visitor (through the data files), administrator (no screen) |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page without the locator (active vs inactive) | +0 queries, and no script, style or markup of ours (PR gate); time judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| A page with the locator, before any interaction | +2 queries of ours or fewer; our script and style only: `locator.js` 12 KB or less and `locator.css` 4 KB or less, gzipped; no Leaflet, no data request, no request to another host | a test on that page; the build's size check |
| `GET /dealers` at 5,000 dealers | 2 queries of ours or fewer; under 100 ms server time (nightly); the body is the stored JSON, not built in the request | large product fixture |
| A search in the browser at 5,000 dealers | under 50 ms on the CI runner (nightly) | Playwright timing on the large fixture |
| Showing the map | Leaflet 1.9.4's files, gzipped: `leaflet.js` 42,356 bytes and `leaflet.css` 3,534 bytes (they may only change with a version bump; measured with PHP `gzencode` level 9 as 42,416 and 3,522 bytes, and the test allows ±100 bytes for zlib differences), plus `map.js` 6 KB or less (gzip level 9) | the build's size check |
| Saving a dealer (an edit that changes one field) | 6 queries or fewer issued by code in our namespace, not counting those WordPress makes inside its own post and meta functions; no HTTP request; starts one `DatasetJob` | a test on the save request, using the perf mu-plugin's per-caller query count |
| `DatasetJob` | 500 dealers or 20 seconds per batch | job runner test |
| Import and export batches | 200 rows (import) or 500 (export), or 20 seconds | job runner test |
| Bulk lookup | one call every 1.5 seconds, 100 per run at most | job runner test with the lab |
| Our screen | 10 queries of ours or fewer; under 300 ms (nightly) | large product fixture |
| Autoloaded options | the two autoloaded values together under 1,500 bytes with every field at its maximum length | autoload test (STANDARDS §4.3) |


**v0.2 budgets** (they apply once the feature is on; v0.1's rows above still hold wherever a v0.2 feature is off or unused).

| Context | Budget | How measured |
| --- | --- | --- |
| A page with the locator, before any interaction, with v0.2 | the v0.1 row still holds for queries and requests; `locator.js` 14 KB or less gzipped (level 9; v0.1's 12 KB plus the template and any-or-all code); `locator.css` 5 KB or less; `hours.js` 3 KB or less, loaded only when a dealer has structured hours and never before the data is fetched; the one added request is the dealer data when the page was opened from the search box with a query | a test on that page; the build's size check |
| A page with the search box and no locator | +0 queries of ours (it reads the saved page address only) and `search-box.js` 1 KB or less gzipped, no data request | a test on that page |
| A dealer's own page | 3 queries of ours or fewer; no request to another host; no map | a test on a dealer page |
| Showing the map with clusters | `cluster.js` 3 KB or less gzipped, loaded only when more than 50 markers are drawn; drawing 500 markers and clusters under 100 ms on the CI runner (nightly) | the build's size check; Playwright timing |
| `GET /dealers` at 5,000 dealers with every v0.2 field filled | the v0.1 limits (2 queries, under 100 ms); the body's size is recorded and compared at each release. Measured at v0.2 (2026-12-26, 5,000 dealers each with a 40-character fax, a 1,000-character description, weekly hours, 3 special dates, a time zone and 3 custom fields): the full build at 5,000 dealers gives a body of 8,987,888 bytes (1,798 per entry). One request to the route in the dev stack ran 6 queries in all, 3 of ours (`perfdealer_fields`, `perfdealer_dataset_version`, `perfdealer_dataset`) because WP-CLI loads no autoloaded options, so a web request, which has the fields option already, makes 2; it took 11 ms. `performant-dealers rebuild` now finishes under the 128 MB limit (peak 112 MB under WP-CLI, whose own start-up takes 52 MB): `DatasetJob` saves each batch in its own `perfdealer_dataset_part_<n>` option and reads them back only in the last batch. 2026-12-26 | large product fixture |
| Autoloaded options | the autoloaded values together under 1,700 bytes with every v0.2 setting at its maximum length (`perfdealer_fields` is not autoloaded) | autoload test |
| Saving a dealer with the v0.2 fields | the v0.1 row (6 queries of ours or fewer) | the same test |
| The Fields tab and the category screen | 10 queries of ours or fewer | a test on each |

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


**v0.2 tests.** The dealer-locator lab gains: a test clock for the browser (Playwright's clock) for F10, a fixture of 120 located dealers with 4 categories (two styled) for F13, and a theme fixture with a child theme holding overrides for F16. Live services are still never called.

| Flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F9 | PHPUnit `DealerTypeTest`, `DatasetTest`, `Import/MapperTest`; Playwright `import.spec` | every F9 criterion; the public list stays the whitelist |
| F10 | PHPUnit `HoursTest` (rules, text form, overnight, overlap); Jest `hours.test.js` (the state table, day-saving change); Playwright `hours.spec` | every F10 criterion and each line of its state table |
| F11 | PHPUnit `CustomFieldsTest`, `RestTest`; Playwright `fields.spec` | every F11 criterion; the 403 for a subscriber |
| F12 | Jest `locator.test.js`; Playwright `locator.spec` | every F12 criterion; v0.1 tests unchanged |
| F13 | Jest `cluster.test.js` (the grouping as a pure function); Playwright `map.spec`, `markers.spec`, `a11y.spec` | every F13 criterion; axe-core clean with clusters |
| F14 | PHPUnit `DealerPageTest`; Playwright `dealer-page.spec`, `private-fields.spec` | every F14 criterion; no private field in any dealer page, for every dealer in the fixture |
| F15 | Playwright `search-box.spec`, `embed.spec` | every F15 criterion; the request log shows no query in any request |
| F16 | PHPUnit `TemplatesTest`; Playwright `templates.spec` | every F16 criterion |
| F17 | PHPUnit `SettingsTransferTest`, `RestTest` | every F17 criterion |
| Must never 1, 2, 6 | `privacy.spec` extended | no request to another host from any v0.2 page or feature, before or after "Show map" (images and icons come from the site) |
| Must never 3 | `private-fields.spec` extended | the data, the pages, the templates' input and the settings file hold only whitelisted fields |
| §14 | upgrade and uninstall suites | upgrading from v0.1 changes no dealer and no setting; the leftover scan is empty after uninstall |

Edge cases to test: a dealer open 24 hours (`00:00` to `24:00`); a special date in the past (ignored by the badge, kept in the data for 7 days, kept in the dealer); a time zone the browser doesn't know; a dealer with an image whose file is missing on disk; a custom field label in a non-Latin script (the key falls back to `field_<n>`); a `pages_base` of a reserved address (`wp-admin`, `feed`); a category with colour and no dealers; two dealers at one point inside a cluster (the count is 2, both reachable from the list); a settings file with a duplicate key; the v0.1 export imported into v0.2 and back (unchanged).

**v0.3 tests (F18).** The lab gains a second language on the fixture (two dealers translated into French, one dealer with no translation). Live services are still never called.

| Flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| F18 | PHPUnit `MultilingualTest`, `DatasetTest`; Playwright `multilingual.spec` | every F18 criterion; the request log shows no new host; the whitelist holds in every language's file |
| Must never 1, 2, 3 | `privacy.spec`, `private-fields.spec` extended | no request to another host from the language switch; no private field in any language's file |

Edge cases to test: a language with no dealers (an empty file, "No dealer found"); a dealer with no translation (absent from that language, 404 on its page); a plugin deactivated after two languages (one file after the next build, no dealer changed); a language code with a region (`fr-CA`) (a safe file name); the same dealer translated into two languages (two entries, one per file).

## 13. Privacy, security and outside connections

- **Requests made by the site itself**, each started by the owner (STANDARDS N4), listed in the readme's "External services" section. All go to the geocoder's address (default `nominatim.openstreetmap.org`, OpenStreetMap's geocoder):
  - "Find on map": one dealer's address, when the owner presses it.
  - "Look up missing locations": up to 100 dealer addresses, when the owner presses it.
  - Visitor address search, only while the owner has "Let visitors search by address" on: the place name the visitor typed, sent by the site, so the geocoder sees the site's address and not the visitor's.
- **Requests made by a browser:** map tiles from the tile address (default `tile.openstreetmap.org`), when a visitor presses "Show map" or, in the admin, the owner presses "Place on map"; with "Show the map with the page" on, when the locator scrolls into view. The tile provider then sees that browser's IP address and the page it came from; the readme and the suggested privacy-policy text say so. The Directions link opens `openstreetmap.org` only when pressed.
- Nothing is ever sent to us. No account with us, no card, no email address asked for.
- **Personal data stored:** dealer records are business contact details the owner entered; private email and notes may name people. They are not tied to WordPress users, so no exporter or eraser is registered; deleting a dealer deletes all of it. The geocode cache holds place names visitors typed, with no IP address, user or time finer than the row's date; it is dropped after 90 days. `Lifecycle` registers privacy-policy text (CORE C13) naming the tile provider and the geocoder.
- **Security beyond STANDARDS §3:** the two public routes are read-only; `GET /geocode` can only call the configured geocoder with a length-checked query, and is rate-limited (F5). The geocoder and tile addresses are settings only an administrator can change. Each must be `https`, or any address on the site's own host (which is what the lab uses). The geocoder address may hold a key, so it is masked in diagnostics. CSV cells are treated as text: no formula is evaluated, and exported cells are guarded as F3 says. Uploaded files are checked by content, not name, stored under random names with `index.php` and deny rules, and deleted after 24 hours.

- **v0.2:** no new outside request and no new place where visitor data is stored (the F15 query travels in the page address's fragment, which a browser never sends, and is not stored; the Open now state is worked out on the visitor's device from its own clock). Images, icons and Leaflet files come from the site itself. Dealer pages (F14) are public pages of dealer data the owner already chose to make public; they carry no private field because they are built from the public entry. Custom fields are public only. The settings file leaves out the geocoder address. No exporter or eraser is added: no personal data tied to a person is stored. The suggested privacy-policy text is unchanged except for one line: with pages on, dealer pages are public and are listed in the site's sitemap.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the cache table, sets `perfdealer_db_version`, registers the post type. Makes no request and shows no notice. When dealers exist and the public data is empty (a reinstall after "Keep data"), it starts `DatasetJob`.
- **Upgrade:** versioned, idempotent migrations keyed on `perfdealer_db_version` (CORE C12); v0.1 is the first version.
- **Deactivate:** stops the jobs and deletes any import and export files (a stated exception to STANDARDS §5.3, because those files hold private fields and nothing would delete them while the plugin is off). Keeps everything else. A page with the block shows nothing in its place; a page with the shortcode shows the shortcode's text, as WordPress does for any shortcode whose plugin is off (the readme says so).
- **Uninstall:** deletes the dealers (posts and meta), the categories, every option, the cache table, the uploads folder and the scheduled jobs. With "Keep data" ticked, the dealers, categories and event log stay.
- **Multisite:** as §11; uninstall walks the sites 100 at a time.

- **v0.2 upgrade:** one migration keyed on `perfdealer_db_version`: adds the v0.2 settings' defaults; changes no dealer, no table and no existing setting. A site that never uses the new features behaves as v0.1 (the upgrade suite proves it).
- **v0.2 deactivate:** also flushes the rewrite rules, so the dealer pages' addresses stop answering; the search box block and shortcode print nothing, like the locator.
- **v0.2 uninstall:** the same list, with the new options, term meta and post meta included; Media Library images chosen for dealers or categories are left alone.

## 15. Open questions

1. **Leaflet's version and gzipped size.** *Answered 2026-12-24 (#43, approved by Mike): 1.9.4, the current stable release; sizes in §10.*

2. **WPML and Polylang.** *Answered 2026-12-30 (#199, the lead's recommendations, for Mike's approval in the pull request that writes them in): both are integrated in v0.3 as F18, through each plugin's documented configuration: the post type and taxonomy as translatable, the labels and custom field names as strings, and one public data file per language. Their documentation is cited in §16. It was read through search excerpts, because the pages could not be opened from the session that wrote this; the F18 build re-reads the full pages before it relies on any detail.*
3. **Tuning of the cluster rule (F13).** 50 markers and 60 pixels are judgement, not measured. *Checked at v0.2 with these numbers (2026-12-26, `map.spec`), and left at 50 and 60:* at the first "Show map" the 120-dealer fixture draws 4 clusters and no singles at both 60 and 50 pixels; 4,500 located dealers (5,000 less 1 in 10 not located) draw 7 clusters at 60 and 10 at 50, no singles. 500 markers draw in 8 ms locally (the CI limit is 100 ms).
4. **The search box on a page without the locator (F15).** It still sends the visitor there; whether to warn the owner in the block editor is left to the first user feedback.

## 16. Sources

- WP Store Locator: https://wordpress.org/plugins/wp-store-locator/ (version 3.1.2, installs, ratings by star, free features, the three paid add-ons; page copy of 2026-12-19). Last-updated 2026-11-13 from factory `research/performant-dealer-locator.md` (API, 2026-12-06).
- Agile Store Locator: https://wordpress.org/plugins/agile-store-locator/ (version 1.8.12, installs, ratings by star, free and paid features, requirements; read 2026-12-19). Last-updated 2026-11-27 from the factory research.
- WP Go Maps: https://wordpress.org/plugins/wp-google-maps/ (version 10.2.07, installs, ratings by star, free and Pro features; read 2026-12-19). Installs of 300,000+ and last-updated 2026-11-26 from the factory research.
- Low-star review themes and the linked reviews: factory `research/performant-dealer-locator.md` (191 reviews, 2026-12-06).
- OpenStreetMap tile usage policy (heavy use needs permission; access may be blocked without notice; attribution and a Referer are required; the standard tile address): https://operations.osmfoundation.org/policies/tiles/ (read through search results on 2026-12-19; the page itself could not be opened from this session).
- Nominatim usage policy (one request a second for the whole application; identify the application; cache; no autocomplete; no bulk geocoding beyond small one-off jobs): https://operations.osmfoundation.org/policies/nominatim/ and its summary at https://wiki.openstreetmap.org/wiki/Nominatim (read through search results on 2026-12-19).
- CSV format: RFC 4180, https://www.rfc-editor.org/rfc/rfc4180 (cited from the standard; not re-read on 2026-12-19).
- WPML, custom post types and taxonomies as translatable: https://wpml.org/documentation/support/language-configuration-files/register-custom-terms-types-taxonomies-as-translatable/ ; the `wpml-config.xml` file: https://wpml.org/documentation/support/language-configuration-files/ ; translation options for custom fields: https://wpml.org/documentation/support/language-configuration-files/custom-fields-translation-options/ (read through search excerpts on 2026-12-30; the pages could not be opened from this session).
- Polylang, filter reference (`pll_get_post_types`, `pll_get_taxonomies`): https://polylang.pro/documentation/support/developers/filter-reference ; the developer how-to (`pll_register_string`, strings on the admin side): https://polylang.pro/documentation/support/developers/developpers-how-to/ ; `wpml-config.xml` with Polylang: https://polylang.pro/documentation/support/developers/the-wpml-config-xml-file/ (read through search excerpts on 2026-12-30; the pages could not be opened from this session, and the excerpt for `pll_register_string` gave no signature, so the F18 build checks it against the full page).
