# HEJ Location

WordPress plugin that attaches locations to posts of any post type, keeps a
current location and shows places as a dot map. Target: release
on WordPress.org. Works per site; may be network-activated on multisite.

## Concept

- A post has a location only if `_hej_location_exact` exists.
- Two precisions:
  - Storage precision (setting `storage_precision`, default exact) applies to
    `_hej_location_exact`. Anything finer is discarded on save.
  - Output precision (per post `_hej_location_precision`, default setting
    `output_precision`) applies to `geo_latitude` / `geo_longitude`.
  - The output precision is never finer than the storage precision:
    `Precision::coarser()` wins. It compares the fixed order `rank()`
    (exact < locality < region < country), never the filterable `decimals()`.
- Privacy first: missing `geo_public` means private. Exact coordinates are
  never output anywhere (REST, front end, Schema.org).
- `geo_*` follow the WordPress Geodata convention and are shared with other
  code (HEJ Microblog in the theme module `hej-microblog`, Simple Location).
  `Meta_Registry` registers them on `init` priority 25 only where no one else
  did, because HEJ Microblog registers them (priority 20) with REST access for
  its editor. Types as in Microblog: strings, `geo_public` integer 0/1.
- Uninstall deletes `geo_*` only on posts with `_hej_location_exact`, so
  Geodata of other plugins stays.
- All meta keys are constants in `Meta\Meta_Registry`; `Repository` is the
  only class that maps a `Location` to meta.
- Options per site: `hej_location_settings` (array, `Settings`),
  `hej_location_version` (data version for later migrations).
- The settings page has tabs, each its own form. A form sends `_tab`; `Settings::sanitize()` then
  takes only that tab's fields (`Settings::TAB_FIELDS`) and keeps the stored rest. Without `_tab`
  (code calling `update_option()`) the input must be complete.
- No location meta in the REST API (`show_in_rest => false`). Only exception:
  `_hej_location_rev` (counter, `edit` context) so the block editor can mark the post
  dirty. Locations go through `hej-location/v1/posts/<id>/location` (editors only, exact
  coordinates included) and are saved with the post (`editor.savePost`), never immediately.
- `Location_Input` is the one validation for REST and the classic meta box;
  `Legacy_Geo` the one rule set for adopting foreign `geo_*`.
- The place database is shared by the network. `Upgrader` imports base data only into
  empty tables or over explicit, outdated `base` data no larger than `Status::base_limit()`;
  a lost status is rebuilt (`Status::reconstruct()`). When faking the status in tests, still
  set the upgrade lock (`pre_site_transient_hej_location_db_upgrade_lock`).
- Precision follows a region/country reverse answer (`Place::limit()`), never the other way.
- Current location: option `hej_location_current` (`{ rev, location }`, last state only) on sites
  with their own one. `Current\Store` is the only access point and resolves "follow"
  (`current_source_site`; no chains, `Network::is_valid_source()`). Main switch `current_enabled`
  (default off) on the showing site and on the source. Coordinates never leave the server: public
  REST, editor REST and shortcode carry names only. "Newest wins" by `event_at`, except updates
  from the same post. `_hej_location_use_current` is tri-state (missing = automatic by
  `Current\Freshness`) and is written before `Repository::save()` so `location_saved` sees it.
  The cached name (`Current\Resolver`) is keyed by revision and `set_at`, so following sites never
  show an old name.
- Dot map: `Map\Renderer` is the only renderer (shortcode, `hej_location_map()`, later blocks). It
  reads only `Map\Points` (public, published, no password, enabled types, `geo_*` output
  coordinates, marker `_hej_location_exact` required) and moves every place to a grid node.
  Country-precision places are listed, never drawn. The current location appears only at its public
  level, in use and not stale, never at level country; the map shows grid nodes, never coordinates.
- Map caches: revision option `hej_location_map_rev`, raised by `Map\Invalidator` (once per request
  and site). Transients hold `{ rev, … }` under a key without the revision and are overwritten when
  it differs, never one entry per revision. The unpacked raster (6.5 MB) never goes into the object
  cache; grids do. Map data in `data/` comes from `composer build-map` (Natural Earth, public domain).
- Date line: only the world uses 180° W as `Projection`'s western meridian; every other region is
  centred on its own middle (`Region::west()`, `Region::arc()`), and `Grid` carries that meridian.
  Country bboxes in `map-info.json` may have an east beyond 180.
- Output building blocks (blocks in `blocks/` + `Blocks\Blocks`, `Bricks\*`, `Widgets\*`) only map
  their settings to the renderers: `Map\Renderer`, `Current\Renderer`, `Location\Post_Renderer`.
  Never a second render logic. Empty renderer output means no output at all (no wrapper, no widget).
- Post location: `Location\Post_Renderer` shows only public locations (not with a required password).
  Other formats and single parts come from `Location\Place_Parts`, looked up like the automatic name
  (reverse on `_hej_location_exact` at the output precision, `Place::limit()`), never from the rounded
  `geo_*`; cached in `_hej_location_parts` (one entry). The name job and `location_saved` keep it current.
- Map colours: `land`, `accent`, `current_color` through `Map\Colors` as CSS variables; the four levels
  are derived from the accent in `map.css` (`color-mix`), no separate level pickers.
- Live current location on maps: `Rest\Map_Controller` accepts only the md5 of a rendered map's cache
  key (the transient stores its args), never free parameters, and answers grid positions, never
  coordinates.
