# HEJ Location

WordPress plugin that attaches locations to posts of any post type, keeps a
current location and shows places as a dot map. Target: release
on WordPress.org. Works per site; may be network-activated on multisite.

## Concept

- A post has a location only if `_hejlocation_exact` exists.
- Two precisions:
  - Storage precision (setting `storage_precision`, default exact) applies to
    `_hejlocation_exact`. Anything finer is discarded on save.
  - Output precision (per post `_hejlocation_precision`, default setting
    `output_precision`) applies to `geo_latitude` / `geo_longitude`.
  - The output precision is never finer than the storage precision:
    `Precision::coarser()` wins. It compares the fixed order `rank()`
    (exact < locality < region < country), never the filterable `decimals()`.
- Privacy first: missing `geo_public` means private, and so does any value but `1` next to a `1`.
  `Location\Visibility` is the one rule (`is_public()`, `sql()`, `group_sql()`); never compare `geo_public`
  anywhere else. Of other duplicated fields the first row counts (`Visibility::first_value_sql()`). `_hejlocation_exact` is
  never output anywhere (REST, front end, Schema.org). Public output uses `geo_*` at the
  output precision (default locality), which is exact only if "Exact" is chosen.
- `geo_*` follow the WordPress Geodata convention and are shared with other
  code (the plugin HEJ Microblog, Simple Location).
  `Meta_Registry` registers them on `init` priority 25 only where no one else
  did, because HEJ Microblog registers them (priority 20) with REST access for
  its editor. Types as in Microblog: strings, `geo_public` integer 0/1.
- Uninstall deletes `geo_*` only on posts with `_hejlocation_exact`, so
  Geodata of other plugins stays.
- All meta keys are constants in `Meta\Meta_Registry`; `Repository` is the
  only class that maps a `Location` to meta.
- Options per site: `hejlocation_settings` (array, `Settings`),
  `hejlocation_version` (data version for later migrations).
- The settings page has tabs, each its own form. A form sends `_tab`; `Settings::sanitize()` then
  takes only that tab's fields (`Settings::TAB_FIELDS`) and keeps the stored rest. Without `_tab`
  (code calling `update_option()`) the input must be complete.
- No location meta in the REST API (`show_in_rest => false`). Only exception:
  `_hejlocation_rev` (counter, `edit` context) so the block editor can mark the post
  dirty. Locations go through `hej-location/v1/posts/<id>/location` (editors only, exact
  coordinates included) and are saved with the post (`editor.savePost`), never immediately.
- The own meta keys have the auth callback `__return_false` (no XML-RPC or custom field writes), except
  `_hejlocation_rev`; the code writes them after its own `edit_post` check.
- `Location_Input` is the one validation for REST and the classic meta box;
  `Legacy_Geo` the one rule set for adopting foreign `geo_*`.
- SQLite: `Database\Engine::is_supported()` is the one check (DB_ENGINE, SQLITE_DB_DROPIN_VERSION or
  the `$wpdb` class; filter `hejlocation_place_database_supported` may only switch off). Without it:
  no tables, import or swap, no `database/…`/`names/…` routes, CLI `db`/`places`/`names` stop,
  search/reverse answer empty, tab and system status show `Engine::notice()`. Everything else works.
- The place database is shared by the network. `Database\Access` is the one place for the capability to
  change it (`manage_network_options` on multisite, else `manage_options`): REST, tab, notice, editor link.
  `database/status`, `names/*` and `cleanup/*` stay at `manage_options`. `Upgrader` imports base data only into
  empty tables or over explicit, outdated `base` data no larger than `Status::base_limit()`;
  a lost status is rebuilt (`Status::reconstruct()`). When faking the status in tests, still
  set the upgrade lock (`pre_site_transient_hejlocation_db_upgrade_lock`).
- Place tables: `Schema::install()` verifies tables and columns before it stores the version. A failure goes
  to the site option `hejlocation_db_failure` (`Database\Failure`, valid for the running plugin version):
  nothing printed, no import, no automatic retry; `Admin\Database_Retry` shows it with "Try again".
  Index `lang_search` stays below 767 bytes (`search_key(180)`). No query unless `Schema::is_ready()`.
- Who may see that private locations exist in lists and counts: `Visibility::can_list_private()` (edit others' and
  published posts of the type), used by `List_Filter` (select and query) and `Glance`.
