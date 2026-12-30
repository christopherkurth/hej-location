=== HEJ Location ===
Contributors: christopherkx
Tags: location, geolocation, map, privacy, geodata
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Locations for posts without map services: private by default, public only as precise as you choose. Local place database, SVG dot map.

== Description ==

HEJ Location adds a location to posts of any post type you enable. A location is private by default, and how precisely it is stored and how precisely it is shown are two separate settings. Place names come from a database on your own server, dot maps are drawn there too, without map tiles or API keys, and an optional current location expires after the time you choose.

A public location is shown only at the output precision you choose, by default the town. Exact coordinates are only published if you choose the output precision "Exact" for a public location.

= Entering a location =

* A panel in the block editor and a meta box in the classic editor.
* Use the position of your device, the GPS data of the featured image or of images in the post, search the place database, or type coordinates.
* Every way gives a suggestion you can adjust: name, precision, public or private.
* Existing Geodata (`geo_latitude`, `geo_longitude`, …) of other plugins can be adopted.

= Privacy =

* Two precisions: how exactly coordinates are stored, and how exactly they are shown (exact, locality, region, country). The output is never finer than the storage.
* The default output precision is locality (about 1 km). Exact coordinates are only shown if you choose "Exact" as the output precision, in the settings or for a single post.
* A location without the public flag is private and never leaves the site: not in the REST API, not on the front end, not in structured data.
* No external services at run time. Maps are drawn on your server, place names come from a local database.

= Current location =

* Optionally show where you are right now ("Currently in Lisbon"), set from the dashboard or taken from a fresh post. Shown only for a period you choose and at its own precision.
* On multisite, a site can follow the current location of another site.

= Dot map =

* A dot map of all public post locations as SVG, without map tiles or JavaScript libraries: world, continents, countries or automatic.
* Country borders: a narrow gap between neighbouring countries on maps of a few countries, a darker line on continents and the world (can be turned off).
* Accessible: keyboard navigation, labels and a list for screen readers.

= Output =

* Blocks "Dot map", "Current location" and "Post location", shortcodes, classic widgets and Bricks Builder elements and dynamic tags.
* Public locations in the REST API (`hejlocation` field), as microformats (`h-adr`), as Schema.org `Place` for SEOPress, and as `location` for ActivityPub.

= For administrators =

* Statistics: posts with a location per post type, public and private, top places and countries, and a map that also marks private places (only in the admin).
* "At a Glance" on the dashboard shows how many posts have a location.
* Cleanup tools with a dry run: invalid 0/0 Geodata, duplicated meta fields, caches. Also available as WP-CLI commands.
* WP-CLI commands for the place database, place names, the current location, maps and the cleanup.
* Suggested text for the privacy policy and support for the personal data export and erasure of WordPress.

== Installation ==

Requirements:

* WordPress 6.8 or later, single site or multisite.
* PHP 8.3 or later. Optional: the exif extension (locations from photos) and ZipArchive (faster unpacking of the full place database).
* MySQL 5.7 or later, or MariaDB 10.3 or later, for the place database (place search and place names). On SQLite everything else works, see the FAQ.

1. Upload the plugin folder to `/wp-content/plugins/` or install it through the Plugins screen.
2. Activate it (on multisite also network-wide).
3. Go to Settings → Places & Location and choose the post types that can have a location and the precisions.
4. Optional: in the tab "Place database", agree to download the full place database for names of towns and villages. On multisite, only network administrators can do this, once for all sites. Without it, the plugin knows countries, regions and capitals.

== Frequently Asked Questions ==

= Are exact coordinates ever published? =

Not by default. The default output precision is "Locality" (about 1 km), so a public location is shown at the level of the town, and the editor never suggests a finer level than that default.

Exact coordinates (six decimals, about 0.1 m) are only published if someone chooses the output precision "Exact", as the default in Settings → Places & Location or for a single post, and the location is public. The storage precision must also be "Exact" (the default), because the output is never finer than the storage. The REST API field, the microformats, Schema.org and ActivityPub then carry the exact coordinates of that post. Dot maps still move every place to a grid node, and the current location never publishes coordinates at all.

Private locations are never published, whatever their precision. The stored coordinates are also used inside the site, for example to look up place names.

= Does the plugin call external services? =

Only one, and only after you agree: the one-time download of the full place database from GeoNames. See "External services" below. Maps and place names work without any external request.

= Does it work with other location plugins? =

