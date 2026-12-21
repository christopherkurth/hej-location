# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [0.3.1] - 2026-12-21

### Added

- Post list (edit.php) of enabled post types: a map marker behind the title as a post state,
  filled for a public location, outline for a private one, none without a location. The icon
  is hidden from screen readers, which read "Location (public): <place>" instead; a tooltip
  shows place and visibility. Private locations only show to users who may edit the post.
  Since WordPress 6.9 (`post_states_html`) the marker follows the title or the other states
  with a space instead of " — " or ", ". No extra queries per row (primed meta cache).
- Filter "All locations / With location / Public / Private / Without location" above the post
  list (request variable `hej_location_filter`, whitelisted), applied to the main list query
  only. Private means `geo_public` missing or not 1; foreign `geo_*` without
  `_hej_location_exact` counts as without location.

### Changed

- Compact summary of a set location (block editor panel and meta box, same component): place
  name with a map marker, below it small chips for precision (icon and level), visibility (icon
  only when public, "private" otherwise) and source (icon only). Each chip is focusable, carries
  its full text as accessible name and shows it as a tooltip; on touch devices a tap opens it.
  The photo source includes the capture time.
- "Change" is a small secondary button, "Remove location" a trash icon button with a tooltip and
  a short confirmation in place.
- Status messages ("Suggestion ready …") go only to a visually hidden live region.
- The GeoNames attribution shows only where places are searched and suggested, not in the
  summary.
- Adopted Geodata (editor "Adopt" and `wp hej-location adopt`) is stored with the new source
  `adopted` instead of `manual`. Earlier adoptions stay `manual`.
- Editor icons are copied from `@wordpress/icons` into `src-js/lib/icons.js` and drawn with
  `wp-primitives`, so no npm package is bundled.

### Fixed

- The panel and meta box title "Location" appeared in English: the German translation of the
  string was "Location"; it is now "Ort" (also the settings menu entry and the attachment hint).
- The summary no longer repeats the panel title as its own "Location" heading.

## [0.3.0] - 2026-12-21

### Added

- Location panel in the block editor (document settings) and a meta box in the classic editor,
  built from the same React components (`src-js/`, built with `@wordpress/scripts` into `build/`).
- Three ways to a location, each giving an adjustable suggestion (name, precision, public, source):
  the device position with a precision suggested from its accuracy, GPS data of the featured image
  and the images in the post, and a search of the place database (keyboard and screen reader
  friendly combobox) or coordinates by hand.
- Locations are saved with the post: in the block editor after a successful save through
  `PUT`/`DELETE hej-location/v1/posts/<id>/location`, only if changed; in the classic editor on
  `save_post` with a nonce. The helper meta `_hej_location_rev` (a counter, no location data)
  enables "Update" when only the location changed. Save errors show as editor notices.
- REST endpoints `hej-location/v1/posts/<id>/location` (GET, PUT, DELETE; `edit_post` for the post)
  and `hej-location/v1/attachments/gps` (only images with GPS data; `edit_post` per image).
- GPS from images: EXIF of the original file, converted to decimal degrees, with the capture time
  in UTC; cached in `_hej_location_gps` on upload and on first use. Hint "This image contains GPS
  data" in the attachment details.
- Meta `_hej_location_captured_at` (capture time of the photo, else time of entry).
- Adopting existing Geodata (`geo_*` without `_hej_location_exact`) in the editor ("Adopt") and with
  `wp hej-location adopt [--post_type=<type>] [--dry-run]`.
- HEJ Microblog: its own location UI is hidden where `hej_micro` is enabled; transitional reading
  of `_hej_micro_gps` through `hej_location/attachment_gps`.
- Coordinates 0/0 (both values below 0.0001°, `Location::is_null_island()`) count as no location
  everywhere: rejected by the REST endpoint (400), the meta box and the coordinate input, ignored
  in photos and filter results, never adopted (`adopt` lists them as "skipped (0/0)", the editor
  says "Existing location data is invalid (0/0)"); their `geo_*` stay untouched.
- Hooks: `hej_location/accuracy_thresholds`, `hej_location/attachment_gps` (integration hook).
- Search results carry the formatted `address` and, if found through another name, `matched`;
  reverse results carry `address` and `limited`.
- Development: `package.json` with `@wordpress/scripts`, `.nvmrc`, `eslint.config.cjs`, the lint
  workflow builds and lints the scripts. `tests/search-ranking.php` checks the search order,
  `tests/fixtures/gps.jpg` is a test image with GPS data.

### Changed

- Search order: one combined score (population, exact match, name length, locality bonus)
  instead of "exact matches first". "Rom" finds Rome (en) and Rom in Italy (de), "Mün" München,
  "Ber" Berlin.
