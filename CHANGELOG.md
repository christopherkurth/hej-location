# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.4] - 2026-12-30

Second release after the review of the WordPress.org Plugins Team. **Breaking:** the prefix is now
`hejlocation_`. Existing sites need `bin/migrate-prefix.php` once, in one go with the update; see
"Update from 1.0.3 or older" in `README.md`. The plugin has no aliases and no code for the old names.

### Security

- Post list: the location filter (with the choices "Public" and "Private") and its query now need the
  capabilities to edit other people's posts and published posts of the post type. Before, authors
  and contributors could find out which posts of others have a private location. "At a Glance"
  counts private locations only for the same users.
- Classic meta box: the nonce belongs to one post. Nonce, permission and post type are checked one
  after the other before any data is read.

### Changed

- **Breaking:** new names, same meaning:

  | Up to 1.0.3 | Since 1.0.4 |
  |---|---|
  | Hooks, options, site options, transients `hej_location_…` | `hejlocation_…` |
  | Meta `_hej_location_…` | `_hejlocation_…` |
  | Tables `{base_prefix}hej_location_…` | `{base_prefix}hejlocation_…` |
  | Shortcodes `[hej_location_map]`, `[hej_location_current]` | `[hejlocation_map]`, `[hejlocation_current]` |
  | Functions `hej_location_map()`, `hej_location_schema_place()` | `hejlocation_map()`, `hejlocation_schema_place()` |
  | REST field `hej_location` in `wp/v2` | `hejlocation` |
  | Namespace `HejChris\Location` | `HejChris\HejLocation` |
  | Constants `HEJ_LOCATION_…` | `HEJLOCATION_…` |
  | JavaScript globals `hejLocation…` | `hejlocation…` |
  | Script and style handles `hej-location-…` | `hejlocation-…` |

  Unchanged: slug, text domain, REST namespace, WP-CLI command, block names, CSS classes, Bricks
  elements and dynamic tags `{hej_location…}`, `geo_*`.
- The functions of the plugin are no longer wrapped in `function_exists()`.
- Bundled data only as `.json` and `.txt`: `map-countries.json` (run-length encoded, checked when it is
  read) instead of `map-countries.raster`; `places-base.txt` and `names-cities15000.txt` instead of
  `.tsv`. Same content.
- `CHANGELOG.md` is no longer in the release ZIP; `readme.txt` has the short version.

### Fixed

- Place database: the index `lang_search` is shorter (`search_key(180)`), so the tables can also be
  created where an index may have only 767 bytes. Search results do not change.
- The schema version is stored only after both tables and all columns were checked. If the database
  server refuses to create, fill or switch the tables, nothing is printed and nothing is retried on
  every request: the tab "Place database" shows the message of the database and "Try again", REST and
  WP-CLI name it too, and existing tables stay as they are.

### Added

- `bin/migrate-prefix.php` (development only, not in the ZIP): moves the data of 1.0.3 and older to
  the new names. Dry run by default, per site or network, safe to run twice, with a comparison of the
  figures before and after.
- Tests `map-data.php`, `list-filter.php`, `schema-failure.php` and `migrate-prefix.php`.

## [1.0.3] - 2026-12-29

Security release after the review of the WordPress.org Plugins Team. Requires WordPress 6.8. On
multisite, only network administrators can now load, update or reset the place database. No post
data changes on update; maps and figures from older versions are discarded once per site.

### Security

- Contradicting `geo_public` fields: a location is public only if there is a `geo_public` of `1`
  and none with another value. The dot map treated a post with `0` and `1` as public. One rule
  (`Location\Visibility`) now serves the repository, the map, the statistics, the post list
  filter, adoption and the ActivityPub integration.
- Duplicated `geo_latitude`, `geo_longitude`, `geo_address` or `_hej_location_precision` fields:
  the map and the statistics read the first one, like every other output, and count the post once.
  Posts whose stored location cannot be read are no longer on the map.
- A `geo_*` field that gets another name (custom fields box, XML-RPC) now renews the map at once.
- Place database on multisite: `database/start`, `step`, `cancel` and `reset` need
  `manage_network_options` (`Database\Access`); on a single site still `manage_options`.
- Current location: besides the post author, the logged-in user and everyone recorded in the new
  field `_hej_location_set_by` must be allowed to set it. Recorded is who last saved the location
  or changed "Use as current location", and anyone without the permission who schedules the post or
  changes its `geo_*` fields (for example in the custom fields box). So a scheduled post cannot be
  used to get around the check. Emptying the current location works for everyone who may edit the
  post, as before.
- The plugin's own meta fields (`_hej_location_*`, except the change counter of the block editor)
  can no longer be written as custom fields through XML-RPC. Tools that did so must use the REST
  route `posts/<id>/location`.

### Changed

- Requires WordPress 6.8 or later. WordPress loads the bundled German translation itself;
  `load_plugin_textdomain()` is gone. Known limit: up to WordPress 7.1, a network-activated plugin gets
  the bundled translation only for its JavaScript; the rest stays English until a language pack from
  WordPress.org is installed. WordPress 7.2 and plugins activated per site are not affected.