It uses the WordPress Geodata fields (`geo_latitude`, `geo_longitude`, `geo_address`, `geo_public`), so other plugins and themes can read public locations. It only deletes Geodata of its own posts when it is uninstalled, and only if you opt in.

= What happens to my data when I delete the plugin? =

Settings, caches and the place database are always removed. The locations of your posts are only removed if you turn on "Also remove all location data when the plugin is deleted" in the tab Advanced.

= Does it work with SQLite / WordPress Playground? =

Partly, for now. The place database needs MySQL or MariaDB. On SQLite (the SQLite Database Integration plugin, which the WordPress Playground uses) it is switched off: searching for a place finds nothing, coordinates get no automatic place name, and the tab Place database says so. Nothing is imported and no error is shown. Entering a location by coordinates, from your device or from a photo, typing a place name yourself, dot maps, the current location, the blocks and all outputs work as usual. SQLite support is planned for one of the next versions.

= Does it work on multisite? =

Yes. Settings are per site, and a site can follow the current location of another site. The place database is shared by the whole network, so only network administrators (`manage_network_options`) can load, update or reset it. Administrators of a site see its state in the tab "Place database" and can recalculate the place names of their own site.

== External services ==

This plugin connects to one external service, and only after an administrator agrees to it.

**GeoNames place database (download.geonames.org)**

* What: the plugin downloads the file `cities500.zip` (or the smaller `cities1000.zip`) with the names and coordinates of places with 500 (or 1,000) or more inhabitants, to look up place names locally.
* When: only when an administrator (on multisite a network administrator) ticks the consent and starts "Update the place database" in Settings → Places & Location → Place database, or runs `wp hej-location db import`. It is never downloaded automatically.
* What is sent: a normal HTTPS download request from your server. GeoNames receives the IP address of your server. No data about your posts, users or visitors is sent.
* Provider: GeoNames, https://www.geonames.org/ — terms of use and license (Creative Commons Attribution 4.0): https://www.geonames.org/export/ and https://creativecommons.org/licenses/by/4.0/ — about GeoNames: https://www.geonames.org/about.html

There are no other external requests: maps are drawn on your server and no map tiles, fonts or scripts are loaded from elsewhere.

== Source code ==

The JavaScript files in `build/` are compiled and minified with `@wordpress/scripts`. The human-readable source code is in the folder `src-js/` of the public repository: https://github.com/christopherkurth/hej-location

To build them yourself, run `npm ci` and then `npm run build` in the plugin folder.

== Credits ==