- Reverse search with only the base data answers at most with the country (from the nearest
  region centres) and marks the result as limited. Where no locality is near, it falls back to
  the country instead of no result.
- `Provider` interface: new method `is_limited()`. `Location`: new optional parameter `captured_at`.
- Uninstall always removes the GPS cache of attachments.
- When the reverse search can only name a region or country (base data only, or no locality
  near), the precision follows the answer (never finer): in the editor suggestion, the meta box,
  `wp hej-location adopt` and "Recalculate place names" (there not while only the base data is
  loaded). The exact coordinates stay unchanged. `Place::limit()`, optional `$precision` for
  `Repository::update_name()`.

### Fixed

- Place database: a missing or invalid status no longer imports the base data. The upgrader
  imports it only when the tables are missing or empty, or when the status says `base`
  explicitly with an outdated hash and the table holds no more than base data. Otherwise the
  status is rebuilt from the tables (`base`, or `unknown` with the hint "Data status unknown –
  please update the place database"). A loaded full version is never replaced automatically.
  Before, an unknown dataset value was read as `base`, which could replace a full version.
- Lint workflow: check out with plain git instead of `actions/checkout`, which cannot fetch
  from repositories in the SHA-256 object format.

## [0.2.0] - 2026-12-21

### Added

- Local place database based on GeoNames (CC BY 4.0), shared by all sites of a network
  (`{base_prefix}hej_location_places`, `…_place_names`, created with `dbDelta()`).
- Bundled base data: countries, regions and capitals with German and English names,
  imported automatically. Bundled de/en name list for cities with 15,000+ inhabitants.
- Full version (GeoNames `cities500`, fallback `cities1000`), loaded only after consent,
  step by step with a progress bar in the browser (resumable) or via WP-CLI.
  Imports write into `_new` tables and switch over atomically; the old data stays in use until then.
- Generic job runner for batch tasks: state as option, lock with expiry, time budget per step.
- Provider interface with the default provider `geonames`: prefix search, reverse search
  (nearest locality, or its region or country), lookup by ID. Formatter for `geo_address`.
- "Recalculate place names" per site; rewrites only automatic names.
- Settings page section "Place database" with status, consent, progress, cancel, resume and reset;
  a hint when new place names come with an update. Admin notice on the dashboard and the
  settings page while only the base data is loaded, dismissible per user.
- System status: ZipArchive, writable uploads folder, `max_execution_time`.
- REST endpoints `hej-location/v1/database/*`, `/names/*`, `/places`, `/places/reverse`.
- WP-CLI commands `wp hej-location db|places|names`.
- Hooks: `hej_location/providers`, `hej_location/active_provider`, `hej_location/format_address`,
  `hej_location/place_language`, `hej_location/database_updated`, `hej_location/jobs`,
  `hej_location/job_time_budget`, `hej_location/name_updated`.
- Development: `composer build-data` (`bin/build-data.php`) builds `data/` from the GeoNames dumps.

### Changed

- Uninstall also removes the place database, its options, job states and temporary files,
  regardless of the "delete data" setting.

## [0.1.0] - 2026-12-21

### Added

- Plugin foundation with its own PSR-4 autoloader (namespace `HejChris\Location`).
- Data model: `Location` value object and the enums `Precision`, `Name_Origin` and `Source`.
- `Repository` to read, save and delete the location of a post, with rounding to the storage and output precision.
- Post meta registration for enabled post types (`_hej_location_*` and the Geodata fields `geo_*`), not exposed in the REST API.
  Existing registrations of `geo_*` by other plugins are respected.
- Settings page under Settings → Location: post types, precision, output, uninstall and system status.
  Only public post types with an admin UI are offered (without `attachment`); the same list is the whitelist when saving.
  Builder templates (`bricks_template`) are excluded by default and can be added back via `hej_location/available_post_types`.
- Uninstall routine for single sites and multisite. Location data is only removed where the site opted in.
- Hooks: `hej_location/available_post_types`, `hej_location/post_types`, `hej_location/default_settings`, `hej_location/precision_decimals`,
  `hej_location/location_saved`, `hej_location/location_deleted`, `hej_location/uninstalled`.
- German translation (de_DE).
- Development tools: PHPCS (WPCS 3), PHPStan level 6, GitHub Actions workflow.

[Unreleased]: https://github.com/christopherkurth/hej-location/compare/0.3.1...HEAD
[0.3.1]: https://github.com/christopherkurth/hej-location/compare/0.3.0...0.3.1
[0.3.0]: https://github.com/christopherkurth/hej-location/compare/0.2.0...0.3.0
[0.2.0]: https://github.com/christopherkurth/hej-location/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/christopherkurth/hej-location/releases/tag/0.1.0