- Tab "Place database" without the permission: the state of the database and a note that the network
  administrator manages it, no buttons to change it.
- The hint to load the full place database appears only on the settings page of the plugin, no
  longer on the dashboard, and only for users who can load it.
- The map and the statistics read their data in one pass over the post meta, which is also faster.
- Privacy tools: the export names how many posts record the user in `_hej_location_set_by`; an
  erasure keeps these records and says so; the suggested policy text mentions them.
- readme.txt: new short description and introduction, multisite FAQ. The installation steps no
  longer say that cities with 15,000 inhabitants are known without the full place database.

### Added

- Checks for the points above: `tests/visibility.php`, `tests/database-permissions.php` and
  `tests/current-permissions.php`.

## [1.0.2] - 2026-12-22

Corrections to texts for the WordPress.org submission. Several texts said that exact coordinates
are never published. That is the default, but not a rule: the output precision "Exact" can be
chosen as the default in the settings or for a single post, and then the public outputs of a
public location carry its coordinates to six decimals. Only texts change: no changes to behaviour
or data on update.

### Fixed

- The suggested privacy policy text no longer says the exact coordinates are "never shown". It
  now says that a public location is shown at the precision chosen for it (by default the town)
  and that exact coordinates are only published with the precision "Exact". Site owners who copied
  the old text into their privacy policy should check it. German translation updated.
- readme.txt: the FAQ "Are exact coordinates ever published?", the short description and the
  description now describe the default (Locality) and when exact coordinates go out; the section
  Privacy names the default output precision.
- The help text of "Precision" in the block editor and the classic meta box said "The exact
  coordinates are never shown." It now says that "Exact" publishes the exact coordinates if the
  location is public. The dashboard widget for the current location keeps the old text, which is
  right there: the current location only goes out as a name and grid positions. The component
  `Suggestion` chooses the text by a new prop `context` (`post` or `current`). German translation
  updated.
- README.md: the introduction, the table of the public package, the REST row and the section
  Privacy say the same; the status line names 1.0.2.
- Code comments (`Public_Location`, `Meta_Registry`, `Post_Field`, the editor store) and CLAUDE.md:
  what is never output is `_hej_location_exact`; public output uses `geo_*` at the output
  precision, which is exact only if "Exact" is chosen.

### Added

- readme.txt: a section "Source code" that points to the human-readable JavaScript source in
  `src-js/` of the public repository and how to build `build/` (`npm ci`, `npm run build`).

## [1.0.1] - 2026-12-22

Adjustment to HEJ Microblog, which is now a standalone plugin instead of a theme module. From
1.0.0-beta.2 on, HEJ Microblog names its hooks and functions `hej_microblog_…`; its post type
`hej_micro`, meta fields and options stay. Without this update HEJ Location no longer hides
HEJ Microblog's location UI there, which can write exact coordinates into `geo_*`. No data
changes on update.

### Fixed

- HEJ Location hides HEJ Microblog's location UI through the new filter
  `hej_microblog_location_ui` as well as the old `hej_micro/location_ui`.
- The GPS bridge for photos of micro posts reads `hej_microblog_get_attachment_gps()` first, then
  the old `hej_micro_get_attachment_gps()`, then the meta `_hej_micro_gps` as before.

### Changed

- The GPS bridge on `hej_location_attachment_gps` runs last (priority `PHP_INT_MAX` instead of 20)
  and still answers only if nobody did, so HEJ Microblog's own answer wins once it serves the
  filter itself, whatever its priority.

### Deprecated

- Support for the old names `hej_micro/location_ui` and `hej_micro_get_attachment_gps()` is
  transitional and goes once HEJ Microblog 1.0.0 is released.

## [1.0.0] - 2026-12-22

The first stable version. From here on, the plugin follows Semantic Versioning for its public
interface: hooks (`hej_location_…`), the PHP API, the REST routes, shortcodes, blocks and the
meta fields. No data changes on update from 0.10.0.

### Summary

- Locations for posts of any enabled post type: block editor panel and classic meta box, from
  the device, from photo GPS, from the local place search or as coordinates; adoption of existing
  Geodata.
- Privacy first: storage and output precision (exact, locality, region, country), private unless
  marked public, exact coordinates never leave the site; one source for everything that goes out
  (REST field, microformats, Schema.org through SEOPress, ActivityPub).
- Local place database from GeoNames (base data bundled, full version on request), shared by the
  network; no external requests otherwise.
- Current location per site with follow model for multisite, dashboard widget and shortcode.
- Dot maps as SVG with country borders, legend, colours and a live current location; blocks,
  shortcodes, classic widgets and Bricks elements and tags.
- Statistics with an admin map, "At a Glance", cleanup tools with dry run, privacy policy text,
  personal data export and erasure, WP-CLI commands.

### Added

