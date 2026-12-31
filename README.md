<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/banner-dark.png">
  <img src=".github/banner-light.png" alt="HEJ Location – privacy-first locations and dot maps for WordPress" width="1280">
</picture>

# HEJ Location

Attaches locations to posts of any post type, keeps a current location per site and shows the places as a dot map.
Privacy comes first: a location is private unless it is marked public, and a public location is shown at the town level by default.
Exact coordinates only go out if you choose the output precision "Exact" for a public location.

> **Status: stable (1.0.4).** Stable since 1.0.0; see `CHANGELOG.md` for what each
> version added. On SQLite the place database is switched off for now (see
> [Requirements](#requirements)); everything else works there.

## Requirements

- WordPress 6.8 or later (single site or multisite; per site, network activation allowed)
  WordPress loads the bundled German translation itself. Before 7.2 it does so only for plugins activated
  per site: network-activated, the PHP texts stay English until a language pack is installed.
- PHP 8.3 or later (optional: `exif` for locations from photos, `ZipArchive` for faster unpacking)
- MySQL 5.7+ or MariaDB 10.3+ for the place database (indexes over `utf8mb4` columns of 200
  characters need large index prefixes, the default since these versions)

**SQLite** (SQLite Database Integration, WordPress Playground): the place database is switched
off as a whole (`Database\Engine`, the one check). No tables, no import or swap, the REST routes
`database/…` and `names/…` are not registered, the WP-CLI commands `db`, `places` and `names` stop
with a message, place search and reverse search answer empty without an error. The tab Place
database and the system status say so. Coordinates by hand, device and photo GPS, typed place
names, maps, the current location and all outputs work. Full SQLite support is planned for one of
the next versions. The filter `hejlocation_place_database_supported` may only switch the place
database off.

## Installation

- **GitHub:** download `hej-location-<version>.zip` from the
  [releases](https://github.com/christopherkurth/hej-location/releases) and upload it under
  Plugins → Add New → Upload Plugin (it contains the built JavaScript; a plain checkout of the
  repository needs `npm ci && npm run build` first).
- **WordPress.org:** coming soon.

## Update from 1.0.3 or older

1.0.4 changes the prefix `hej_location_` to `hejlocation_` everywhere: options, post and user meta,
shortcodes, widgets, hooks, functions, tables. The plugin has no code for the old names, so an
existing site needs `bin/migrate-prefix.php` once. The script is not in the release ZIP; take it from
this repository. New installations need nothing.

**Update and migrate in one go, in maintenance mode and with WP-Cron paused. In between, do not
publish or edit posts and do not adopt Geodata.** Until the data is migrated, 1.0.4 sees a site
without settings and without locations:

- Posts look as if they had no location, maps are empty, old shortcodes appear as text.
- No post type is enabled. HEJ Microblog then shows its own location fields again and can write the
  exact coordinates of a photo to `geo_*`.
- ActivityPub handles `geo_*` without the checks of HEJ Location and can send coordinates that were
  held back before (contradicting `geo_public` fields, foreign Geodata without `geo_public`,
  precision "Country").
- WordPress removes widgets it does not know. Do not open Appearance → Widgets and do not switch
  the theme before the migration.

The order below has no such gap, because no normal request runs between the new files and the
migrated data. The script uses nothing of the plugin, so it runs with the plugin skipped. Without
`run` it only reports. Leave out `network` on a single site; on multisite, without `network`, it
handles only the site given with `--url`.

```sh
# 1. Back up the database and the plugin folder.
wp db export

# 2. Maintenance mode. It also answers wp-cron.php. Stop a system cron that calls WP-CLI by hand.
wp maintenance-mode activate

# 3. Replace the files of the plugin with 1.0.4 (unzip, rsync …), not through the admin.

# 4. Dry run: read the report.
wp eval-file <repository>/bin/migrate-prefix.php network --use-include --skip-plugins=hej-location

# 5. Run.
wp eval-file <repository>/bin/migrate-prefix.php run network --use-include --skip-plugins=hej-location

# 6. End maintenance mode, start the system cron again.
wp maintenance-mode deactivate

# 7. Load the full place database again, if the site had it (the old tables are dropped).
wp hej-location db import

# 8. Check: run step 4 again, it must find nothing to do.
```

WordPress ends maintenance mode by itself after 10 minutes. If reading the report takes longer,
repeat `wp maintenance-mode activate --force`.

Afterwards look at a post with a location, a map, the settings and the widgets, and empty page
caches. The bundled base data of the place database is imported by itself with the next admin
request; saved names and coordinates do not depend on it.

What the script does:

- Renames post, attachment and user meta, options, site options, widgets, the dashboard layout, and
  shortcodes in posts, widgets and Bricks data. Deletes what the plugin builds again (caches, state
  of the place database) and drops the old place tables.
- Never overwrites a value that already exists under its new name; it reports it. A post that has
  a location under both names is skipped as a whole.
- Prints a comparison per site at the end: posts with a location, public, private, attachments with
  GPS data, settings, before and after. Different figures or conflicts end with exit code 1.
- Only reports old function, hook and constant names in Bricks code, and leaves signed Bricks code
  alone: change it in the builder and sign it again.

Your own code (theme, snippets, other plugins) needs the new names by hand:

| Up to 1.0.3 | Since 1.0.4 |
|---|---|
| Hooks `hej_location_…` | `hejlocation_…` |
| Shortcodes `[hej_location_map]`, `[hej_location_current]` | `[hejlocation_map]`, `[hejlocation_current]` |
| Functions `hej_location_map()`, `hej_location_schema_place()` | `hejlocation_map()`, `hejlocation_schema_place()` |
| REST field `hej_location` in `wp/v2` | `hejlocation` |
| Namespace `HejChris\Location` | `HejChris\HejLocation` |
| Constants `HEJ_LOCATION_…` | `HEJLOCATION_…` |
| `window.hejLocationMapInit()`, `window.hejLocationCurrentInit()` | `window.hejlocationMapInit()`, `window.hejlocationCurrentInit()` |
| Script and style handles `hej-location-…` | `hejlocation-…` |

Unchanged: slug and text domain, REST namespace `hej-location/v1`, WP-CLI command, block names, CSS
classes, Bricks elements and the Bricks dynamic tags `{hej_location…}`, and the `geo_*` fields.

## Local development

```sh
composer install    # dev tools only, the plugin has no runtime dependencies
composer lint       # PHPCS: WordPress Coding Standards + PHPCompatibility
composer lint:fix   # fix what PHPCS can fix
composer analyse    # PHPStan, level 6

npm ci              # Node version in .nvmrc; dev tools only
npm run build       # src-js/ → build/ (wp-scripts), needed for the editor UI
npm run start       # the same, rebuilt on every change
npm run lint:js     # ESLint (WordPress rules)
npm run lint:css    # Stylelint
```

`build/` is not in the repository; the release workflow builds it, and the release ZIP
contains it (`src-js/`, `node_modules/` and `package*.json` are left out, see `.distignore`).

Translations (run `npm run build` first: the JS strings are read from `build/`, so the
JSON files match the scripts WordPress loads):

```sh
wp i18n make-pot . languages/hej-location.pot --exclude=vendor,bin,tests,.cache,node_modules,src-js,dist
wp i18n update-po languages/hej-location.pot languages/
wp i18n make-mo languages
wp i18n make-json languages   # build/*.js, assets/js/database.js and assets/js/cleanup.js
```

Release build (the same script as in CI, see "Releases"):

```sh
composer release                    # npm ci, npm run build, bin/build-release.sh → dist/hej-location-<version>.zip
bin/build-release.sh --dir-only     # only dist/hej-location/ (for Plugin Check)
bin/check-version.sh 1.0.0          # header, constant, readme.txt, package.json and lock agree
wp plugin check "$PWD/dist/hej-location" --slug=hej-location   # Plugin Check on the release files
```

Search order check (needs the full place database):

```sh
wp eval-file tests/search-ranking.php --use-include
```

Microformats check of the block "Post location" (needs `composer install` for the dev dependency
`mf2/mf2`; post IDs optional, default a private test post of the development site):

```sh
wp eval-file tests/microformats.php [<post-id>…] --use-include
```

Privacy and permission checks. They create posts and users, publish posts and delete everything again, so
run them only on a site without publishing automations; on multisite `database-permissions.php` also checks
site administrators against network administrators:

```sh
wp eval-file tests/visibility.php --use-include             # contradicting and duplicated geo_* fields
wp eval-file tests/database-permissions.php --use-include   # who may change the place database
wp eval-file tests/current-permissions.php --use-include    # who may set the current location through a post
```

Checks of the map file, the post list filter, failing tables and the migration. `schema-failure.php`
works in tables with a prefix of its own. `migrate-prefix.php` writes and migrates 1.0.3 data on the
current site, so it only starts with the argument `temporary-site`; never use a site with real data:

```sh
wp eval-file tests/map-data.php --use-include
wp eval-file tests/list-filter.php --use-include
wp eval-file tests/schema-failure.php --use-include
wp eval-file tests/migrate-prefix.php temporary-site --use-include
```

Bundled place data (development only, `bin/` is not in the release ZIP):

```sh
composer build-data   # php bin/build-data.php [--refresh]
```

The script downloads `countryInfo.txt`, `admin1CodesASCII.txt`, `cities15000.zip`,
`allCountries.zip` (for region and country coordinates) and `alternateNamesV2.zip`
from download.geonames.org into `.cache/geonames/` (about 600 MB, kept for later runs)
and writes `data/`:

| File | Content |
|---|---|
| `places-base.txt` | Countries, regions (admin1) and capitals with coordinates, population, codes and de/en names |
| `names-cities15000.txt` | de/en names of cities with 15,000+ inhabitants, only where they differ from the GeoNames standard name; applied when the full version is imported |
| `data-info.json` | GeoNames data date, rows and SHA-256 per file (plus `previous_sha256`: hashes of the same content in older file formats), build date |

All bundled data is stored as `.txt` and `.json`: WordPress.org allows no compressed files and no
unknown file types in a plugin, and the release ZIP packs it anyway. The `.txt` files are
tab-separated.

Bundled map data (development only):

```sh
composer build-map    # php bin/build-map.php [--refresh] [--resolution=0.1|0.2|0.25|0.5]
```

The script downloads Natural Earth "Admin 0 – Countries" 1:50m (public domain, about
0.8 MB) from naciscdn.org into `.cache/naturalearth/`, reads the shapefile without any
library and writes `data/`. It needs `.cache/geonames/countryInfo.txt` (continents) and
`data/places-base.txt` (names) from `composer build-data`.

| File | Content |
|---|---|
| `map-countries.json` | Country raster, 0.1° (3600 × 1800 cells, 0 = sea, else the country index), rows from north to south, run-length encoded: one row per line, each a list of country index and run length; about 270 KB. `Map\Map_Data` checks and unpacks it to 6.5 MB, one byte per cell |
| `map-info.json` | Resolution, Natural Earth version, license note, SHA-256 of the unpacked raster, and per index ISO code, continent (GeoNames), names (standard, de, en) and the bounding box of the main area |

A cell belongs to a country if its centre lies inside (even-odd over all rings, so lakes
and enclaves work). Small countries are painted after large ones, so Vatican City and
Lesotho stay; a country too small for any cell centre still gets the cell of its largest
part. Units without an ISO code are counted to the country GeoNames uses (Somaliland →
SO, Northern Cyprus → CY, Baikonur → KZ); the rest stays land without a country. The main
area is the largest part plus every part within 5° of it, so French Guiana does not
stretch a map of France.

Name choice per language: a preferred short name ("Deutschland"), then a preferred
name, then a plain name; a short name that is not preferred ("USA") only as a last
resort. Historic and colloquial names are never used.

## Repository format

This repository uses the SHA-256 object format. `actions/checkout` cannot fetch from it,
so the lint workflow checks out with plain git (`git init --object-format=sha256`,
`git fetch --depth=1`, `git checkout --detach FETCH_HEAD`). GitHub Actions that check out
the repository themselves need the same workaround.

## Releases

Workflows: `.github/workflows/lint.yml` (PHPCS, PHPStan, JS build and lint; job `plugin-check`
runs `WordPress/plugin-check-action` on the release folder, which needs no checkout of its own) and
`.github/workflows/release.yml`.

1. Set the version everywhere: plugin header, `HEJLOCATION_VERSION`, `readme.txt` (`Stable tag`,
   changelog, upgrade notice), `package.json` and `package-lock.json`; add the section to
   `CHANGELOG.md`. `bin/check-version.sh <version>` checks the numbers.
2. Merge into `main`, then push an annotated tag, as for every version:

   ```sh
   git tag -a 1.0.0 -m "HEJ Location 1.0.0"
   git push origin 1.0.0
   ```

3. `release.yml` runs on tags `major.minor.patch`: SHA-256 checkout, version check (stops on any
   difference), `npm ci && npm run build`, `bin/build-release.sh` (files by `.distignore`, folder
   `hej-location/` in the ZIP, stops at 10 MB), and a GitHub release with the ZIP and the
   `CHANGELOG.md` section as text. Versions below 1.0.0 are pre-releases; from 1.0.0 on they are
   normal releases.
4. WordPress.org: by hand, see below. No workflow deploys to SVN.

## Screenshots

`composer screenshots` (`bin/screenshots/run.sh`) makes `.wordpress-org/screenshot-1.png` … `-8.png`
(1280 × 960, taken at 2× with Playwright/Chromium, shrunk with ImageMagick, optimised with pngquant to
under 300 KB); the captions are under "Screenshots" in `readme.txt`, in the same order. Needs
`npm ci`, ImageMagick and pngquant (`brew install imagemagick pngquant`).

The place database does not work under SQLite yet, so the WordPress Playground
(`bin/screenshots/blueprint.json`) cannot be used. The script makes a temporary site `/screenshots/`
on the local multisite (English, Twenty Twenty-Five, plugin from the working copy) with a temporary
admin `screenshots@example.invalid`, seeds it (`bin/screenshots/seed.php`: invented posts with
placeholder images, three private locations, current location Lisbon) and deletes site and user at
the end. While it runs, `bin/screenshots/guard.php` sits in `wp-content/mu-plugins/` and, on that site
only, blocks mail, outgoing HTTP, pings and all network-activated plugins. The network's place
database is only read. The proof at the end compares the network state before and after
(`bin/screenshots/snapshot.php`). `run.sh setup|capture|teardown` runs the steps one at a time.

## Releasing to WordPress.org (manual SVN)

The SVN repository gets exactly the release folder `dist/hej-location/` (built by `.distignore`)
as `trunk/`, and `.wordpress-org/` as `assets/`. Do it after the GitHub release of the same tag.

`bin/check-version.sh <version>` must pass first: header, constant, `Stable tag`, `package.json`
and the lock file name the same version. Plugin Check on the release folder must show no errors.

```sh
VER=1.0.0
PLUGIN="$PWD"                       # this repository
SVN=~/svn/hej-location               # outside wp-content/plugins

# 1. Check and build
bin/check-version.sh "$VER"
composer release                     # npm ci, build, dist/hej-location/ and the ZIP
wp plugin check "$PLUGIN/dist/hej-location" --slug=hej-location

# 2. Check out (once; later: svn update)
svn checkout https://plugins.svn.wordpress.org/hej-location/ "$SVN"
cd "$SVN" && svn update

# 3. Copy the release folder to trunk/ and the assets to assets/
rsync -a --delete "$PLUGIN/dist/hej-location/" trunk/
rsync -a --delete --exclude=README.md "$PLUGIN/.wordpress-org/" assets/

# 4. Tell SVN about new and removed files
svn add --force trunk assets
svn status | awk '/^!/ { print $2 }' | xargs -r svn rm
svn propset svn:mime-type image/png assets/*.png
svn propset svn:mime-type image/svg+xml assets/*.svg

# 5. Tag
svn cp trunk "tags/$VER"

# 6. Stable tag must name the new tag
grep -i '^Stable tag:' trunk/readme.txt "tags/$VER/readme.txt"

# 7. Review and commit
svn status
svn ci -m "Release $VER"
```

`rsync --delete` into `trunk/` is safe: SVN keeps its metadata only in `$SVN/.svn`. The README
of `.wordpress-org/` is for this repository and stays out of `assets/`. Only an existing tag may
be named in `Stable tag`; WordPress.org serves the version that tag names.

## Data model

Settings: one option per site, `hejlocation_settings`, plus `hejlocation_version`.
The current location: `hejlocation_current` on sites with their own current location (see below).

Post meta (only for post types enabled in the settings):

| Key | Content |
|---|---|
| `_hejlocation_exact` | `{ lat, lng }` in the **storage precision** (setting, default exact) |
| `geo_latitude`, `geo_longitude` | Coordinates in the post's **output precision** only |
| `geo_address` | Place name, e.g. "Lisbon, Portugal" |
| `geo_public` | `1` public, `0` private, missing = private; with several values private unless all are `1` |
| `_hejlocation_country` | ISO 3166-1 alpha-2 country code |
| `_hejlocation_precision` | Output precision: `exact`, `locality`, `region`, `country` |
| `_hejlocation_name_origin` | `auto` or `manual` |
| `_hejlocation_source` | `device`, `photo`, `manual` or `adopted` (since 0.3.1) |
| `_hejlocation_captured_at` | When the location was taken, ISO 8601 UTC (photo capture time, else time of entry) |
| `_hejlocation_rev` | Change counter for the block editor (no location data, REST `edit` context only) |
| `_hejlocation_use_current` | "Use as current location": missing = automatic (fresh → yes), `1` yes, `0` no (since 0.4.0) |
| `_hejlocation_set_by` | User ID of who last saved the location or the choice, or changed it without the right to set the current location, see [Current location](#current-location) (since 1.0.3) |
| `_hejlocation_parts` | Cache: place, region and country at the output precision, see [Post location](#post-location) (since 0.6.0) |

Attachment meta: `_hejlocation_gps` caches the GPS data read from the original image file
(`{ lat, lng, captured_at }` or `{ none: true }`).

Rules:

- A post has a HEJ Location location only if `_hejlocation_exact` exists.
- The output precision is never finer than the storage precision (the coarser level wins).
- The `geo_*` fields follow the [WordPress Geodata](https://codex.wordpress.org/Geodata) convention and may be shared with other plugins.
  HEJ Location registers them only where no one else did, and on uninstall it deletes them only from posts that have `_hejlocation_exact`.
- A location is public only if there is a `geo_public` of `1` and no `geo_public` with another value.
  `Location\Visibility` is the one rule for this, in PHP and in SQL. Of other duplicated fields the
  first one counts (lowest `meta_id`), as in `get_post_meta()`.
- The plugin's own fields cannot be written as custom fields (XML-RPC, `edit_post_meta`), except the
  counter `_hejlocation_rev`. `geo_*` stay open to everyone who may edit the post.
- No location field is exposed in the REST API (`show_in_rest => false`). The only
  exception is `_hejlocation_rev`, a counter without location data, in the `edit` context.
  The editor reads and writes locations through `hej-location/v1/posts/<id>/location`.

Precision levels round to 6 / 2 / 1 / 0 decimals (about 0.1 m / 1 km / 10 km / 100 km).

## Entering a location

Post types enabled in the settings get a panel **Location** in the block editor (document
settings) and a meta box in the classic editor. Both use the same React components.

Without a location, there are three ways in; each gives a **suggestion** to adjust before saving:

1. **Use my location** – the browser's geolocation (`enableHighAccuracy`, 15 s timeout).
   The accuracy (± m) suggests the precision: up to 100 m exact, 5 km locality, 50 km region,
   else country (filter `hejlocation_accuracy_thresholds`). The suggestion is never finer
   than the default output precision. Without HTTPS or permission, a hint explains why.
2. **Use location from photo** – the featured image and the images in the post (image and
   gallery blocks, `wp-image-<id>` in the classic editor) that have GPS data, with thumbnail,
   file name and capture time.
3. **Search** – suggestions from the place database from 2 letters ("Place, Region, Country";
   "found via …" if the hit came through another name). Optionally coordinates by hand.

The suggestion: place name (typing makes it `manual`; "Restore automatic name"), precision
(levels finer than the storage precision are disabled; changing it looks up a new automatic
name; if only a region or country is found, the precision becomes that coarse), public (on for new locations), and the source. A set location shows a compact summary: the
place name, small chips for precision, visibility and source (each focusable, with a tooltip
that a tap also opens on touch devices), "Change" and a trash button with a short confirmation.
Status messages go only to screen readers (a visually hidden live region).

Saving happens with the post, not right away: in the block editor after the post was saved
(`editor.savePost`, not on autosave or preview) through the REST endpoint, only if the
location changed; in the classic editor through hidden fields on `save_post` (nonce,
`edit_post`, no autosave or revision). While only the base data of the place database is
loaded, places are found at most as countries, and the editor says so.

**Existing Geodata.** Posts with `geo_*` from other code but without `_hejlocation_exact`
show "Existing location data found" with **Adopt**: coordinates taken as exact (the storage
precision still rounds), source `adopted`, the name kept as manual name (or looked up when
empty), the default output precision, public only if `geo_public` is 1 without a contradicting value. `wp hej-location adopt`
does the same for all posts of a site.

**Coordinates 0/0** (both values below 0.0001°) are what devices and importers write without a
position. They count as no location everywhere: the endpoint answers 400, the editor refuses
them, photos with 0/0 are not offered, and foreign `geo_*` with 0/0 are shown as invalid and
never adopted (their fields stay untouched). One check: `Location::is_null_island()`.

**GPS of images.** Read with `exif_read_data()` from the original file
(`wp_get_original_image_path()`; scaled copies have no EXIF), with `DateTimeOriginal` and
`OffsetTimeOriginal` as capture time. Cached on upload and on first use. The media library
shows "This image contains GPS data" in the attachment details (display only). Without the
PHP extension `exif`, images give no GPS data.

### Post list

The post list (edit.php) of enabled post types shows a map marker behind the title, as a post
state: filled for a public location, outline for a private one, nothing without a location.
Screen readers read "Location (public): Lisbon, Lisbon District, Portugal" (or "private") instead of
the icon; the tooltip shows place and visibility. Private locations show only to users who
may edit the post. Since WordPress 6.9 the marker follows the title or the other states with
a space (filter `post_states_html`); before, core's " — " stays. The meta cache that
`WP_Query` primes for the listed posts is enough, so there is no query per row.

Above the list, a select filters by **All locations / With location / Public / Private /
Without location** (`hejlocation_filter=with|public|private|without`). It changes only the
main list query. The select and the filter need the capabilities to edit other people's posts and
published posts of the post type (`Visibility::can_list_private()`), because "Private" would tell
others which posts have a hidden location; for everyone else a typed URL is ignored too. Private means `geo_public` missing or with any value but `1`, as everywhere; foreign `geo_*`
without `_hejlocation_exact` count as without location.

### HEJ Microblog

HEJ Microblog is a standalone plugin (post type `hej_micro`). Where `hej_micro` is enabled in
HEJ Location:

- HEJ Location hides HEJ Microblog's own location UI (filter `hej_microblog_location_ui`, and
  `hej_micro/location_ui` for HEJ Microblog up to 1.0.0-beta.1): it writes `geo_*` with exact
  coordinates and without `_hejlocation_exact`.
- **Transitional:** HEJ Microblog removes GPS from the image files and keeps it in
  `_hej_micro_gps`. Until HEJ Microblog serves the integration filter
  `hejlocation_attachment_gps` itself (new name since 1.0.4), HEJ Location answers it with that data: from
  `hej_microblog_get_attachment_gps()`, else `hej_micro_get_attachment_gps()` (up to
  1.0.0-beta.1), else the meta. The bridge runs last (`PHP_INT_MAX`) and only if nobody answered,
  so HEJ Microblog's own answer always wins.
- The old names `hej_micro/location_ui` and `hej_micro_get_attachment_gps()` are supported only
  until HEJ Microblog 1.0.0 is released.

## Current location

One current location per site: the last known place, no history. Switch it on under
Settings → Places & Location → Current location (`current_enabled`, off by default). While it is off there
is no dashboard widget, no checkbox in the editor, nothing is taken from posts, the shortcode
renders nothing and the REST answer is `{ "current": null }`.

**Setting it.** The dashboard widget "Update location" (users with `publish_posts`, filter
`hejlocation_current_capability`) has an action bar on top: "My location" and "Search for a
place" (the same components as the editor panel) and the trash with a confirmation; with a
suggestion open, "Save" and "Cancel". Below it a box shows the place, the chips (current or
expired, precision, source), where it comes from ("from post '…'", "set by hand", "from your
device") and the relative time. Admins (`manage_options`)
find "Settings" in the widget header, as core's "Configure". `wp hej-location current set` does the same.

**From posts.** Below the location in the panel and the meta box: "Use as current location".
It is preselected when the public location is fresh:

- device or hand-entered, and the post is published now (post date at most one hour back,
  `hejlocation_current_publish_window`), or
- a photo taken in the last 24 hours (`hejlocation_current_photo_window`).

Scheduled posts are checked when they are actually published. Ticked on a post that is not
fresh, "newest wins" decides: a state replaces the stored one only if its `event_at` is later
(set by hand: now; device or hand-entered post: publication time; photo: capture time), or if
both come from the same post. The current location is emptied when its source post is unpublished,
trashed or deleted, when its location becomes private or is removed, or when the checkbox is unticked
on it.

**Who may set it through a post.** All of these need the capability, on the source site:

- the post author,
- the logged-in user who saves or publishes (not in cron, where a login is only that of the visitor
  who started it),
- the user recorded in `_hejlocation_set_by`. That is who last saved the location or the choice.
  A user without the capability is also recorded when they schedule a post with a location or add,
  change, rename or delete one of its `geo_*` fields, for example in the custom fields box. Only
  saving the location or the choice replaces a record. Posts from before 1.0.3 have none; there the
  author counts.

So a scheduled post, which cron publishes without a user, follows the same rule. The location itself
is saved in any case, it just does not become the current one. Emptying needs no capability: whoever
may edit the post may also hide its location. If someone without the capability moves the location of
the post the current location came from, the current location keeps the older place until it is set
again, emptied or its period ends.

**Precision.** The level is stored when the location is set (never finer than the storage
precision; a region or country answer of the place database makes it that coarse). It is shown at
the coarsest of the stored level and the setting "Precision of the current location" (default
locality) of the source and the showing site. The name is looked up per site in its language and
name format (cached in the transient `hejlocation_current_name`, keyed by revision and set time
of the state); a typed name is shown as typed on every site, but only at the stored level.

**Period.** 1–24 hours (default 24) after `event_at`; then "Last in Lisbon, Portugal · 2 days ago",
or nothing in the mode "Hide" (then the public answer contains nothing either).

**Follow model (multisite).** Each site has its own current location, or follows one other site
(setting "Source"). No chains: only sites with their own location and HEJ Location active are
offered, and a site that others follow cannot follow ("Also used by: …"). Sites linked through
[Multisite Language Switcher](https://msls.co/) are suggested first; MSLS is optional. A
following site shows the location only while the switch is on there and on the source ("The
source has turned off the current location"). Writing from a following site goes into the
source; the capability is checked on the source site. If the source can no longer be followed,
the site falls back to its own location and the settings say so.

**Output, cache-safe.** `[hejlocation_current]` renders the state at render time, with classes
(`is-current`, `is-stale`, `is-empty`) and `data-*` (REST URL, mode, locale, time zone, text
templates). `assets/js/current.js` (no dependencies, deferred, enqueued only with the shortcode)
fetches `GET hej-location/v1/current` without cookies and updates text, relative time
(`Intl.RelativeTimeFormat`) and the absolute time in the site time zone as `title`. Without
JavaScript the rendered state stays. While the current location is switched on, the container is
always there (`hidden` when empty), so a cached page can show a later state.

| Attribute | Values |
|---|---|
| `prefix` | Text before the place instead of "Currently in" |
| `stale_prefix` | Text before the place instead of "Last in" |
| `show_time` | `auto` (time only after the period, default), `always`, `never` |

## Dot map

A map of the public post locations, rendered on the server as SVG: no map tiles, no
external service, works without JavaScript. Land is a grid of dots, even in the Mercator
projection; each place lights up its nearest dot, in four levels by the number of posts.

```
[hejlocation_map region="world" post_types="post,hej_micro" density="normal" show_current="0" label=""]
```

| Attribute | Values |
|---|---|
| `region` | `world` (default; 78° N to 58° S), `continent:EU` (also `AS`, `AF`, `NA`, `SA`, `OC`; fixed frames, all land in them), `country:DE` or `country:DE,AT,CH` (up to 20; only these countries are drawn, never their neighbours), `auto` (the countries of all places, framed around them) |
| `post_types` | Comma-separated; only enabled post types count, default all of them |
| `density` | `coarse` (about 1,500 land dots), `normal` (3,000), `fine` (6,000) |
| `show_current` | `1` marks the current location (at its public level, only while in use and within its period) |
| `label` | Title of the map (default "Map of post locations") |
| `legend` | `1` shows the legend below the map (default off) |
| `borders` | `0` draws the land without country borders (default `1`: a gap of one dot on maps of a few countries, darker dots along the border on continents and the world) |
| `land`, `accent`, `current_color` | Colours (hex, `rgb()`/`hsl()`, `var(--name)`, keywords), see Colours |

Themes: `echo hejlocation_map( array( 'region' => 'continent:EU' ) );` (same arguments,
same checks; `post_types` may be an array).

**Privacy.** Only public locations (`geo_public` = 1 without a contradicting value) of published posts without a
password, of the enabled (or chosen) post types, and only their output coordinates
(`geo_*`), never `_hejlocation_exact`. Places with the precision country are not drawn,
they are only counted: "3 posts only with a country: Germany, Austria". Every place is
moved to a grid node, so a map is never finer than its grid. The current location is
rounded to its public level first and never drawn at the level country.

**Levels.** Logarithmic and relative to the strongest dot of the map, which always gets
level 4: `1 + floor(3 · ln(n) / ln(max))`. Return fixed thresholds through
`hejlocation_map_level` if you prefer. A dot with several places is named after the most
frequent one, or "Lisbon, Sintra and 2 more".

**Markup.** `<figure class="hej-location-map">` with an `<svg>` (`viewBox`, `width: 100%`,
`role="group"` named by `aria-label` and described by its `<desc>`; no `<title>` on the map
itself, which browsers would show as a tooltip over the whole area). The land is one
`<path>` of zero-length segments with round caps (a dot each, about 8 bytes per dot); the
highlighted dots are `<circle>` elements with `role="img"`, `aria-label` ("Lisbon, Portugal ·
12 posts") and a `<title>` as tooltip without JavaScript. Below it a visually hidden list
(class `hej-location-visually-hidden`, defined in `map.css`, not the theme's
`screen-reader-text`) repeats all places. A world map is about 23 KB (`fine` 45 KB); shaded
borders add about 2 %.

**Script.** `assets/js/map.js` (no dependencies, deferred, enqueued only with a map):
tooltip on hover, focus and tap; Escape and a tap elsewhere close it; one tab stop per
map, the arrow keys move to the nearest dot in that direction, Home/End to the first and
last (roving tabindex). It removes the current location once its period is over, also on
a page served from a cache. The pulse of the current location only runs with
`prefers-reduced-motion: no-preference`.

**Date line.** The world map runs from 180° W to 180° E. Every other map is centred on its own
middle, so Oceania (110° E to 165° W, with Fiji, Tonga and Samoa), `country:FJ` or an `auto` map
with places on both sides of 180° stay in one piece (`Projection` with a western meridian,
`Region::west()`, `Region::arc()`).

**Country borders.** On by default, in one of two styles by the dot spacing (at the middle of the
frame, `Grid::GAP_MAX_KM` = 30 km):

- **gap** (dots at most 30 km apart: maps of a few countries, `auto` around them): the dots along a
  border are left out, so neighbouring countries stand apart like puzzle pieces;
- **shade** (further apart: continents, the world): every dot stays, the dots along a border are
  drawn a little darker in a second land path with the class `is-border`. A gap there would eat
  small countries, break the map into confetti and merge places onto fewer dots.

| Section | coarse | normal | fine | Style |
|---|---|---|---|---|
| `country:DE,AT,CH` | 17.8 km | 12.6 km | 8.9 km | gap |
| `auto` (around Germany) | 22.0 km | 15.6 km | 11.0 km | gap |
| `continent:EU` | 73 km | 51 km | 36 km | shade |
| `world` | 396 km | 280 km | 198 km | shade |

`hejlocation_map_border_style` returns `auto` (default), `gap` or `shade` and gets the map
arguments. The border colour is `--hej-location-map-border`, by default mixed from the land colour
(`color-mix`, 20 % black in the light scheme, 20 % white in the dark one, so it always stands out a
little more from the background; a fixed grey without `color-mix()`).

The same dots form the border in both styles (`Map\Borders`): where two land dots of different
countries touch (any of the eight neighbours, so diagonal borders are as wide as straight ones),
the dot of the country with more dots on this map gives way. The line is one dot wide and on one
side, small countries keep their dots, and every country keeps at least one. A country too small
for a dot of its own (Vatican, San Marino, Monaco, Liechtenstein, Andorra) takes over the dot at
its place, or at the coast the nearest one of a country it borders, if that country can spare it;
an island too small for a dot stays without one, as before. Sea is no border. Countries without an
ISO code count as countries of their own; a map of a single country has no inner borders, and a
`country:` map only separates the countries drawn. The grid keeps the spacing of the map without
borders, so every style has the same frame. With gaps, places, the current location and the admin
map only use the dots that remain, preferring a dot of the place's own country, so no highlighted
dot lies in a gap; with shade they sit exactly as without borders. On the world map Liechtenstein
shares Switzerland's single dot. The style is part of the grid cache and of every map cache key.

**Legend.** With `legend="1"` a small line below the map (`<figcaption>`) names the levels by
their real limits on this map, e.g. "1 · 2–3 · 4+ posts", and "current location" while that dot is
drawn. Text, not only colour; the swatches are `aria-hidden`.

**Live current location.** A map with `show_current` carries `data-map` (the md5 of its cache key)
and asks `GET hej-location/v1/map/current?map=…` where the current location is now: grid position
in viewBox units and name, never coordinates. `map.js` moves, adds or removes the dot (and its list
and legend entry), also on a page from a cache; when the frame differs (an `auto` map after a
change), the rendered state stays. The endpoint only knows maps a page has rendered, so it cannot
be used to build maps for arbitrary parameters.

**Colours.** Blocks, Bricks and the shortcode take three colours: `land`, `accent` and
`current_color`. They become CSS variables on the map (`--hej-location-map-land`, `-accent`,
`-current`). The four dot levels are derived from the accent with `color-mix(in oklab, …)` towards
the land colour (35 / 60 / 85 / 100 %, class `has-accent`): four separate pickers easily give a
scale that is not ordered, and then "stronger means more posts" would no longer hold. The mix keeps
the order and the distance to the land and follows the dark scheme. Browsers without `color-mix()`
keep the default scale. Themes can still set every variable on the map or any parent, with light
and dark defaults (`prefers-color-scheme`); a `--hej-location-map-dot-N` wins over the accent:

| Variable | Light default |
|---|---|
| `--hej-location-map-land` | `#d5d9de` |
| `--hej-location-map-accent` | – (derives the levels, only with the class `has-accent`) |
| `--hej-location-map-dot-1` … `-4` | `#f4bfa3`, `#eb8f60`, `#d9602b`, `#a93b10` |
| `--hej-location-map-current` | `#1f6fd1` |
| `--hej-location-map-tooltip-bg` / `-fg` | `#1e1e1e` / `#fff` |

The same colours are written as presentation attributes, so feeds without CSS still show
the map. `assets/css/map.css` is only enqueued with a map.

**Caching.** The grouped locations are cached per site in the transient
`hejlocation_map_points` together with the revision `hejlocation_map_rev` (option). The
revision rises when a location is saved, deleted or renamed, when `geo_*`,
`_hejlocation_exact`, `_hejlocation_precision` or `_hejlocation_country` change (also by
other code), when a post is published or leaves publication (trash included), gets a
password or another post type, is deleted while published, and when the settings change.
A rendered map is one transient per parameter set (`hejlocation_map_svg_<md5>`: region,
density, post types, label, `show_current`, locale, data checksum, plugin version) that
stores the revision and the state of the current location it was built for; when either
differs, the map is built again and the same transient is overwritten, so changes leave no
old entries behind. The grid of a region is kept in the object cache (group
`hejlocation_map`). The unpacked raster is read from `data/` only when a grid has to be
computed and is never put into the object cache (too big for Memcached).

Map data: [Natural Earth](https://www.naturalearthdata.com/), public domain.

## Post location

Map marker and place name of a post, at its output precision and only for a public location
(`Location\Post_Renderer`). Without a location, for a private one or while the post needs its
password there is no output at all, not even an empty container.

```html
<span class="hej-location-post"><svg class="hej-location-post__icon" aria-hidden="true">…</svg>
<span class="hej-location-visually-hidden">Location: </span><span class="hej-location-post__name p-location h-adr"><span class="p-name">Lisbon, Lisbon District, Portugal</span>
<data class="p-locality" value="Lisbon"></data><data class="p-region" value="Lisbon District"></data>
<data class="p-country-name" value="Portugal"></data><data class="p-latitude" value="38.72"></data>
<data class="p-longitude" value="-9.14"></data></span></span>
```

The microformats (`p-location h-adr`) come from `Public_Location` (see [What goes out](#what-goes-out)).
Only the name is visible; the parts and coordinates are hidden `<data>` elements, each only where
the rules allow it. While the post is not published (a draft preview) the name is shown without
microformats.

Formats: as in the settings (`geo_address`), "Place, Country" or "Place, Region, Country". A typed
name is always shown as typed. The other formats and the single parts (Bricks tags) come from
`Location\Place_Parts`, looked up exactly like the automatic name: reverse search on the stored
coordinates (`_hejlocation_exact`) at the output precision, limited by `Place::limit()`. So the
parts always match the name, also near small places where the rounded `geo_*` would land in the
next village, and they never name anything finer than the output precision (a place only at
locality, a region from region on). The result is cached in `_hejlocation_parts` (one entry,
overwritten when coordinates, precision, language or place data change), filled when a location is
saved or adopted and by "Recalculate place names". `assets/css/post-location.css` is only loaded
with it.

## What goes out

Everything that leaves the site in a structured form reads one package: `Location\Public_Location::for_post()`.
It is `null` unless the post has a HEJ Location location (`_hejlocation_exact`) on an enabled content
type, `geo_public` is `1` without a contradicting value, the post is published and has no password. Then:

| Field | Value |
|---|---|
| `name` | `geo_address`, as stored or typed (the format "as in the settings") |
| `place`, `region`, `country`, `country_code` | from `Place_Parts`, never finer than the output precision; `null` where unknown |
| `precision` | `exact`, `locality`, `region` or `country` |
| `latitude`, `longitude` | `geo_*` at the output precision, never `_hejlocation_exact`; exact coordinates only if the output precision is `exact`; `null` at precision country |

| Output | Fields | Rules |
|---|---|---|
| REST `wp/v2/<type>` field `hejlocation` | the package | enabled types in REST, contexts `view`/`embed`/`edit`, `null` if not public; also with `_fields=hejlocation`; read-only. `_hejlocation_exact` only through `hej-location/v1` for editors. |
| Microformats in the block "Post location" (block, Bricks element) | `p-location h-adr`: `p-name`, `p-locality`, `p-region`, `p-country-name`, `p-latitude`, `p-longitude` | only with a package; the Bricks tag `{hej_location}` stays plain text, nothing is added to `the_content` |
| Schema.org through SEOPress PRO | `contentLocation`: `Place` with `name`, `address` (`PostalAddress`: `addressLocality`, `addressRegion`, `addressCountry` as ISO code), `geo` (`GeoCoordinates`) | setting "Schema.org" on, single view of the queried post, only into an existing Article schema; no JSON-LD of its own |
| ActivityPub | `location`: `{ type: Place, name, latitude, longitude }` | coordinates only where the package has them (country: name only), `null` if not public; foreign `geo_*` see below |
| Dot map | grid nodes | see [Dot map](#dot-map); country precision is listed, never drawn |

Region precision therefore means region and country (plus coordinates at region precision), country
precision only the country, no coordinates.

**Microformats need an `h-entry`.** The block marks the location as a property (`p-location`) of
the post; readers only find it inside the theme's `h-entry`. Without one, the classes are harmless
but nobody reads them. h-adr rather than h-geo: IndieWeb readers (XRay, used by Monocle, Aperture
and Together) and Micropub take an h-adr location with names and coordinates, so a location at
region or country precision still has a name where an h-geo would be empty.

**SEOPress.** SEOPress Free prints no Article schema. With SEOPress PRO, HEJ Location adds
`contentLocation` to the automatic Article schemas (`seopress_schemas_auto_article_json`) and to
manual Article schemas of a post (`seopress_pro_get_json_data_article`), once, and only if none is
set yet. Without an Article schema in SEOPress nothing is added.

**Other SEO plugins and themes** take the Place from `hejlocation_schema_place()` (`null` if the
setting "Schema.org" is off or the location is not public):

```php
// Example: Yoast SEO.
add_filter(
	'wpseo_schema_article',
	static function ( array $data ): array {
		$place = is_singular() ? hejlocation_schema_place( get_queried_object_id() ) : null;

		if ( null !== $place ) {
			$data['contentLocation'] = $place;
		}

		return $data;
	}
);
```

**ActivityPub** (Automattic's plugin, checked with 9.6.0) builds a Place from `geo_*` by itself, but
counts a missing `geo_public` as public and sends coordinates at precision country. HEJ Location
hooks into `activitypub_post_location` (priority 20, after HEJ Microblog) for its enabled content
types: with a HEJ Location location the Place is replaced by the package; with foreign `geo_*` only
(no `_hejlocation_exact`), ActivityPub's Place is kept only if every `geo_public` is exactly `1`, the
post is published without a password and the coordinates are valid and not 0/0, otherwise it is
removed. The data itself is never changed, the content of the post neither. Other content types
stay untouched.

**Filters.** `hejlocation_public_location` may only reduce: return `null` to publish nothing, or
set fields to `null`. Any other change is discarded, so a filter can never publish a finer
coordinate or another place. `hejlocation_schema_place` filters the finished Schema.org Place.

## Blocks

Three dynamic blocks in the category Widgets. They only turn their attributes into the arguments of
the renderers (`Blocks\Blocks`); the editor shows a preview through the same render callback
(`ServerSideRender`), so private locations are not shown there either. Styles and scripts are the
renderers' handles in `block.json` and load only where a block is rendered.

| Block | Attributes | Supports |
|---|---|---|
| `hej-location/map` "Dot map" | `regionType` (`world`, `continent`, `countries`, `auto`), `continent`, `countries` (searchable, names in the site language), `density`, `postTypes`, `showCurrent`, `legend`, `borders` (default on), `label`, `landColor`, `accentColor`, `currentColor` (theme palette entries are stored as `var(--wp--preset--color--…)`) | align wide/full, spacing |
| `hej-location/current` "Current location" | `prefix`, `stalePrefix`, `showTime` | align, spacing, typography, text colour |
| `hej-location/post-location` "Post location" | `showIcon`, `format` (`setting`, `locality_country`, `locality_region_country`); context `postId`, so it works in a query loop and in templates | align, spacing, typography, text colour |

## Bricks

Only while Bricks is the theme (or parent theme). Category "HEJ Location":

| Element | Controls |
|---|---|
| `hej-location-map` "Dot map" | as the map block; colours with the Bricks colour picker (also Bricks variables) |
| `hej-location-current` "Current location" | prefix, prefix after the period, time, typography |
| `hej-location-post-location` "Post location" | map marker, format, typography; the loop post inside a query loop |

In the builder the elements are rendered by the same renderers; `$scripts` re-runs
`hejlocationMapInit()` / `hejlocationCurrentInit()` after every render, so tooltips, keyboard
access and the live state work in the canvas as on the front end.

Dynamic tags (group "HEJ Location"): `{hej_location}` (place name as in the settings, or
`{hej_location:locality_country}` / `{hej_location:locality_region_country}`),
`{hej_location_place}`, `{hej_location_region}`, `{hej_location_country}`,
`{hej_location_country_code}`, `{hej_location_current}`. Only public locations; otherwise an empty
string, so the Bricks condition "is empty" works. Inside a query loop they use the loop post.
`{hej_location_current}` is rendered with the page and not updated behind a page cache; use the
element "Current location" where that matters.

## Statistics

Settings → Places & Location → Statistics (`manage_options`, display only): per enabled post type the
published posts with a location ("8 of 228"), public and private; the number of countries; the top
5 places and countries, public and private apart (private entries marked in words); and a map of
all locations. The figures are on the left, the map with its legend on the right (sticky while
scrolling; one column below about 1200 px). Next to the legend, below the map, a small button group
chooses the frame:
Automatic (default), Europe, World, as plain links (`?tab=stats&region=auto|europe|world`,
whitelisted, no JavaScript needed); beside it the small toggle "Show country borders" (`aria-pressed`)
switches the borders. The state comes only from the query: `&borders=0` is off, without it (or any
other value) on; the frame links keep it and the toggle keeps the frame.
`wp eval-file tests/stats-links.php --use-include` checks every combination. Public means `geo_public` = 1 (without a contradicting value) and no password, as everywhere data leaves the site.

- `Stats\Statistics`: **one** aggregation query per site, cached in the transient
  `hejlocation_stats` with the map revision (`hejlocation_map_rev`), so every change that
  touches a map also renews the figures. Only output coordinates (`geo_*`), never the exact ones.
- The map is the **admin mode** of `Map\Renderer` (`render_admin()`): private places are dashed
  rings, mixed places a dot with a ring, public places filled dots, with a legend for the three
  shapes. It has its own cache prefix (`hejlocation_map_admin_`), no live update and no
  `hejlocation_map_svg` filter; no shortcode, block or element can ask for it.
- "At a Glance" on the dashboard: "8 posts with a location" and "4 countries" (public and
  private summed, no place names; users who may not edit other people's published posts get only the
  public ones), for users with `edit_posts`, linked to the tab for users with
  `manage_options`. Setting "Show in “At a Glance”" in the tab General (`glance`, default on).

## Cleanup

Settings → Places & Location → Advanced, and WP-CLI. Every tool runs a dry run first and lists what it
found; only then can the cleanup start, after one more confirmation. In the browser the real run
needs the token of the dry run before it (`hej-location/v1/cleanup/…`), so exactly what was listed
is changed. Large sites run in steps through the job runner.

- **Invalid 0/0 Geodata**: `geo_*` at 0/0 (`Location::is_null_island()`) is removed from posts
  **without** `_hejlocation_exact`, in the enabled post types (all post types only with
  `--all-post-types`).
- **Duplicated meta fields** (`geo_*`, `_hejlocation_*`): equal values are merged into the oldest
  row; for `geo_public` with different values the restrictive `0` wins; other different values are
  only reported ("conflict"), never changed.
- **Caches**: rendered maps (public and admin), map points, grids, statistics, the name of the
  current location and the place parts (`_hejlocation_parts`). Everything is rebuilt on the next
  read.

```sh
wp hej-location cleanup <null-island|duplicates|caches|all> [--dry-run] [--all-post-types] [--yes]
```

## Privacy

- Settings → Privacy → Policy Guide gets a suggested text (translated): stored coordinates are used
  internally, exact ones only go out with the output precision exact, what becomes public at the output precision (name, coordinates, REST, ActivityPub,
  Schema.org, microformats), the current location, GPS data of photos, who last saved or changed a location, and
  the one-time GeoNames download (IP address of the server).
- Personal data export (`wp_privacy_personal_data_exporters`): the current location of the
  **current site** if the user set it (`set_by`), including its coordinates, and a note how many of
  the user's posts have a location (post locations belong to the posts) and how many posts record
  the user in `_hejlocation_set_by`. A following site only names its source.
- Erasure (`wp_privacy_personal_data_erasers`): empties the current location of the current site
  if the user set it. Post locations stay. So do the records in `_hejlocation_set_by`, with a message:
  without them a scheduled post could set the current location again. Privacy requests are handled per site, so a site
  administrator never sees or changes another site's data.

## Classic widgets

"HEJ Location: Dot map" and "HEJ Location: Current location" (`WP_Widget`) for themes with classic
widget areas: the same options as the blocks, without colours (set the CSS variables in the theme).
No output means no widget at all. The block widget editor offers the blocks instead, so the widgets
are hidden from its "Legacy Widget" block.

## Place database

One database for the whole network (`{$wpdb->base_prefix}hejlocation_places` and
`…_place_names`), shared by all sites. It is a local copy of [GeoNames](https://www.geonames.org/)
data (CC BY 4.0): searching and reverse search never contact another server.

- **Base data** is bundled and imported automatically (admin, cron, WP-CLI or REST
  requests, never on the front end): about 250 countries, 3,800 regions and 240 capitals.
- **Full version**: GeoNames `cities500` (fallback `cities1000`), loaded only on request
  after consent, in the browser (Settings → Places & Location → Place database) or via WP-CLI.
  On multisite only network administrators (`manage_network_options`) may load, update, cancel or reset
  it, on a single site `manage_options`; `Database\Access` is the one place for this. Site administrators
  see the state, with who loaded it on which site, and can recalculate the place names of their site.
  The hint to load it appears on the settings page of the plugin, for users who may.
- Imports always write into `_new` tables and switch over with one atomic `RENAME TABLE`,
  so the old data stays in use until the new data is complete.
- The base data is imported automatically only when the tables are missing or empty, or when
  the status says `base` with an outdated hash and the table holds no more than base data.
  A lost or invalid status is rebuilt from the tables instead (`base` or `unknown`; the
  settings page then asks for an update). A full version is never replaced automatically.
- Tables: `Database\Schema::install()` checks both tables with all columns before it stores the
  schema version. If the database server refuses (missing permission, index limit), nothing is
  printed: the site option `hejlocation_db_failure` keeps the message, there is no import and no
  automatic retry until the next plugin version, and the tab "Place database" shows the reason and
  the button "Try again". Live tables stay untouched if creating or switching the `_new` tables fails.
- Status: site options `hejlocation_db` (dataset, data date, places, imported at/by)
  and `hejlocation_db_schema`. Temporary files go to `uploads/hej-location/` of the
  main site and are removed after every run.
- Place names in German and English, from the site language (`de_*` → de, `en_*` → en,
  otherwise the GeoNames standard name). Search keys are lower case without accents,
  normalized independently of the site language, so "Thu" finds "Thüringen".
- After a database update the settings page suggests recalculating the automatic place
  names of the site (only names with origin `auto` are rewritten).
- On uninstall the database is always removed: it holds no user data.
- Needs MySQL or MariaDB; on SQLite it is switched off (see [Requirements](#requirements)).

Place data: GeoNames (geonames.org), CC BY 4.0.

### REST API

Namespace `hej-location/v1`. Cookie authentication with the `wp_rest` nonce (`wp.apiFetch`)
or Application Passwords.

| Route | Method | Capability | Parameters |
|---|---|---|---|
| `/database/status` | GET | `manage_options` | – |
| `/database/start` | POST | `manage_network_options` on multisite, else `manage_options` | `dataset`: `cities500` (default) or `cities1000` |
| `/database/step` | POST | `manage_network_options` on multisite, else `manage_options` | – (one step of about 10 s) |
| `/database/cancel` | POST | `manage_network_options` on multisite, else `manage_options` | – |
| `/database/reset` | POST | `manage_network_options` on multisite, else `manage_options` | – (back to the base data) |
| `/names/start`, `/names/step`, `/names/cancel` | POST | `manage_options` | – (current site) |
| `/cleanup/status` | GET | `manage_options` | – (current site) |
| `/cleanup/<null-island\|duplicates>/start` | POST | `manage_options` | `dry_run` (default true), `token` (of the finished dry run; needed when `dry_run` is false) |
| `/cleanup/<null-island\|duplicates>/step`, `…/cancel` | POST | `manage_options` | – |
| `/cleanup/caches` | POST | `manage_options` | `dry_run` (default true) |
| `/places` | GET | `edit_posts` | `search` (2–100 chars), `lang` (`de`, `en`, empty), `limit` (1–10) |
| `/places/reverse` | GET | `edit_posts` | `lat`, `lng`, `precision` (`exact`, `locality`, `region`, `country`), `lang` |
| `/posts/<id>/location` | GET, PUT, DELETE | `edit_post` for this post, enabled post type | PUT: `lat`, `lng`, `precision`, `address`, `country_code`, `name_origin`, `source`, `public`, `captured_at`, `use_current` (`''`, `0`, `1`) |
| `/attachments/gps` | GET | `upload_files`, and `edit_post` per image | `ids` (1–50, comma-separated), `refresh` |
| `/current` | GET | public; `context=edit` needs the capability below | `context` (`view`, `edit`) |
| `/map/current` | GET | public | `map` (32 hex characters, from `data-map`) |
| `/current` | PUT, DELETE | `hejlocation_current_capability` (default `publish_posts`), on the source site | PUT: `lat`, `lng`, `precision`, `address`, `name_origin`, `source` (`manual`, `device`) |

Search and reverse results contain `address` (the name as it would be stored, in the
site's name format); a search hit found through another name has it in `matched`. The
reverse result has `limited: true` while only the base data is loaded (then at most a country).

`/posts/<id>/location` answers `{ location, legacy }`: `location` with the **exact**
coordinates (for editors only, never public), `legacy` with foreign `geo_*` data that can be
adopted. `/attachments/gps` lists only images with GPS data (`id`, `filename`, `thumbnail`,
`captured_at`, `lat`, `lng`); images the user may not edit are left out silently.

`GET /current` answers `{ current, mode }` with `current` = `name` (in the site language),
`country_code`, `precision`, `event_at`, `expires_at`, `stale`, or null; switched off only
`{ "current": null }`. **No coordinates**, `Cache-Control: public, max-age=60`. The edit context,
`PUT` and `DELETE` answer with the editor state (also without coordinates): `active`, `problem`,
`following`, `source_site`, `shared_with`, `current` plus `stored_precision`, `source`, `post`,
`set_at`, `set_by`. `PUT` and `DELETE` answer 409 while the current location is switched off.

Search order: one score per place, `log10(population + 10)` + 2 for a name equal to the query
− 0.25 per character the matching name is longer + 0.4 for localities.

### WP-CLI

```sh
wp hej-location db status [--format=json]
wp hej-location db import [--dataset=cities500|cities1000] [--file=<zip-or-txt>] [--resume]
wp hej-location db cancel
wp hej-location db reset [--yes]
wp hej-location places search <query> [--lang=de|en|] [--limit=10]
wp hej-location places reverse <lat> <lng> [--precision=region] [--lang=de]
wp hej-location names recalculate      # per site, use --url
wp hej-location adopt [--post_type=<type>] [--dry-run]   # adopt foreign geo_* data, per site
wp hej-location current get [--format=json]              # per site, use --url
wp hej-location current set <query> [--precision=region] [--name=<typed name>]
wp hej-location current set --lat=50.927 --lng=11.589
wp hej-location current clear [--yes]
wp hej-location map render [--region=world|auto|continent:EU|country:DE,AT,CH] [--density=coarse|normal|fine]
    [--post_types=post,hej_micro] [--show_current] [--label=<title>] [--legend] [--no-borders] [--land=<color>] [--accent=<color>]
    [--current_color=<color>] [--output=<file.svg|file.html>] [--no-cache]
wp hej-location map stats                                # per site: locations, revision, cache state, map data
wp hej-location map flush                                # raise the map revision, delete the map caches
wp hej-location cleanup <null-island|duplicates|caches|all> [--dry-run] [--all-post-types] [--yes]
```

`map render` prints size, border style, grid nodes, land dots, border gaps, border dots,
highlighted dots, posts and country-only posts. `wp eval-file tests/borders.php --use-include`
checks the borders of the world, Europe, `country:DE,AT,CH` and `auto` in both styles (auto picks
the expected style; gap: no countries touching, every country keeps a dot, Liechtenstein,
Luxembourg and Andorra on the map of Europe, DE/PL and DE/CH as gaps, no place in a gap; shade: no
dot removed, the line one dot wide, small countries unshaded, places as without borders).
`--output` writes the SVG element alone (`*.svg`) or a page with the stylesheet and
script inlined to try it in a browser (`*.html`).

### PHP API

```php
use HejChris\HejLocation\Places\{ Providers, Formatter, Language };
use HejChris\HejLocation\Location\Precision;

$provider = Providers::active();
$places   = $provider->search( 'Jen', Language::current(), 10 );         // Place[]
$place    = $provider->reverse( 50.927, 11.589, 'de', Precision::REGION ); // ?Place
$address  = ( new Formatter() )->format( $place );                        // "Thüringen, Deutschland"
```

Own providers implement `HejChris\HejLocation\Places\Provider`; batch jobs implement
`HejChris\HejLocation\Jobs\Job` and run through `Job_Runner` (state as option, lock with expiry,
time budget per step).

## Hooks

Since 1.0.4 every hook of HEJ Location is named `hejlocation_…`; for the names before see
[Update from 1.0.3 or older](#update-from-103-or-older). There are no aliases.
Hooks of other code (`hej_microblog_…`, WordPress, Bricks, SEOPress, ActivityPub) keep their names.

| Hook | Type | Parameters |
|---|---|---|
| `hejlocation_available_post_types` | filter | `string[] $post_types` – post types offered in the settings (default: `public` and `show_ui`, without `bricks_template`, which the filter may add back; never `attachment`) |
| `hejlocation_post_types` | filter | `string[] $post_types` – enabled post types |
| `hejlocation_default_settings` | filter | `array $defaults` |
| `hejlocation_precision_decimals` | filter | `int $decimals`, `Precision $precision` |
| `hejlocation_location_saved` | action | `int $post_id`, `Location $location` |
| `hejlocation_location_deleted` | action | `int $post_id` |
| `hejlocation_name_updated` | action | `int $post_id`, `string $address`, `string $country_code` – an automatic name was recalculated |
| `hejlocation_providers` | filter | `array<string, Provider> $providers` |
| `hejlocation_active_provider` | filter | `string $id` (default `geonames`) |
| `hejlocation_format_address` | filter | `string $address`, `Place $place`, `string $format` |
| `hejlocation_place_language` | filter | `string $lang`, `string $locale` – only `de`, `en`, `''` accepted |
| `hejlocation_database_updated` | action | `string $dataset` – after the place database was replaced |
| `hejlocation_place_database_supported` | filter | `bool $supported` – may only switch the place database off (default: off on SQLite; since 1.0.0) |
| `hejlocation_jobs` | filter | `array<string, Job> $jobs` |
| `hejlocation_job_time_budget` | filter | `int $seconds` per job step (1–60, default 10) |
| `hejlocation_uninstalled` | action | – (after the per-site cleanup) |
| `hejlocation_caches_flushed` | action | – (after the caches of the site were reset; since 0.8.0) |
| `hejlocation_accuracy_thresholds` | filter | `array{exact: int, locality: int, region: int}` – GPS accuracy limits in metres for the suggested precision (default 100 / 5,000 / 50,000) |
| `hejlocation_current_capability` | filter | `string $capability` – needed to set the current location (default `publish_posts`), checked on the source site |
| `hejlocation_current_publish_window` | filter | `int $seconds` – how far a post date may lie back for "published now" (default 3600) |
| `hejlocation_current_photo_window` | filter | `int $seconds` – how old a photo may be to count as fresh (default 86400) |
| `hejlocation_current_text` | filter | `string $template`, `string $state` (`current`, `stale`), `array $atts` – text template with `{place}` and `{time}`, used by PHP and the front-end script |
| `hejlocation_current_updated` | action | `Current_Location $location`, `int $site_id` (source) |
| `hejlocation_current_cleared` | action | `int $site_id` (source) |
| `hejlocation_use_current_changed` | action | `int $post_id`, `string $value` (`''`, `0`, `1`) |
| `hejlocation_map_continents` | filter | `array<string, array{float, float, float, float}>` – continent frames (south, west, north, east) by code for `continent:XX` |
| `hejlocation_map_density` | filter | `int $target`, `string $density` – land dots of a density (100–20,000) |
| `hejlocation_map_level` | filter | `int $level`, `int $count`, `int $max` – level 1–4 of a dot |
| `hejlocation_map_points` | filter | `array $rows` – grouped public locations (`type`, `lat`, `lng`, `address`, `precision`, `country`, `count`) before they are cached; never add exact coordinates |
| `hejlocation_map_svg` | filter | `string $markup`, `array $args` – markup of a map |
| `hejlocation_public_location` | filter | `array $package`, `int $post_id` – the public package of a post; may only reduce (return `null`, or set fields to `null`; other changes are discarded) (since 0.7.0) |
| `hejlocation_schema_place` | filter | `array $place`, `int $post_id` – Schema.org Place for `contentLocation`; `null` for none (since 0.7.0) |
| `hejlocation_post_location_html` | filter | `string $markup`, `int $post_id`, `array $args` – markup of a post location (since 0.6.0) |
| `hejlocation_attachment_gps` | filter | `null\|array{lat, lng, captured_at}`, `int $attachment_id` – **integration hook**, runs before the image file is read; return the GPS data of images whose files no longer contain it (e.g. HEJ Microblog), or null. `captured_at`: Unix time or ISO 8601. Not cached. Named `hejlocation/attachment_gps` up to 0.9.0. |

PHP API:

```php
use HejChris\HejLocation\Location\{ Location, Precision, Name_Origin, Source, Repository };

$repository = new Repository();
$repository->save( $post_id, new Location( 38.717, -9.139, 'Lisbon, Portugal', 'PT', Precision::LOCALITY, Name_Origin::AUTO, Source::DEVICE, true ) );
$location = $repository->get( $post_id ); // ?Location
```

`Location` has an optional last parameter `captured_at` (Unix time, UTC).

```php
use HejChris\HejLocation\Location\Public_Location;

$package = ( new Public_Location() )->for_post( $post_id ); // ?array, see "What goes out"
$place   = hejlocation_schema_place( $post_id );           // ?array, Schema.org Place
```

```php
use HejChris\HejLocation\Current\{ Store, Public_State };

$store   = new Store();                        // resolves the follow model
$details = ( new Public_State( $store ) )->details(); // ?array, no coordinates
```
`Provider` implementations need `is_limited(): bool` since 0.3.0 (true while `reverse()` can
answer at most with a country).

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