- Meta box nonce: `Meta_Box::nonce_action( $post_id )`, one per post.
- Precision follows a region/country reverse answer (`Place::limit()`), never the other way.
- Current location: option `hejlocation_current` (`{ rev, location }`, last state only) on sites
  with their own one. `Current\Store` is the only access point and resolves "follow"
  (`current_source_site`; no chains, `Network::is_valid_source()`). Main switch `current_enabled`
  (default off) on the showing site and on the source. Coordinates never leave the server: public
  REST, editor REST and shortcode carry names only. "Newest wins" by `event_at`, except updates
  from the same post. `_hejlocation_use_current` is tri-state (missing = automatic by
  `Current\Freshness`) and is written before `Repository::save()` so `location_saved` sees it.
  Setting it through a post (`Post_Listener::is_permitted()`) needs `Store::can_set()` for the author, the
  logged-in user (not in cron) and every user in `_hejlocation_set_by`. `Repository::save()` and
  `set_use_current()` record the user; users without the right are also recorded when they schedule the
  post or change `geo_*` (`on_meta()`, renamed fields through `Meta\Renamed_Fields`). A permitted user
  replaces a record only by saving. Emptying never asks for the right.
  The cached name (`Current\Resolver`) is keyed by revision and `set_at`, so following sites never
  show an old name.
- Dot map: `Map\Renderer` is the only renderer (shortcode, `hejlocation_map()`, later blocks). It
  reads only `Map\Points` (or, in the admin mode, the rows of `Stats\Statistics`) (public, published, no password, enabled types, `geo_*` output
  coordinates, marker `_hejlocation_exact` required) and moves every place to a grid node.
  Country-precision places are listed, never drawn. The current location appears only at its public
  level, in use and not stale, never at level country; the map shows grid nodes, never coordinates.
- Country borders (`borders`, default on, also for old blocks/widgets/Bricks elements; one switch, no
  more UI): `Map\Borders` picks the border dots (eight neighbours; the country with more dots in the
  frame gives way; every country keeps a dot; sea is no border). Style by dot spacing
  (`Grid::GAP_MAX_KM`, filter `hejlocation_map_border_style`): gap leaves them out (`locate()` then
  uses only remaining nodes, own country first), shade keeps every dot and draws them `is-border`
  (places as without borders). Countries without a node claim one (never a country's last, never at
  sea). Borders off must stay byte for byte the old map. `tests/borders.php` checks it.
