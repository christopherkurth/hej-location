# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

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

[Unreleased]: https://github.com/christopherkurth/hej-location/compare/0.2.0...HEAD
[0.2.0]: https://github.com/christopherkurth/hej-location/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/christopherkurth/hej-location/releases/tag/0.1.0