* Place data: [GeoNames](https://www.geonames.org/), licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The bundled base data (countries, regions, capitals, names of cities with 15,000 or more inhabitants) is derived from it.
* Map data: [Natural Earth](https://www.naturalearthdata.com/) "Admin 0 – Countries" 1:50m, public domain.

== Screenshots ==

1. The Location panel in the block editor: place name, precision, visibility and source at a glance.
2. Searching for a place in the local place database: suggestions appear while you type.
3. A world dot map of the public post locations with legend, country borders and the current location.
4. A map of Europe: hover or tap a dot to see its places and the number of posts.
5. Dashboard: update the current location in the widget "Update location"; "At a Glance" counts posts with a location and countries.
6. Settings, tab Statistics: posts with a location, top places and countries, and a map that also shows private places.
7. Settings, tab Place database: the bundled base data or the full GeoNames version, kept on your own server.
8. The post list shows which posts have a public or private location and can filter by it.

== Changelog ==

= 1.0.4 =
* Changed: the prefix of the plugin is now hejlocation_. Shortcodes ([hejlocation_map], [hejlocation_current]), hooks, functions (hejlocation_map(), hejlocation_schema_place()), the REST field (hejlocation in wp/v2), options and post meta have new names; there are no aliases. Sites with data from an older version need the migration script from the GitHub repository.
* Security: the location filter of the post list and the private locations in "At a Glance" are only for users who may edit other people's published posts.
* Security: the nonce of the classic meta box is valid for one post only.
* Fixed: the tables of the place database can also be created on database servers with short index limits. If the server refuses, the tab Place database shows the reason and a button to try again.
* Changed: the bundled map and place data are now .json and .txt files.

= 1.0.3 =
* Security: a post whose private and public flags contradict each other (several `geo_public` fields) is now private everywhere, also on the dot map, in the statistics and in the post list filter. Maps from older versions are discarded once after the update.
* Security: on multisite, only network administrators can load, update, cancel or reset the shared place database. Site administrators see its state.
* Security: the current location is only taken from a post if the author, the user who is logged in and whoever last saved or changed the location may all set it. This also covers scheduled posts and custom fields.
* Security: the plugin's own fields can no longer be written as custom fields through XML-RPC.
* Changed: WordPress 6.8 or later is required. Translations are loaded by WordPress itself.
* Changed: the hint to load the full place database appears only on the settings page of the plugin.

= 1.0.2 =
* Fixed: the FAQ, the description and the suggested privacy policy text no longer say that exact coordinates are never published. They are not by default, but they are when the output precision "Exact" is chosen for a public location.
* Fixed: the help text of "Precision" in the block editor and the meta box now says that "Exact" publishes the exact coordinates of a public location. The dashboard widget for the current location keeps its text, because the current location never publishes coordinates.
* Added: a section "Source code" in the readme that points to the human-readable JavaScript source and how to build it.

= 1.0.1 =
* Fixed: HEJ Location keeps hiding the location interface of HEJ Microblog from HEJ Microblog 1.0.0-beta.2 on (new hook and function names); the old names keep working until HEJ Microblog 1.0.0.
* Changed: HEJ Microblog's own photo location data takes precedence over the bridge in HEJ Location.

= 1.0.0 =
* First stable version: locations for posts of any type with two precisions, local place database, current location, dot maps with country borders, blocks, shortcodes, widgets, Bricks, structured output, statistics, cleanup and privacy tools.
* Added: on SQLite the place database is switched off cleanly (notice in the tab Place database and in the system status, no import, empty place search). SQLite support follows in a later version.

= 0.10.0 =
* Changed: all hooks of the plugin are renamed; they no longer contain a slash. Code that uses the old names must be updated; there are no aliases.
* Removed: the prepared WordPress.org deploy job; SVN releases are made by hand.

= 0.9.0 =
* Added: country borders on the dot map: a narrow gap on maps of a few countries, darker dots along the border on continents and the world (chosen by the dot spacing); small countries always keep their dots. One option "Show country borders" (default on) in the shortcode, block, Bricks element, classic widget and statistics map.

= 0.8.0 =
* Added: tab Statistics with figures per post type, top places and countries and an admin map that marks private places by shape (frame Automatic, Europe or World).
* Changed: the menu entry is now Settings → Places & Location.
* Added: entries in "At a Glance" on the dashboard.
* Added: cleanup tools with dry run (0/0 Geodata, duplicated meta, caches) and `wp hej-location cleanup`.
* Added: suggested privacy policy text, personal data export and erasure of the current location.
* Added: readme.txt, release workflow and Plugin Check.

= 0.7.0 =
* Added: public locations in the REST API, microformats, Schema.org (SEOPress) and ActivityPub, all from one source.

= 0.6.1 =
* Fixed: a checkout without a JavaScript build no longer breaks.

= 0.6.0 =
* Added: blocks, Bricks elements and tags, classic widgets, post location output, map colours and legend, live current location on maps.

= 0.5.0 =
* Added: dot map as SVG (shortcode, theme function, WP-CLI).

= 0.4.0 =
* Added: current location with dashboard widget, follow model for multisite and shortcode.

= 0.3.1 =
* Added: location marker and filter in the post list.

= 0.3.0 =
* Added: location panel in the block editor and meta box, GPS from images, adoption of existing Geodata.

= 0.2.0 =
* Added: local place database based on GeoNames.

= 0.1.0 =
* First version: data model, settings, uninstall.

== Upgrade Notice ==

= 1.0.4 =
New prefix hejlocation_: shortcodes, hooks and functions have new names. Coming from 1.0.3 or older, run the migration script from GitHub together with the update.

= 1.0.3 =
Security update, recommended for all sites. On multisite, only network administrators can now load, update or reset the place database. Requires WordPress 6.8 or later.

= 1.0.2 =
Only texts change: the suggested privacy policy text and the help text of "Precision" in the post editor now say when exact coordinates are published. If you copied the old text into your privacy policy, check it. No changes to behaviour or data on update.

= 1.0.1 =
Needed for HEJ Microblog 1.0.0-beta.2 and later, so HEJ Location keeps hiding its location interface. No data changes on update.

= 1.0.0 =
First stable version. No data changes on update. The place database needs MySQL or MariaDB; on SQLite it is switched off, everything else works.

= 0.10.0 =
Hooks are renamed and no longer contain a slash; update custom code that uses them. No data changes on update.

= 0.9.0 =
Dot maps show country borders by default (a gap or a darker line, by scale); turn them off with borders="0" or the new option. No data changes on update.

= 0.8.0 =
Statistics, cleanup tools and privacy tools. No data changes on update.