- Map caches: revision option `hejlocation_map_rev`, raised by `Map\Invalidator` (once per request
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
  (reverse on `_hejlocation_exact` at the output precision, `Place::limit()`), never from the rounded
  `geo_*`; cached in `_hejlocation_parts` (one entry). The name job and `location_saved` keep it current.
- Map colours: `land`, `accent`, `current_color` through `Map\Colors` as CSS variables; the four levels
  are derived from the accent in `map.css` (`color-mix`), no separate level pickers.
- Live current location on maps: `Rest\Map_Controller` accepts only the md5 of a rendered map's cache
  key (the transient stores its args), never free parameters, and answers grid positions, never
  coordinates.
- Outside: `Location\Public_Location::for_post()` is the one source for everything structured that leaves
  the site (REST field `hejlocation` in `wp/v2`, microformats `p-location h-adr` in `Post_Renderer`,
  Schema.org Place via `Schema\Schema_Place` → SEOPress / `hejlocation_schema_place()`, ActivityPub
  `location`). Only public, published, no password (`post_password`, not the visitor cookie), enabled
  type; coordinates only `geo_*`, none at precision country. Filter `hejlocation_public_location` may
  only reduce (enforced). No own JSON-LD. ActivityPub: foreign `geo_*` (no marker) on enabled types kept
  only with `geo_public` 1, published, no password, not 0/0; data never changed.
- Statistics: `Stats\Statistics` is one aggregation query per site (published posts of enabled types,
  public = `Visibility` and no password), cached in `hejlocation_stats` `{ rev, data }` with the map
  revision; only `geo_*` coordinates. Shown in the tab Statistics (`manage_options`) and, summed and
  without place names, in "At a Glance" (`edit_posts`, setting `glance`).
- Admin map: `Map\Renderer::render_admin()` is the only admin mode (rows from `Statistics`, private
  places by shape: dashed ring, mixed dot with ring). Own prefix `hejlocation_map_admin_` (never the
  public transient, never matched by `stored_args()`), no live endpoint, no `map_svg` filter, only
  called from the tab Statistics; `args()` has no admin switch.
- Cleanup (`Cleanup\*`, tab Advanced, `wp hej-location cleanup`): always a dry run first; the real run
  in the browser needs the dry run's token. 0/0 `geo_*` only on posts without `_hejlocation_exact`;
  duplicates: equal values merged, `geo_public` conflicts → `0`, other conflicts only reported.
  `Cleanup\Caches` is the one list of caches (uninstaller and `map flush` use it).
- Privacy (`Privacy\*`): policy text on `admin_init`; export and erasure only of the current site's own
  current location set by the user (`set_by`), never other sites; post locations stay with the posts.
- Translations: WordPress loads the bundled de_DE through the header `Domain Path`; no `load_plugin_textdomain()`.
  WordPress before 7.2 does this only for plugins activated per site, not network-activated (then PHP strings
  need a language pack).
- Bundled data is only `.txt` (tab-separated) and `.json` (WordPress.org forbids compressed files and
  questions unknown types such as `.raster`, `.tsv`, `.bin`). `map-countries.json` is run-length encoded;
  `Map_Data::decode()` validates it, anything wrong means no map. `data-info.json` may list `previous_sha256` of the same content.
- HEJ Microblog (`Integration\Microblog`): hides its location UI through `hej_microblog_location_ui` and
  the old `hej_micro/location_ui`; the GPS bridge on `hejlocation_attachment_gps` runs at `PHP_INT_MAX`
  and only answers null (HEJ Microblog's own answer wins), from `hej_microblog_get_attachment_gps()`, else
  `hej_micro_get_attachment_gps()`, else `_hej_micro_gps`. The old names go once HEJ Microblog 1.0.0 is out.
- Bricks is a theme: `Bricks\Integration` hooks in on `after_setup_theme` only if `\Bricks\Elements`
  exists; PHPStan knows Bricks through `tests/phpstan/bricks-stubs.php`. `map.js`/`current.js` expose
  idempotent `window.hejlocationMapInit()` / `hejlocationCurrentInit()` for the builder (`$scripts`).

## Tech constraints

- PHP 8.3+, WordPress 6.8+. `declare(strict_types=1);` in every PHP file.
- Namespace `HejChris\HejLocation\`, PSR-4 from `src/` via `src/Autoloader.php`
  (no Composer autoloader at runtime, no runtime dependencies).
- Prefix `hejlocation_` for options, meta, hooks, functions, shortcodes and tables, constants `HEJLOCATION_*`,
  script and style handles `hejlocation-*`. Exception: `geo_*`. WordPress.org cuts prefixes at the first
  underscore, so never `hej_…`. Up to 1.0.3 the prefix was `hej_location_`: the released plugin has no
  code for the old names; only `bin/migrate-prefix.php` knows them. Kept on purpose: the Bricks
  dynamic tags `{hej_location…}`, CSS classes, block names, REST namespace (slug).
- Slug and text domain `hej-location`. Display name "HEJ Location".
- Class names in WordPress style (`Settings_Page`), file name = class name;
  methods and variables snake_case.
- License GPL-2.0-or-later. No external requests.

## Commands

Development runs on a local multisite. The exact WP-CLI command (PHP binary, `--url`), the site
numbers and which sites hold real data are in `CLAUDE.local.md` (gitignored, never shipped); read it
before running WP-CLI.

- `composer lint` / `composer lint:fix` — PHPCS (WPCS 3 + PHPCompatibility)
- `composer analyse` — PHPStan level 6
- `npm ci`, `npm run build` (src-js/ → build/, wp-scripts; entry points editor, metabox, dashboard, blocks), `npm run start`,
  `npm run lint:js` (src-js, assets/js/map.js, assets/js/current.js), `npm run lint:css`. Node version in `.nvmrc`. `build/` is gitignored
  but goes into the release ZIP. `@wordpress/*` imports are WordPress externals, not
  npm dependencies (see `eslint.config.cjs`).
- `npm run build`, then
  `wp i18n make-pot . languages/hej-location.pot --exclude=vendor,bin,tests,.cache,node_modules,src-js,dist`
  (JS strings are read from `build/` so the JSON hashes match the loaded files),
  then `wp i18n update-po languages/hej-location.pot languages/`, translate, and run
  `wp i18n make-mo languages` and `wp i18n make-json languages` (WP-CLI 3 has no `--no-purge`)
- `wp eval-file tests/search-ranking.php --use-include` — search order cases (full database)
- `wp eval-file tests/borders.php --use-include` — country borders of world, Europe, DE,AT,CH and auto
- `wp eval-file tests/stats-links.php --use-include` — links of the statistics map (region × borders)
- `wp eval-file tests/visibility.php --use-include`, `tests/database-permissions.php`, `tests/current-permissions.php` —
  contradicting `geo_*`, rights on the place database and on the current location; they publish test posts
  and delete them again
- `wp eval-file tests/microformats.php [<post-id>…] --use-include` — parses the block's microformats with
  php-mf2 (dev dependency `mf2/mf2`)
- `wp eval-file tests/map-data.php`, `list-filter.php`, `schema-failure.php` (own table prefix), each with
  `--use-include`; `tests/migrate-prefix.php temporary-site --use-include` only on a throwaway site
- `bin/migrate-prefix.php` — moves 1.0.3 data to the new prefix, dry run by default (README "Update from
  1.0.3 or older"); on sites with real data the user runs it
- `wp hej-location current get|set|clear` — current location per site (`--url`)
- Test posts only where `CLAUDE.local.md` allows them (ActivityPub and SEOPress automations run on
  some sites).
- `composer build-data` — rebuilds `data/` from GeoNames (dev only, cache in `.cache/geonames/`)
- `composer build-map` — rebuilds the map raster in `data/` from Natural Earth (dev only, cache in
  `.cache/naturalearth/`; needs `build-data` once)
- `wp hej-location map render --region=… --output=tests/output/x.svg|.html`, `map stats`, `map flush`
  (`tests/output/` is gitignored)
- `wp hej-location cleanup <null-island|duplicates|caches|all> [--dry-run] [--all-post-types] [--yes]`
  (on sites with real data only `--dry-run`; the user runs real cleanups)
- `composer screenshots` (`bin/screenshots/run.sh [setup|capture|teardown]`) — WordPress.org screenshots into
  `.wordpress-org/` via a temporary multisite site `/screenshots/` (guard mu-plugin, deleted afterwards with proof);
  the Playground blueprint waits for SQLite support of the place database
- `composer release` (npm ci, build, `bin/build-release.sh` → `dist/`), `bin/build-release.sh --dir-only`,
  `bin/check-version.sh <version>`; Plugin Check on the release files:
  `wp plugin check "$PWD/dist/hej-location" --slug=hej-location` (0 errors; since 0.10.0 the
  remaining warnings are `set_time_limit` in `Job_Runner`
  and table names in SQL)

After every change to PHP files run `composer lint` and `composer analyse`
and fix everything before reporting a task as done.

## Repository format

The repository uses the SHA-256 object format. `actions/checkout` cannot
fetch from it, so `.github/workflows/lint.yml` checks out with plain git
(`git init --object-format=sha256`, fetch, `checkout --detach FETCH_HEAD`).
Any other action that checks out the repository itself needs the same workaround.

## Release rules

- `.distignore` is the one rule for what ships (`bin/build-release.sh` locally and in CI, and so
  what goes to SVN `trunk/`). New dev-only files go there. `CHANGELOG.md` does not ship (old names).
- Versions: plugin header, `HEJLOCATION_VERSION`, `readme.txt` Stable tag, `package.json` and both fields
  of `package-lock.json`; `bin/check-version.sh` must pass, and `CHANGELOG.md` needs the section (it is the
  release text). `readme.txt` gets a shortened changelog entry and an upgrade notice.
- Tags are annotated (`git tag -a <ver> -m "…"`), pushed by the user. `release.yml` makes a GitHub release
  (pre-release below 1.0.0, normal release from 1.0.0) and nothing else: no workflow deploys to WordPress.org.
- WordPress.org is released by hand through SVN (README "Releasing to WordPress.org (manual SVN)"):
  `bin/check-version.sh` green first, `dist/hej-location/` → `trunk/` (`rsync --delete`), `.wordpress-org/*`
  (without its README) → `assets/`, `svn add`/`rm`, `svn cp trunk tags/<ver>`, check Stable tag, `svn ci`.
  The user runs SVN. `.wordpress-org/` is the source of `assets/` and stays out of the ZIP.
- Before a release: Plugin Check on `dist/hej-location` without errors.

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
- Never run the uninstaller against a site with real `geo_*` data (see `CLAUDE.local.md`).
- Keep personal details out of tracked files: no real place names of the user, post IDs, local
  paths or hostnames; examples use neutral places (Lisbon, Berlin …). Local details go to
  `CLAUDE.local.md`.
- Commit messages: Conventional Commits, no Co-Authored-By trailer.
