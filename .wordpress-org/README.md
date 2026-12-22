# WordPress.org assets

Source of the SVN `assets/` directory (copied by hand, see "Releasing to WordPress.org
(manual SVN)" in the main README; not this README). Not part of the plugin ZIP (`.distignore`).

| File | Size | Use |
| --- | --- | --- |
| `icon.svg` | vector | Plugin icon |
| `icon-128x128.png`, `icon-256x256.png` | 128 × 128, 256 × 256 | Plugin icon (fallback, retina) |
| `banner-772x250.png`, `banner-1544x500.png` | 772 × 250, 1544 × 500 | Plugin page banner (normal, retina) |
| `screenshot-1.png` … `screenshot-8.png` | 1280 × 960 | Screenshots, captions under "Screenshots" in `readme.txt` |

The screenshots are made by `composer screenshots` (see "Screenshots" in the main README); do not
edit them by hand, run it again. The GitHub README banners (`banner-light.png`, `banner-dark.png`,
1280 × 640) live in `.github/`.

https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/
