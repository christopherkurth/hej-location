# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- Lint workflow: check out with plain git instead of `actions/checkout`, which cannot fetch
  from repositories in the SHA-256 object format.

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

[Unreleased]: https://github.com/christopherkurth/hej-location/compare/0.1.0...HEAD
[0.1.0]: https://github.com/christopherkurth/hej-location/releases/tag/0.1.0