- Outside: `Location\Public_Location::for_post()` is the one source for everything structured that leaves
  the site (REST field `hej_location` in `wp/v2`, microformats `p-location h-adr` in `Post_Renderer`,
  Schema.org Place via `Schema\Schema_Place` → SEOPress / `hej_location_schema_place()`, ActivityPub
  `location`). Only public, published, no password (`post_password`, not the visitor cookie), enabled
  type; coordinates only `geo_*`, none at precision country. Filter `hej_location/public_location` may
  only reduce (enforced). No own JSON-LD. ActivityPub: foreign `geo_*` (no marker) on enabled types kept
  only with `geo_public` 1, published, no password, not 0/0; data never changed.
- Bricks is a theme: `Bricks\Integration` hooks in on `after_setup_theme` only if `\Bricks\Elements`
  exists; PHPStan knows Bricks through `tests/phpstan/bricks-stubs.php`. `map.js`/`current.js` expose
  idempotent `window.hejLocationMapInit()` / `hejLocationCurrentInit()` for the builder (`$scripts`).

## Tech constraints

- PHP 8.3+, WordPress 6.7+. `declare(strict_types=1);` in every PHP file.
- Namespace `HejChris\Location\`, PSR-4 from `src/` via `src/Autoloader.php`
  (no Composer autoloader at runtime, no runtime dependencies).
- Prefix `hej_location_` for options and meta, hooks `hej_location/…`,
  constants `HEJ_LOCATION_*`. Exception: `geo_*`.
- Slug and text domain `hej-location`. Display name "HEJ Location".
- Class names in WordPress style (`Settings_Page`), file name = class name;
  methods and variables snake_case.
- License GPL-2.0-or-later. No external requests.

## Commands

PHP: Homebrew CLI PHP works for Composer. WP-CLI needs MAMP's PHP:
`/Applications/MAMP/bin/php/php8.4.27/bin/php /opt/homebrew/bin/wp --url=https://wpmu-ckx.local:8890/chku/`
(Site 2 = DE, Site 3 = EN).

- `composer lint` / `composer lint:fix` — PHPCS (WPCS 3 + PHPCompatibility)
- `composer analyse` — PHPStan level 6
- `npm ci`, `npm run build` (src-js/ → build/, wp-scripts; entry points editor, metabox, dashboard, blocks), `npm run start`,
  `npm run lint:js` (src-js, assets/js/map.js, assets/js/current.js), `npm run lint:css`. Node version in `.nvmrc`. `build/` is gitignored
  but goes into the release ZIP. `@wordpress/*` imports are WordPress externals, not
  npm dependencies (see `eslint.config.cjs`).
- `npm run build`, then
  `wp i18n make-pot . languages/hej-location.pot --exclude=vendor,bin,tests,.cache,node_modules,src-js`
  (JS strings are read from `build/` so the JSON hashes match the loaded files),
  then `wp i18n update-po languages/hej-location.pot languages/`, translate, and run
  `wp i18n make-mo languages` and `wp i18n make-json languages` (WP-CLI 3 has no `--no-purge`)
- `wp eval-file tests/search-ranking.php --use-include` — search order cases (full database)
- `wp eval-file tests/microformats.php [<post-id>…] --use-include` — parses the block's microformats with
  php-mf2 (dev dependency `mf2/mf2`)
- `wp hej-location current get|set|clear` — current location per site (`--url`)
- Test posts on Site 2 only as `post` (ActivityPub federates `hej_micro` there); Site 7 has SEOPress
  instant indexing automation enabled, so do not publish test posts there.
- `composer build-data` — rebuilds `data/` from GeoNames (dev only, cache in `.cache/geonames/`)
- `composer build-map` — rebuilds the map raster in `data/` from Natural Earth (dev only, cache in
  `.cache/naturalearth/`; needs `build-data` once)
- `wp hej-location map render --region=… --output=tests/output/x.svg|.html`, `map stats`, `map flush`
  (`tests/output/` is gitignored)

After every change to PHP files run `composer lint` and `composer analyse`
and fix everything before reporting a task as done.

## Repository format

The repository uses the SHA-256 object format. `actions/checkout` cannot
fetch from it, so `.github/workflows/lint.yml` checks out with plain git
(`git init --object-format=sha256`, fetch, `checkout --detach FETCH_HEAD`).
Any other action that checks out the repository itself needs the same workaround.

## Coding rules

- WPCS 3: tabs, Yoda conditions, long `array()`, full docblocks.
- Strict return types. No parameter types on hook callbacks (other plugins
  may pass anything); validate inside.
- Small classes with one job; extensible via filters and actions.
- Comment the WHY, not the WHAT.
- Strings, code and docs in English; German translation in Du-Form
  (Ort, Standort, Genauigkeit, Inhaltstypen, Ortsdatenbank).

## Security rules

- Capability checks (`manage_options` for settings, `edit_post` for meta).
- Settings API for nonces and saving, with `Settings::sanitize()`.
- Sanitize on input (whitelists for enums and post types), escape late on output.
- Database only via WordPress APIs or `$wpdb->prepare()`; phpcs ignores only
  per line with a reason.
- `defined( 'ABSPATH' ) || exit;` in every file (`WP_UNINSTALL_PLUGIN` in uninstall.php).

## Workflow

- Git is done by the user: no commits, branches or pushes.
- Do not edit `vendor/`. Do not add dependencies without asking.
- Never run the uninstaller against Site 2: it has real `geo_*` data.
- Commit messages: Conventional Commits, no Co-Authored-By trailer.
