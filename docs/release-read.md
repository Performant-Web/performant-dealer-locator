# v0.1 release read

Read at commit `36d8a69`, 2026-12-25. Issue #108.

## Result

No defect found that needed a fix in this change. Nothing in `src/` was changed.
Observations (no action needed): the dealer Categories box is a flat-tag box ("Separate tags with commas"), as WordPress shows for a non-hierarchical taxonomy; at 390 px the Display tab's Kilometres/Miles radios sit close together but are readable.

## Security read

Read against SPEC §13 and STANDARDS §3.

- **Routes** (`src/Rest.php`, registered through `Core\Rest`): only `GET /dealers` and `GET /geocode` use `open()`; the other eleven use `admin()`, whose permission callback is `current_user_can( Plugin::capability() )`. Cookie requests need the REST nonce (WordPress core). Proof: `tests/phpunit/Core/RestTest.php::test_admin_route_refuses_a_user_without_the_capability`, `SettingsRestTest::test_a_subscriber_gets_403_and_a_visitor_401_and_nothing_is_saved`, `tests/e2e/org/security.spec.ts`.
- **Form handler**: the one `$_POST` reader is `Admin\DealerEditor` (nonce, `edit_post` capability, unslash, per-field sanitising). `$_GET` is read only for `tab` (whitelisted), `post_type` and `perfdealer_location` (`sanitize_key`).
- **SQL**: every query with a variable uses `$wpdb->prepare`; the unprepared ones take only table names built from `$wpdb->prefix`. Uninstall's option delete uses `esc_like`.
- **Outbound**: the only HTTP call is `Core\Http` (`wp_safe_remote_get`, timeout, size cap), used by `Geocoder`.
- **Multisite**: `Lifecycle` walks sites for activate and uninstall (`for_each_site`, 100 at a time); the PHPUnit multisite run is part of `bin/check --gate`.
- **WP-CLI**: `Cli` commands act as the owner by design (SPEC §8); covered by `tests/phpunit/CliTest.php`.

## "Must never" (SPEC §6)

