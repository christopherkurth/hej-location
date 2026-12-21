# WordPress.org assets

Images for the plugin page on WordPress.org. The deploy job of
`.github/workflows/release.yml` copies this folder to the SVN `assets/`
directory (this README is removed before). Nothing here goes into the
plugin ZIP (`.distignore`).

Expected files (PNG or JPG; icons also SVG):

| File | Size | Notes |
| --- | --- | --- |
| `icon-128x128.png` | 128 × 128 | Plugin icon |
| `icon-256x256.png` | 256 × 256 | Plugin icon, high DPI |
| `icon.svg` | – | Optional, replaces the PNG icons |
| `banner-772x250.png` | 772 × 250 | Header banner |
| `banner-1544x500.png` | 1544 × 500 | Header banner, high DPI |
| `screenshot-1.png` … `screenshot-5.png` | any, ideally 1200 px wide | Order and captions as in "Screenshots" of `readme.txt` |

Optional right-to-left variants: `banner-772x250-rtl.png`, `banner-1544x500-rtl.png`.

Keep each file small (under 1 MB). See
https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/