- SQLite is caught cleanly: on WordPress with SQLite (SQLite Database Integration, WordPress
  Playground) the place database is switched off as a whole (`Database\Engine`). No tables, no
  import or swap, the REST routes `database/…` and `names/…` are not registered, the WP-CLI
  commands `db`, `places` and `names` stop with a clear message, place search and reverse search
  answer empty without an error. The tab Place database and the system status say "The place
  database needs MySQL or MariaDB. SQLite will be supported in one of the next versions."
  Coordinates by hand, maps, the current location and everything else work. Filter
  `hej_location_place_database_supported` may only switch the place database off.
- `readme.txt`: requirements (MySQL 5.7+ or MariaDB 10.3+ for the place database) and an FAQ entry
  on SQLite and the WordPress Playground.

### Known limitations

- No place database on SQLite yet (planned for one of the next versions): places are not found by name and
  coordinates get no automatic place name there.

## [0.10.0] - 2026-12-22

### Changed

- **Breaking:** every hook of the plugin is renamed from `hej_location/…` to `hej_location_…`
  (slash → underscore, the rest of the name unchanged). There are no aliases for the old names;
  code that hooks into HEJ Location must use the new ones. Hooks of other code (`hej_micro/…`,
  WordPress, Bricks, SEOPress, ActivityPub) keep their names. The integration filter for HEJ
  Microblog is now `hej_location_attachment_gps`; HEJ Microblog does not use it yet, only the
  bridge in `Integration\Microblog`. Plugin Check no longer reports the hooks as not prefixed, and
  PHPCS needs no extra word delimiter for them.

  | Old name (up to 0.9.0) | New name (since 0.10.0) | Type |
  | --- | --- | --- |
  | `hej_location/accuracy_thresholds` | `hej_location_accuracy_thresholds` | filter |
  | `hej_location/active_provider` | `hej_location_active_provider` | filter |
  | `hej_location/attachment_gps` | `hej_location_attachment_gps` | filter |
  | `hej_location/available_post_types` | `hej_location_available_post_types` | filter |
  | `hej_location/caches_flushed` | `hej_location_caches_flushed` | action |
  | `hej_location/current_capability` | `hej_location_current_capability` | filter |
  | `hej_location/current_cleared` | `hej_location_current_cleared` | action |
  | `hej_location/current_photo_window` | `hej_location_current_photo_window` | filter |
  | `hej_location/current_publish_window` | `hej_location_current_publish_window` | filter |
  | `hej_location/current_text` | `hej_location_current_text` | filter |
  | `hej_location/current_updated` | `hej_location_current_updated` | action |
  | `hej_location/database_updated` | `hej_location_database_updated` | action |
  | `hej_location/default_settings` | `hej_location_default_settings` | filter |
  | `hej_location/format_address` | `hej_location_format_address` | filter |
  | `hej_location/job_time_budget` | `hej_location_job_time_budget` | filter |
  | `hej_location/jobs` | `hej_location_jobs` | filter |
  | `hej_location/location_deleted` | `hej_location_location_deleted` | action |
  | `hej_location/location_saved` | `hej_location_location_saved` | action |
  | `hej_location/map_border_style` | `hej_location_map_border_style` | filter |
  | `hej_location/map_continents` | `hej_location_map_continents` | filter |
  | `hej_location/map_density` | `hej_location_map_density` | filter |
  | `hej_location/map_level` | `hej_location_map_level` | filter |
  | `hej_location/map_points` | `hej_location_map_points` | filter |
  | `hej_location/map_svg` | `hej_location_map_svg` | filter |
  | `hej_location/name_updated` | `hej_location_name_updated` | action |
  | `hej_location/place_language` | `hej_location_place_language` | filter |
  | `hej_location/post_location_html` | `hej_location_post_location_html` | filter |
  | `hej_location/post_types` | `hej_location_post_types` | filter |
  | `hej_location/precision_decimals` | `hej_location_precision_decimals` | filter |
  | `hej_location/providers` | `hej_location_providers` | filter |
  | `hej_location/public_location` | `hej_location_public_location` | filter |
  | `hej_location/schema_place` | `hej_location_schema_place` | filter |
  | `hej_location/uninstalled` | `hej_location_uninstalled` | action |
  | `hej_location/use_current_changed` | `hej_location_use_current_changed` | action |

- `.wordpress-org/README.md` lists only what is still missing (banner and screenshots); the icons
  (`icon.svg`, `icon-128x128.png`, `icon-256x256.png`) are in place.
- README: new section "Releasing to WordPress.org (manual SVN)".

### Removed

- The prepared job `wporg-deploy` in `.github/workflows/release.yml` and its use of the secrets
  `SVN_USERNAME` / `SVN_PASSWORD`. Releases go to WordPress.org by hand through SVN; the GitHub
  release is unchanged.

## [0.9.0] - 2026-12-22

### Added