| # | Line | What proves it |
| --- | --- | --- |
| 1 | Nothing to another host before "Show map" | `tests/e2e/locator.spec.ts` "no request to the data or another host before interaction"; `tests/e2e/privacy.spec.ts` "load, search and Use my location stay on the site; Show map adds only the tile host"; `tests/e2e/org/no-outbound.spec.ts`; `address-search.spec.ts` "typing makes no request…" |
| 2 | No Google | `grep -ri google src assets performant-dealer-locator.php`: only the plugin description ("No Google key") and a user-agent test inside Leaflet's own code. No Google URL anywhere. |
| 3 | No private field published | `tests/e2e/private-fields.spec.ts` (three tests: `GET /dealers`, page HTML with and without JavaScript); `DatasetTest`; `Front/LocatorTest::test_noscript_list_is_capped_and_has_no_private_field`, `test_lab_fixture_prints_no_private_field_for_any_dealer`; `ExportTest` (export is admin-only, see F3 row) |
| 4 | No bulk or typing geocoding | `LookupJobTest::test_150_dealers_look_up_the_first_100_paced_and_build_once`, `test_a_limit_narrows_the_run_and_never_widens_it`; `GeocodeRestTest::test_geocode_allows_30_calls_a_minute_and_a_gap_of_1_5_seconds`; `address-search.spec.ts` |
| 5 | No unbounded work | Import, export, dataset and lookup are `Jobs\*` classes run in batches (`Core\Jobs`); `Import\RunnerTest::test_cap_skips_extra_new_dealers`; `DealerTypeTest::test_cap_counts_only_published`; `GeoCacheTest` cap tests; `CleanupJobTest::test_no_more_than_1000_files_are_deleted_per_run` |
| 6 | Nothing contacted before the owner asks | `tests/e2e/fresh-install.spec.ts` "activation and every tab ask nothing of the owner and send nothing off the site"; by hand: activation after uninstall below made no request (the stack's request logger shows none) |
| 7 | Import never changes or deletes unnamed dealers | `Import\RunnerTest::test_delete_missing_trashes_keyed_dealers_only_when_ticked`; `CliTest::test_delete_missing_without_a_key_column_warns_and_changes_nothing` |

## Parity table (SPEC §4), v0.1 rows

| Row | What proves it |
| --- | --- |
| OpenStreetMap, no key | `map.spec.ts` "nothing loads before the press; then Leaflet, the lab tiles…" |
| Any raster tile provider through the tile address | `map.spec.ts` (lab tile server); Display tab setting, seen by hand |
| Up to 5,000 dealers | `dealer-editor.spec.ts` "at the cap…"; `DealerEditorTest::test_cap_blocks_publishing_and_restoring`; `StatusTest::test_cap_is_amber` |
| Search by address (opt-in) | `address-search.spec.ts`; `GeocodeRestTest` |
| Postcode, city, region, country, name, current location | `locator.spec.ts` (postcode with distances, Use my location, refused position); `Front/LocatorTest`; by hand (m5v) |
| Radius, max results, categories | `Front/LocatorTest`; Display tab seen by hand |
| Sort by distance, else name | `locator.spec.ts`; by hand (0 km, then 8.2 km) |
| Whole-country, nearest fallback, country restriction | `lookup.spec.ts` "finds the three dealers and then offers no more"; `Front/LocatorTest` |
| Result count | `Front/LocatorTest`; Display tab |
| Directions links | `locator.spec.ts` "…with distances and Directions"; by hand |
| Address, phone, email, URL, hours, categories | `dealer-editor.spec.ts` "saves every field…"; by hand (editor at 390 px) |
| Draggable pin or manual coordinates | `map.spec.ts` "the editor's Place on map… dragging the pin…" |
| Numbered markers, info on click | `map.spec.ts` |
| Translatable labels, accessibility, RTL | `Front/LocatorTest`; axe criterion is in the locator specs; RTL not checked by hand |
| No consent tool needed; server-side geocoding | `locator.spec.ts`, `privacy.spec.ts`, `GeocodeRestTest` |
| One block and one shortcode | `embed.spec.ts` "the block and the shortcode each render the locator", "two shortcodes…"; `Front/EmbedTest` |
| Filters in §9 | `grep apply_filters src`; not each one exercised by hand |
| CSV import, export, update (free) | `import.spec.ts` "imports the template, refuses a non-CSV and exports"; `Import/*Test`; `ExportTest`; by hand: export then `import --dry-run` gave Added 0, Updated 0, Unchanged 3, Skipped 0 |

## Used by hand

Dev site, Chromium through devtools, 1280 px and 390 px, logged in as admin. Console showed only the one `ERR_NAME_NOT_RESOLVED` (admin-bar avatar, no network). Dealers were added through PHP (`wp eval`) rather than typed into the editor: three Canadian dealers with postcodes M5V 2T6, M4C 1A1 and V6B 1A1, coordinates and phones; then `wp performant-dealers rebuild`; a page with `[performant_dealer_locator]` was created.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Activate | Active, no notice, no request (stack was already active; re-activated after uninstall: no notice) | not separately viewed |
| Locator: search "m5v" | not viewed at this width by hand (covered by `locator.spec.ts`) | Form, then results: Harbourfront Bikes 0 km with phone, Directions, "Show on map"; Danforth Cycle 8.2 km. Nothing cut off. The theme's floating search button overlaps the third result's lower right corner; it is the theme's, not ours. |
| Dealers tab | not viewed | Green status "3 dealers listed. Data last built…", counts table fits, three buttons wrap. "Look up missing locations" absent because none are missing (as SPEC). |
| Import and export tab | Import form, template link, Export button, a Download link for the finished file. Fine. | Form and notes wrap, nothing cut off. No tables on this screen. |
| Display tab | not viewed | All fields stack; country multi-select is short but usable; nothing cut off. |
| Dealer editor (edit) | not viewed | Single column, every field and the Place on map / Find on map buttons reachable; import key `d5` shown for a dealer that was added without one. |
| Export / re-import | CLI: export 3 dealers, dry-run import: 3 unchanged | n/a |
| Deactivate, then uninstall (`wp plugin uninstall --skip-delete`) | Afterwards: 0 options matching `perfdealer`, 0 dealer posts, no `perfdealer` tables. The page with the shortcode was left (it is the owner's content). | n/a |

Nothing was seen to move while loading. Tables: the Dealers tab count table is the only one; it fit at 390 px.

## Not checked

- No new Playwright script was run; the by-hand pass used the devtools browser. Existing specs were not re-run beyond `bin/check`.
- Not viewed by hand: locator and screens at 1280 px other than the Import tab; the map with real tiles (no network); "Use my location"; address search against a live geocoder; "Find on map" against a live geocoder; the dealer editor typed into by hand; import through the upload form in the browser (CLI used); multisite by hand; Elementor and the classic editor; RTL; screen reader use.
- Filters (SPEC §9) were not each exercised.

## Real WPML and Polylang (F18, by hand, not in CI)

The lab's Polylang is a stand-in (`tests/fixtures/dealer-lab/polylang-lab.php`); at the release gate, check each real plugin on a site with two languages:

1. Install and activate Polylang (then, on another site, WPML) with two languages; translate two dealers and leave a third without a translation.
2. Put the locator on a page and its translation. In each language, search: the locator lists only that language's dealers, and nothing from the other language.
3. The third dealer's page (dealer pages on) answers 404 in the language it has no translation in.
4. Translate a label in the plugin's string screen (such as "Search"): the translated label shows on the locator.
5. With WPML, confirm `wpml-config.xml` is read from the plugin's folder (the dealer type and category show as translatable).
6. Deactivate the multilingual plugin: after one rebuild every dealer is listed and none changed.
