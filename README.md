# HEJ Location

Attaches locations to posts of any post type. Later versions will add a current location and a point map of all places.
Privacy comes first: precise coordinates are never shown, and a location is private unless it is marked public.

> **Status: 0.x – in development, private.** 0.1.0 laid the foundation (data model,
> settings, uninstall, translations). 0.2.0 adds the local place database with search
> and reverse search. There is no editor UI and no front-end output yet.

## Requirements

- WordPress 6.7 or later (single site or multisite; per site, network activation allowed)
- PHP 8.3 or later

## Local development

```sh
composer install    # dev tools only, the plugin has no runtime dependencies
composer lint       # PHPCS: WordPress Coding Standards + PHPCompatibility
composer lint:fix   # fix what PHPCS can fix
composer analyse    # PHPStan, level 6
```

Translations:

```sh
wp i18n make-pot . languages/hej-location.pot --exclude=vendor,bin,tests
wp i18n make-mo languages
wp i18n make-json languages --no-purge   # translations for assets/js/database.js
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
| `places-base.tsv.gz` | Countries, regions (admin1) and capitals with coordinates, population, codes and de/en names |
| `names-cities15000.tsv.gz` | de/en names of cities with 15,000+ inhabitants, only where they differ from the GeoNames standard name; applied when the full version is imported |
| `data-info.json` | GeoNames data date, rows and SHA-256 per file, build date |

Name choice per language: a preferred short name ("Deutschland"), then a preferred
name, then a plain name; a short name that is not preferred ("USA") only as a last
resort. Historic and colloquial names are never used.

## Repository format

This repository uses the SHA-256 object format. `actions/checkout` cannot fetch from it,
so the lint workflow checks out with plain git (`git init --object-format=sha256`,
`git fetch --depth=1`, `git checkout --detach FETCH_HEAD`). GitHub Actions that check out
the repository themselves need the same workaround.

## Data model

Settings: one option per site, `hej_location_settings`, plus `hej_location_version`.

Post meta (only for post types enabled in the settings):

| Key | Content |
|---|---|
| `_hej_location_exact` | `{ lat, lng }` in the **storage precision** (setting, default exact) |
| `geo_latitude`, `geo_longitude` | Coordinates in the post's **output precision** only |
| `geo_address` | Place name, e.g. "Jena, Germany" |
| `geo_public` | `1` public, `0` private, missing = private |
| `_hej_location_country` | ISO 3166-1 alpha-2 country code |
| `_hej_location_precision` | Output precision: `exact`, `locality`, `region`, `country` |
| `_hej_location_name_origin` | `auto` or `manual` |
| `_hej_location_source` | `device`, `photo` or `manual` |

Rules:

- A post has a HEJ Location location only if `_hej_location_exact` exists.
- The output precision is never finer than the storage precision (the coarser level wins).
- The `geo_*` fields follow the [WordPress Geodata](https://codex.wordpress.org/Geodata) convention and may be shared with other plugins.
  HEJ Location registers them only where no one else did, and on uninstall it deletes them only from posts that have `_hej_location_exact`.
- No meta field is exposed in the REST API (`show_in_rest => false`).

Precision levels round to 6 / 2 / 1 / 0 decimals (about 0.1 m / 1 km / 10 km / 100 km).

## Place database

One database for the whole network (`{$wpdb->base_prefix}hej_location_places` and
`…_place_names`), shared by all sites. It is a local copy of [GeoNames](https://www.geonames.org/)
data (CC BY 4.0): searching and reverse search never contact another server.

- **Base data** is bundled and imported automatically (admin, cron, WP-CLI or REST
  requests, never on the front end): about 250 countries, 3,800 regions and 240 capitals.
- **Full version**: GeoNames `cities500` (fallback `cities1000`), loaded only on request
  after consent, in the browser (Settings → Location → Place database) or via WP-CLI.
  Any site admin (`manage_options`) may load it; the status shows who did it on which site.
- Imports always write into `_new` tables and switch over with one atomic `RENAME TABLE`,
  so the old data stays in use until the new data is complete.
- Status: site options `hej_location_db` (dataset, data date, places, imported at/by)
  and `hej_location_db_schema`. Temporary files go to `uploads/hej-location/` of the
  main site and are removed after every run.
- Place names in German and English, from the site language (`de_*` → de, `en_*` → en,
  otherwise the GeoNames standard name). Search keys are lower case without accents,
  normalized independently of the site language, so "Thu" finds "Thüringen".
- After a database update the settings page suggests recalculating the automatic place
  names of the site (only names with origin `auto` are rewritten).
- On uninstall the database is always removed: it holds no user data.

Place data: GeoNames (geonames.org), CC BY 4.0.

### REST API

Namespace `hej-location/v1`. Cookie authentication with the `wp_rest` nonce (`wp.apiFetch`)
or Application Passwords.

| Route | Method | Capability | Parameters |
|---|---|---|---|
| `/database/status` | GET | `manage_options` | – |
| `/database/start` | POST | `manage_options` | `dataset`: `cities500` (default) or `cities1000` |
| `/database/step` | POST | `manage_options` | – (one step of about 10 s) |
| `/database/cancel` | POST | `manage_options` | – |
| `/database/reset` | POST | `manage_options` | – (back to the base data) |
| `/names/start`, `/names/step`, `/names/cancel` | POST | `manage_options` | – (current site) |
| `/places` | GET | `edit_posts` | `search` (2–100 chars), `lang` (`de`, `en`, empty), `limit` (1–10) |
| `/places/reverse` | GET | `edit_posts` | `lat`, `lng`, `precision` (`exact`, `locality`, `region`, `country`), `lang` |

### WP-CLI

```sh
wp hej-location db status [--format=json]
wp hej-location db import [--dataset=cities500|cities1000] [--file=<zip-or-txt>] [--resume]
wp hej-location db cancel
wp hej-location db reset [--yes]
wp hej-location places search <query> [--lang=de|en|] [--limit=10]
wp hej-location places reverse <lat> <lng> [--precision=region] [--lang=de]
wp hej-location names recalculate      # per site, use --url
```

### PHP API

```php
use HejChris\Location\Places\{ Providers, Formatter, Language };
use HejChris\Location\Location\Precision;