- Country borders on the dot map, with no new map data (the country raster knows the country of
  every cell), in two styles chosen by the dot spacing (`Grid::GAP_MAX_KM`, 30 km at the middle of
  the frame):
  - **gap** where dots are close (maps of a few countries, `auto` around them): the dots at a
    border are left out, so neighbouring countries stand apart like puzzle pieces;
  - **shade** where a dot stands for tens of kilometres (Europe, the world): no dot is left out,
    the dots at a border are drawn a little darker (second land path with the class `is-border`,
    CSS variable `--hej-location-map-border`, by default mixed from the land colour: darker in the
    light scheme, lighter in the dark one). A gap there ate small countries, broke the map into
    confetti and merged places (world 6 → 4 dots, Europe 10 → 8).
  Measured spacing (coarse / normal / fine): DE,AT,CH 17.8 / 12.6 / 8.9 km, `auto` around Germany
  22.0 / 15.6 / 11.0 km, Europe 73 / 51 / 36 km, world 396 / 280 / 198 km; 30 km lies in the empty
  band between them. Filter `hej_location/map_border_style` (`auto`, `gap`, `shade`; gets the map
  arguments).
- Which dots form the border, in both styles (`Map\Borders`): where two land dots of different
  countries touch (all eight neighbours, so a diagonal border gets the same width as a straight
  one), the dot of the country with more dots in the frame gives way, so the border is one dot wide
  and on one side. Small countries keep their dots, every country keeps at least one; a country too
  small for a dot of its own (Vatican, San Marino, Monaco, Liechtenstein, Andorra) takes over the dot
  at its place, at the coast the nearest one of a country it borders, if that one can spare it. Sea
  is no border; countries without an ISO code count as their own; a map of one country has no inner
  borders. Part of the grid cache (key with the asked style).
- One switch "Show country borders" (default on, also for maps saved before): renderer argument and
  shortcode attribute `borders`, block attribute `borders` (Inspector), Bricks control (a Yes/No
  select: Bricks drops an unticked checkbox, so "off" could not be told from an older element),
  classic widget, a small toggle button next to the frame switcher of the statistics map, `wp
  hej-location map render --no-borders`. The statistics map reads the state only from the query
  (`borders=0` off, missing or any other value on); the frame links keep it, the toggle keeps the
  frame and links to the opposite state, `aria-pressed` follows. The whole switcher lies above the
  map's figure, which shares its grid row, so every button takes clicks in both states. The effective style is part of every map cache key, so the
  live update of the current location keeps finding its map.
- `tests/borders.php` (`wp eval-file … --use-include`): auto chooses the expected style at every
  density; gap: no countries touching, every country keeps a dot, Liechtenstein, Luxembourg and
  Andorra on the map of Europe, DE/PL and DE/CH as gaps, no place located into a gap; shade: no dot
  removed, the shaded dots are exactly the gap dots, small countries keep an unshaded dot, places on
  the same dots as without borders.
- `tests/stats-links.php` (`wp eval-file … --use-include`): every combination of `region` (missing,
  auto, europe, world, invalid) and `borders` (missing, 1, 0, invalid) gives the expected frame and
  toggle links, `aria-pressed` and the map drawn with that state.

### Changed

- With gaps, places, the current location and the admin map use only the dots that remain and
  prefer a dot of their own country within reach, so a place at a border stays in its piece and no
  highlighted dot lies in a gap. With shade they sit exactly as without borders.
- `map render` also prints the border style and the numbers of border gaps and border dots.
- Map sizes (normal density, borders on / off): world (shade) 2,993 dots, 23.7 / 23.3 KB; Europe
  (shade) 2,978 dots, 24.6 / 24.2 KB; `country:DE,AT,CH` (gap) 2,915 / 2,985 dots, 23.5 / 23.9 KB;
  `auto` (gap) 3,001 / 3,042 dots, 24.6 / 24.8 KB. Without borders the maps are byte for byte those
  of 0.8.0.

## [0.8.0] - 2026-12-21

### Added

- Tab "Statistics" (Settings → Places & Location, `manage_options`, no form): published posts with a
  location per enabled post type ("8 of 228"), public and private; number of countries; top 5
  places and countries, public and private apart. One aggregation query per site
  (`Stats\Statistics`), cached in `hej_location_stats` with the map revision. Two columns: the
  figures left, the map with its legend right and sticky while scrolling; one column below about
  1200 px. A small button group next to the legend chooses the frame (Automatic, Europe, World) through
  `?region=` (whitelist, plain links, no JavaScript needed).
- Admin mode of the dot map (`Map\Renderer::render_admin()`, only in the tab Statistics): private
  places as dashed rings, mixed places as a dot with a ring, with a legend for the shapes. Own cache
  prefix `hej_location_map_admin_`, no live update, no `hej_location/map_svg` filter; not reachable
  through shortcode, blocks or elements. Only output coordinates (`geo_*`).
- "At a Glance" on the dashboard: "8 posts with a location" and "4 countries" (public and private
  summed, no place names) for users with `edit_posts`, linked to the tab Statistics with
  `manage_options`, with Dashicons like core's entries. Setting "Show in “At a Glance”" (tab
  General, `glance`, default on).
