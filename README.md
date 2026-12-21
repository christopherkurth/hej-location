# HEJ Location

Attaches locations to posts of any post type. Later versions will add a current location and a point map of all places.
Privacy comes first: precise coordinates are never shown, and a location is private unless it is marked public.

> **Status: 0.x – in development, private.** Version 0.1.0 is the foundation:
> data model, settings page, uninstall and translations. There is no editor UI and
> no front-end output yet.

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
wp i18n make-pot . languages/hej-location.pot --exclude=vendor
wp i18n make-mo languages
```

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
- No field is exposed in the REST API in 0.1.0.

Precision levels round to 6 / 2 / 1 / 0 decimals (about 0.1 m / 1 km / 10 km / 100 km).

## Hooks

| Hook | Type | Parameters |
|---|---|---|
| `hej_location/available_post_types` | filter | `string[] $post_types` – post types offered in the settings (default: `public` and `show_ui`, without `bricks_template`, which the filter may add back; never `attachment`) |
| `hej_location/post_types` | filter | `string[] $post_types` – enabled post types |
| `hej_location/default_settings` | filter | `array $defaults` |
| `hej_location/precision_decimals` | filter | `int $decimals`, `Precision $precision` |
| `hej_location/location_saved` | action | `int $post_id`, `Location $location` |
| `hej_location/location_deleted` | action | `int $post_id` |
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