$provider = Providers::active();
$places   = $provider->search( 'Jen', Language::current(), 10 );         // Place[]
$place    = $provider->reverse( 50.927, 11.589, 'de', Precision::REGION ); // ?Place
$address  = ( new Formatter() )->format( $place );                        // "Thüringen, Deutschland"
```

Own providers implement `HejChris\Location\Places\Provider`; batch jobs implement
`HejChris\Location\Jobs\Job` and run through `Job_Runner` (state as option, lock with expiry,
time budget per step).

## Hooks

| Hook | Type | Parameters |
|---|---|---|
| `hej_location/available_post_types` | filter | `string[] $post_types` – post types offered in the settings (default: `public` and `show_ui`, without `bricks_template`, which the filter may add back; never `attachment`) |
| `hej_location/post_types` | filter | `string[] $post_types` – enabled post types |
| `hej_location/default_settings` | filter | `array $defaults` |
| `hej_location/precision_decimals` | filter | `int $decimals`, `Precision $precision` |
| `hej_location/location_saved` | action | `int $post_id`, `Location $location` |
| `hej_location/location_deleted` | action | `int $post_id` |
| `hej_location/name_updated` | action | `int $post_id`, `string $address`, `string $country_code` – an automatic name was recalculated |
| `hej_location/providers` | filter | `array<string, Provider> $providers` |
| `hej_location/active_provider` | filter | `string $id` (default `geonames`) |
| `hej_location/format_address` | filter | `string $address`, `Place $place`, `string $format` |
| `hej_location/place_language` | filter | `string $lang`, `string $locale` – only `de`, `en`, `''` accepted |
| `hej_location/database_updated` | action | `string $dataset` – after the place database was replaced |
| `hej_location/jobs` | filter | `array<string, Job> $jobs` |
| `hej_location/job_time_budget` | filter | `int $seconds` per job step (1–60, default 10) |
| `hej_location/uninstalled` | action | – (after the per-site cleanup) |

PHP API:

```php
use HejChris\Location\Location\{ Location, Precision, Name_Origin, Source, Repository };

$repository = new Repository();
$repository->save( $post_id, new Location( 50.927, 11.589, 'Jena, Germany', 'DE', Precision::LOCALITY, Name_Origin::AUTO, Source::DEVICE, true ) );
$location = $repository->get( $post_id ); // ?Location
```

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