- Cleanup tools in the tab Advanced, each with a dry run first: invalid 0/0 Geodata on posts
  without a HEJ Location location, duplicated location meta (equal values merged, `geo_public` →
  the restrictive 0, other conflicts only reported), caches (maps, points, grids, statistics,
  name of the current location, `_hej_location_parts`). The real run needs the token of the dry
  run. REST `hej-location/v1/cleanup/…`, WP-CLI `wp hej-location cleanup
  <null-island|duplicates|caches|all> [--dry-run] [--all-post-types] [--yes]`, action
  `hej_location/caches_flushed`.
- Privacy: suggested text for the privacy policy guide; personal data export of the current
  location the user set on the current site (with a note on the user's posts with a location) and
  erasure of it. Post locations stay with their posts.
- `readme.txt` for WordPress.org, with "External services" (GeoNames download) and credits.
- Release workflow `.github/workflows/release.yml` for tags `major.minor.patch`: version check
  (`bin/check-version.sh`), build, ZIP by `.distignore` (`bin/build-release.sh`, `composer
  release`), GitHub release with the changelog section, pre-release below 1.0.0. A WordPress.org
  deploy job is prepared and runs only from 1.0.0 with the SVN secrets; `.wordpress-org/` for the
  plugin page images.
- Lint workflow: job `plugin-check` with `WordPress/plugin-check-action` on the release folder.

### Changed

- The menu entry below Settings is named "Places & Location" (translatable, de_DE "Orte &
  Standort"), like the author's other plugins with descriptive names. The page heading stays
  "HEJ Location"; the slug and every link to the page are unchanged.
- Bundled data is stored unpacked (`data/places-base.tsv`, `data/names-cities15000.tsv`,
  `data/map-countries.raster`), as WordPress.org allows no compressed files in a plugin; the ZIP
  stays about 0.6 MB. The content is unchanged: `data-info.json` lists the earlier hashes
  (`previous_sha256`), so no reimport or "new names" hint follows.
- "Recalculate place names" finds its posts with a direct query and an ID cursor instead of
  `WP_Query` with `suppress_filters`, so query filters (for example of multilingual plugins) can
  neither hide posts nor trip Plugin Check.
- `wp hej-location map flush` also deletes the cached maps; the uninstaller removes the statistics
  and the cleanup job states too. One class (`Cleanup\Caches`) knows all caches.

## [0.7.0] - 2026-12-21

### Added

- One source for everything that leaves the site: `Location\Public_Location::for_post()` returns
  `name`, `place`, `region`, `country`, `country_code`, `precision`, `latitude`, `longitude`, or
  `null`. Only a HEJ Location location on an enabled content type, `geo_public` = 1, published, no
  password. Coordinates only at the output precision (`geo_*`), none at precision country. Cached
  per request. Filter `hej_location/public_location`, which may only reduce (enforced).
- REST: field `hej_location` on `wp/v2` for the enabled content types (contexts `view`, `embed`,
  `edit`, with schema, read-only; also with `_fields=hej_location`). Still no exact coordinates in
  `wp/v2`.
- Microformats: the block "Post location" (block and Bricks element) marks the name as
  `p-location h-adr` with hidden `p-locality`, `p-region`, `p-country-name`, `p-latitude`,
  `p-longitude` where allowed. The Bricks tag `{hej_location}` stays plain text. Test script
  `tests/microformats.php` with the new dev dependency `mf2/mf2`.
- Schema.org: `contentLocation` (`Place` with `PostalAddress` and `GeoCoordinates`) in the Article
  schemas of SEOPress PRO (automatic and manual), on single views, only with the setting
  "Schema.org". No JSON-LD of its own; other SEO plugins and themes use
  `hej_location_schema_place()` and the filter `hej_location/schema_place`.
- ActivityPub: `location` of federated posts from the package (`{ type: Place, name, latitude,
  longitude }`, country precision without coordinates, private → none). Foreign `geo_*` on enabled
  content types only go out with `geo_public` = 1, published, no password and coordinates other
  than 0/0. The content of posts is not changed.

## [0.6.1] - 2026-12-21

### Fixed

- A checkout without `npm run build` no longer breaks static analysis: PHPStan failed on the
  `require` of `build/blocks.asset.php`, which CI only creates after PHPStan. All `build/*.asset.php`
  files are now read through one helper (`Editor\Build`) with a path built from the entry point
  name. Without a build, the editor panel, meta box, dashboard app and blocks are skipped instead
  of failing, and users with `manage_options` see a short notice "build missing – run
  `npm run build`" (only with `WP_DEBUG` or when the plugin runs from Git; the release ZIP always
  contains `build/`).

## [0.6.0] - 2026-12-21

### Added

- Blocks `hej-location/map`, `hej-location/current` and `hej-location/post-location` (apiVersion 3,
  dynamic, category Widgets, `blocks/*/block.json`, editor script `build/blocks.js`). The render
  callbacks only map attributes to the existing renderers (`Blocks\Blocks`); the editor preview
  uses `ServerSideRender` through the same callbacks, so it never shows a private location. The map
  block offers the section (world, continent, countries with a searchable multiple selection in the
  site language, automatic), density, content types, legend, current location, label and colours
  from the theme palette (stored as `var(--wp--preset--color--…)`). `post-location` uses the block
  context `postId`, so it works in a query loop and in templates.
- Post location (`Location\Post_Renderer`): map marker (optional) and place name at the output
  precision, formats "as in the settings", "Place, Country" and "Place, Region, Country" (a typed
  name always stays as typed). Nothing at all, not even an empty container, without a location, for
  a private one or while the post needs its password. Filter `hej_location/post_location_html`.
- Place parts (`Location\Place_Parts`): place, region and country of a post, looked up exactly
  like the automatic name (reverse search on `_hej_location_exact` at the output precision, limited
  by `Place::limit()`), so they always match `geo_address`; never finer than the output precision.
  Cached in the post meta `_hej_location_parts` (one entry, overwritten when coordinates, precision,
  language or data change); filled when a location is saved or adopted and by "Recalculate place
  names", which now also updates the parts of typed names.
- Bricks (only with Bricks as theme): elements "Dot map", "Current location" and "Post location" in
  the category "HEJ Location" (colour controls, typography for the text elements, re-initialised in
  the builder through `$scripts`), and the dynamic tags `{hej_location}` (optionally
  `{hej_location:locality_region_country}`), `{hej_location_place}`, `{hej_location_region}`,
  `{hej_location_country}`, `{hej_location_country_code}` and `{hej_location_current}`. Only public
  locations, otherwise an empty string; the loop post inside a query loop.
- Classic widgets "HEJ Location: Dot map" and "HEJ Location: Current location" for themes with
  classic widget areas (same options without colours); hidden from the Legacy Widget block, the
  block widget editor offers the blocks.
- Map colours: arguments `land`, `accent`, `current_color` (shortcode, `hej_location_map()`,
  blocks, Bricks; whitelisted by `Map\Colors`) as CSS variables on the map. The four dot levels are
  derived from the accent with `color-mix()` towards the land colour (class `has-accent`);
  `--hej-location-map-dot-1` … `-4` still win.
- Legend (argument `legend`, off by default): "1 · 2–3 · 4+ posts" from the real limits of the map
  (`Map\Renderer::legend_ranges()`), plus "current location" while it is drawn; text, not only
  colour.
- Live current location on maps: `GET hej-location/v1/map/current?map=<key>` (public, `max-age=60`)
  answers with the grid position in viewBox units and the name, never coordinates. Only maps a page
  has rendered are known (the key is the md5 of the map transient, which now also stores its
  arguments); `map.js` moves, adds or removes the dot, also on a cached page.
- `window.hejLocationMapInit()` and `window.hejLocationCurrentInit()` set up maps and current
  location elements added later (page builders); both are idempotent.
- WP-CLI `map render`: `--legend`, `--land`, `--accent`, `--current_color`.

### Changed

- Dashboard widget "Update location": "Settings" sits in the widget header like core's "Configure"
  (`postbox-title-action`, `edit-box`; only with `manage_options`; screen readers hear "Settings for
  “Update location”"); the link at the bottom right is gone. It is added to the meta box title after
  registering, so Screen Options keeps the plain widget name.
- Dashboard widget "Update location" sized and styled like core's widgets: an action bar on top
  (core's divider) with two compact buttons "My location" and "Search for a place" that open their
  way directly, and the trash apart at the end (tooltip, confirmation); while a suggestion is open
  the bar holds "Save" and "Cancel". Below it the place info in a subtle box (name 14 px with map
  marker, smaller chips for status, precision and source, muted origin line), then "Also applies
  to: …". The empty state shows the same bar and "No current location is set." instead of two large
  buttons. Touch devices (`pointer: coarse`) get 44 px targets, devices without hover always see the
  "Settings" link. Muted text uses core's `#646970` for 4.5:1 on the box.

### Fixed

- Relative times in the dashboard widget use the plugin's own strings instead of
  `humanTimeDiff()`, which gave "vor eine Stunde" in German; the German translation now says "vor
  einer Minute / Stunde", "vor einem Tag". The front end script gets the same one-unit texts
  (`data-time-one`), so a live update does not switch to Intl's "vor 1 Stunde".
- Date line: maps other than the world are centred on their own middle (`Projection` with a
  western meridian, `Region::west()`, `Region::arc()` for the shortest arc of longitude), so
  Oceania (now up to 165° W), Fiji and Tonga and `auto` maps across 180° stay in one piece. The
  main area of a country is measured around the date line (`bin/build-map.php`): Fiji, New Zealand
  (Chatham Islands) and Russia (Chukotka) have their full bounding box in `data/map-info.json`.

## [0.5.0] - 2026-12-21

### Added

- Dot map of the public post locations, rendered on the server as SVG (no map tiles, no external
  service, works without JavaScript): `Map\Renderer`, the one renderer for every later output.
  Land is a grid of dots, even in the Mercator projection (`Map\Projection`, world view 78° N to
  58° S); each place lights up its nearest dot (`Map\Grid`), in four levels, logarithmic and
  relative to the strongest dot (filter `hej_location/map_level`). A dot with several places is
  named after the most frequent one, or "Jena, Weimar and 2 more".
- Regions (`Map\Region`): `world`, `continent:EU|AS|AF|NA|SA|OC` (fixed frames, filter
  `hej_location/map_continents`), `country:DE` or `country:DE,AT,CH` (only these countries are
  drawn) and `auto` (the countries of all places). Densities `coarse`, `normal`, `fine` (about
  1,500 / 3,000 / 6,000 land dots, filter `hej_location/map_density`).
- Privacy: only public locations of published posts without a password of the enabled (or chosen)
  post types, only their output coordinates (`geo_*`). Places with the precision country are not
  drawn but listed ("3 posts only with a country: Germany, Austria").
- Optional current location (`show_current`): at its public level, only while it is in use and
  within its period, never at the level country; the script removes it when the period ends, also
  on a cached page.
- Accessible markup: `role="group"` named by `aria-label` (no `<title>` on the `<svg>`, which
  browsers would show as a tooltip over the whole map) and described by `<desc>`, highlighted dots with
  `role="img"`, `aria-label` and `<title>`, a visually hidden list of all places (own class
  `hej-location-visually-hidden`).
- `assets/js/map.js` (no dependencies, deferred, only with a map): tooltip on hover, focus and tap,
  Escape closes it, one tab stop per map and arrow keys between the dots (roving tabindex).
- `assets/css/map.css`: colours only through CSS variables (`--hej-location-map-land`, `-dot-1` …
  `-4`, `-current`, `-tooltip-bg`, `-tooltip-fg`) with light and dark defaults; the pulse of the
  current location respects `prefers-reduced-motion`.
- Shortcode `[hej_location_map region="" post_types="" density="" show_current="" label=""]` and
  the theme function `hej_location_map( array $args )`, all values checked against whitelists.
- Caching: the grouped locations per site (`Map\Points`, transient `hej_location_map_points`) with
  the revision `hej_location_map_rev`, raised by `Map\Invalidator` on every change that matters;
  one transient per parameter set for a rendered map, rebuilt and overwritten when the revision or
  the current location changed; grids in the object cache.
- Bundled map data from Natural Earth "Admin 0 – Countries" 1:50m (public domain):
  `data/map-countries.bin.gz` (0.1° country raster, 68 KB) and `data/map-info.json` (index, ISO
  code, continent, names, main area). Development: `composer build-map` (`bin/build-map.php`).
- WP-CLI `wp hej-location map render|stats|flush`.
- Hooks: `hej_location/map_continents`, `hej_location/map_density`, `hej_location/map_level`,
  `hej_location/map_points`, `hej_location/map_svg`.

### Changed

- Tab "Place database": the attribution also names Natural Earth.
- Uninstall also removes the map revision and the map caches.
- `npm run lint:js` also checks `assets/js/map.js` and `assets/js/current.js`. `current.js` follows
  the WordPress JavaScript rules now (`const`/`let`, Prettier formatting, `catch` without an unused
  binding); output, classes and `data-*` attributes are unchanged.

## [0.4.0] - 2026-12-21

### Added

- Current location per site: the last known place, stored without history in the option
  `hej_location_current` (exact coordinates for name lookups only, stored level, provider and
  place ID, country, optional typed name, source `manual`/`device`/`post` with post and site ID,
  `event_at`, `set_at`, `set_by`, a revision). `Current\Store` is the only access point.
- Main switch "Use current location" per site (`current_enabled`, default off). Off: no dashboard
  widget, no checkbox in the editor, nothing is taken from posts, the shortcode renders nothing and
  `GET /current` answers `{ "current": null }`.
- Follow model (multisite): a site keeps its own current location or follows another site
  (`current_source_site`). No chains: only sites with their own location and HEJ Location active
  are offered, and a site that others follow cannot follow. Sites linked through Multisite
  Language Switcher are suggested first (MSLS is optional). A following site shows the location
  only while the switch is on there and on the source; writing goes to the source, with the
  capability checked on the source site.
- "Newest wins": a new state replaces the stored one only if its `event_at` is later (set by
  hand: now; post with device or hand-entered location: publication time; photo: capture time),
  or if both come from the same post.
- Checkbox "Use as current location" in the block editor panel and the classic meta box (post
  meta `_hej_location_use_current`: missing = automatic, `1` yes, `0` no; saved with the post
  through the location endpoint). Preselected for fresh public locations: device or hand-entered
  and published now (post date at most one hour back, `hej_location/current_publish_window`), or a
  photo taken in the last 24 hours (`hej_location/current_photo_window`). Scheduled posts are
  checked when they are actually published. The post author needs the capability.
- The current location is emptied when its source post is unpublished, trashed or deleted, when
  its location becomes private or is removed, or when the checkbox is unticked on it.
- Dashboard widget "Update location" (capability `publish_posts`, filter
  `hej_location/current_capability`): "Also applies to: …" for shared locations; set it with
  "Use my location" or the search (the same components as the panel, build entry point
  `dashboard`), choose the level, save, remove with a confirmation. Large touch targets for phones.
- REST `hej-location/v1/current`: public `GET` (name in the site language, country code, level,
  `event_at`, `expires_at`, `stale`, mode; no coordinates; `Cache-Control: public, max-age=60`),
  `GET ?context=edit`, `PUT` and `DELETE` with the capability.
- Shortcode `[hej_location_current prefix="" stale_prefix="" show_time="auto|always|never"]` and
  `Current\Renderer`: the page carries the state at render time; `assets/js/current.js` (no
  dependencies, deferred, only enqueued with the shortcode) fetches the live state and updates
  text, relative time (`Intl.RelativeTimeFormat`) and the absolute time in the site time zone as
  title. Text templates with `{place}` and `{time}` (filter `hej_location/current_text`).
- Settings section "Current location": switch, source (multisite), precision (default locality,
  never finer than the stored level), period (1–24 hours, default 24), after the period ("Last in …"
  or hide), hints "Also used by: …" and "The source has turned off the current location".
- WP-CLI `wp hej-location current get|set|clear`.
- Hooks: `hej_location/current_capability`, `hej_location/current_publish_window`,
  `hej_location/current_photo_window`, `hej_location/current_text`, `hej_location/current_updated`,
  `hej_location/current_cleared`, `hej_location/use_current_changed`.

### Changed

- `Settings` can read another site (`Settings::for_site()`) and has the keys `current_enabled`,
  `current_source_site`, `current_precision`, `current_ttl`, `current_stale_mode`.
- `Suggestion` takes `showPublic` (the dashboard hides the visibility toggle).
- Uninstall also removes `hej_location_current` and the cached name of the current location.
- Settings page in tabs (`?tab=general|current|database|advanced`), each tab its own form with
  its own save button; the tab stays open after saving. `Settings::sanitize()` takes the tab
  (`_tab`) and keeps the stored values of the other tabs (`Settings::TAB_FIELDS`). The menu item
  and page title are the product name "HEJ Location"; the editor panel title has the context
  `editor panel title`, so the two never share a translation.
- Tab "Current location": "Also used by: …" is the description of the source; a locked source
  (other sites follow) is plain text instead of a disabled select. The other fields are hidden
  while the main switch is off (`assets/js/settings.js`; without JavaScript they stay visible).
- Tab "Place database": compact status table; "Last update" with date and time in the site time
  zone and how it happened ("via WP-CLI", "by <name> on <site>", "automatically by the plugin";
  `imported_by.via` in the database status). One area per import state (idle, running,
  interrupted, failed with "Load the smaller version", done), also correct after reloading. The
  consent and the start button sit in a collapsible "Update the place database" (closed once the
  full version is loaded); the table updates after an import without a reload (REST answers carry
  `display`). "Recalculate place names" is a box of its own; "Reset to base data" a small link at
  the end of the tab.
- Post type slugs on the settings page in grey instead of code chips.
- Dashboard widget: no second heading; without a location two large buttons "Use my location"
  and "Search for a place"; with one the compact summary (marker, name, chips for freshness
  "current · 21 hours left" / "expired · 2 days ago", precision and source), origin line, "Set
  again" and a trash button with confirmation. A short success message after saving, a hint with a
  settings link when the followed source has switched the current location off, and a
  "Settings" link for users with `manage_options`.

### Fixed

- The current location is emptied when its source post gets a password later (status stays
  `publish`; `post_updated` compares the old and the new password).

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

[Unreleased]: https://github.com/christopherkurth/hej-location/compare/1.0.3...HEAD
[1.0.3]: https://github.com/christopherkurth/hej-location/compare/1.0.2...1.0.3
[1.0.2]: https://github.com/christopherkurth/hej-location/compare/1.0.1...1.0.2
[1.0.1]: https://github.com/christopherkurth/hej-location/compare/1.0.0...1.0.1
[1.0.0]: https://github.com/christopherkurth/hej-location/compare/0.10.0...1.0.0
[0.10.0]: https://github.com/christopherkurth/hej-location/compare/0.9.0...0.10.0
[0.9.0]: https://github.com/christopherkurth/hej-location/compare/0.8.0...0.9.0
[0.8.0]: https://github.com/christopherkurth/hej-location/compare/0.7.0...0.8.0
[0.7.0]: https://github.com/christopherkurth/hej-location/compare/0.6.1...0.7.0
[0.6.1]: https://github.com/christopherkurth/hej-location/compare/0.6.0...0.6.1
[0.6.0]: https://github.com/christopherkurth/hej-location/compare/0.5.0...0.6.0
[0.5.0]: https://github.com/christopherkurth/hej-location/compare/0.4.0...0.5.0
[0.4.0]: https://github.com/christopherkurth/hej-location/compare/0.3.1...0.4.0
[0.3.1]: https://github.com/christopherkurth/hej-location/compare/0.3.0...0.3.1
[0.3.0]: https://github.com/christopherkurth/hej-location/compare/0.2.0...0.3.0
[0.2.0]: https://github.com/christopherkurth/hej-location/compare/0.1.0...0.2.0
[0.1.0]: https://github.com/christopherkurth/hej-location/releases/tag/0.1.0
