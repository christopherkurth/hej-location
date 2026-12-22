#!/usr/bin/env bash
# WordPress.org screenshots of HEJ Location (composer screenshots).
#
# Plan B: the place database does not work under SQLite yet (Schema::swap() uses a multi-table
# RENAME TABLE), so the WordPress Playground (bin/screenshots/blueprint.json) cannot be used. This
# script makes a temporary site /screenshots/ on the local multisite instead, with a temporary admin,
# and removes both without a trace at the end.
#
#   bin/screenshots/run.sh            everything: setup, seed, capture, optimise, teardown, proof
#   bin/screenshots/run.sh setup      only setup and seed (site stays)
#   bin/screenshots/run.sh capture    only capture + optimise (site must exist); HEJ_SHOTS_ONLY=1,4
#   bin/screenshots/run.sh teardown   only teardown + proof
#
# Environment: HEJ_SHOTS_WP (WP-CLI command, default MAMP PHP + Homebrew wp),
# HEJ_SHOTS_NETWORK (main site URL, default https://wpmu-ckx.local:8890/).
#
# Safety: bin/screenshots/guard.php is copied to wp-content/mu-plugins/ for the run. On the site
# /screenshots/ it blocks mail, outgoing HTTP, pings and all network-activated plugins (SEOPress
# instant indexing etc.); the place database of the network is only read. Network state before and
# after is compared with bin/screenshots/snapshot.php.

set -euo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$DIR/../.." && pwd)"
WP_ROOT="$(cd "$ROOT/../../.." && pwd)"
NETWORK="${HEJ_SHOTS_NETWORK:-https://wpmu-ckx.local:8890/}"
SITE="${NETWORK}screenshots/"
SLUG=screenshots
LOGIN=screenshots
EMAIL=screenshots@example.invalid
GUARD="$WP_ROOT/wp-content/mu-plugins/hej-location-screenshots-guard.php"
STATE="$ROOT/tests/output/screenshots"
RAW="$STATE/raw"
OUT="$ROOT/.wordpress-org"
read -r -a WPCLI <<< "${HEJ_SHOTS_WP:-/Applications/MAMP/bin/php/php8.4.27/bin/php /opt/homebrew/bin/wp}"

wp_net() { "${WPCLI[@]}" --path="$WP_ROOT" --url="$NETWORK" "$@"; }
wp_site() { "${WPCLI[@]}" --path="$WP_ROOT" --url="$SITE" "$@"; }

site_id() {
	wp_net site list --fields=blog_id,path --format=csv | awk -F, -v p="/$SLUG/" '$2 == p { print $1 }'
}

setup() {
	mkdir -p "$STATE"

	if [ -n "$(site_id)" ]; then
		echo "The site /$SLUG/ exists already. Run: $0 teardown" >&2
		exit 1
	fi

	echo "== Snapshot before"
	wp_net eval-file "$DIR/snapshot.php" --use-include > "$STATE/before.txt"

	echo "== Build JS"
	(cd "$ROOT" && npm run build --silent > /dev/null)

	echo "== Guard"
	if [ ! -d "$(dirname "$GUARD")" ]; then
		mkdir "$(dirname "$GUARD")"
		touch "$STATE/mu-plugins-created"
	fi
	cp "$DIR/guard.php" "$GUARD"

	echo "== Site and admin"
	# Site creation runs in the main site's context: the constant switches the mail/HTTP guard on.
	wp_net --exec='define( "HEJ_LOCATION_SCREENSHOTS_GUARD", true );' \
		site create --slug="$SLUG" --title="Field Notes" --email="$EMAIL"
	PASS="$(openssl rand -hex 16)"
	printf '%s' "$PASS" > "$STATE/pass"
	chmod 600 "$STATE/pass"
	wp_net user update "$LOGIN" --user_pass="$PASS" --display_name="Alex" --first_name="Alex" --skip-email
	# Only the dashboard widgets the screenshot is about.
	wp_net user meta update "$LOGIN" show_welcome_panel 0
	wp_net user meta update "$LOGIN" show_admin_bar_front false
	wp_net user meta update "$LOGIN" manageedit-postcolumnshidden '["author","tags","comments"]' --format=json
	wp_net user meta update "$LOGIN" meta-box-order_dashboard \
		'{"normal":"dashboard_right_now,dashboard_activity","side":"hej_location_current,dashboard_quick_press,dashboard_primary","column3":"","column4":""}' --format=json
	wp_net user meta update "$LOGIN" metaboxhidden_dashboard \
		'["dashboard_activity","dashboard_primary","dashboard_quick_press","dashboard_site_health"]' --format=json

	echo "== Site options, theme, plugin"
	wp_site option update blog_public 0
	wp_site option update default_pingback_flag 0
	wp_site option update default_ping_status closed
	wp_site option update ping_sites ''
	wp_site option update WPLANG ''
	wp_site theme activate twentytwentyfive
	wp_site plugin activate hej-location
	echo "Active plugins on /$SLUG/: $(wp_site plugin list --status=active --field=name | tr '\n' ' ')"
	echo "Network plugins seen on /$SLUG/: $(wp_site plugin list --status=active-network --field=name | tr '\n' ' ')"

	echo "== Seed"
	wp_site --user="$LOGIN" eval-file "$DIR/seed.php" --use-include
	wp_site cron event run --due-now > /dev/null || true
	wp_site rewrite flush
}

capture() {
	local post
	post="$(wp_site post list --post_type=post --name=tram-28-at-golden-hour --field=ID)"
	rm -rf "$RAW"
	echo "== Capture"
	(cd "$ROOT" && npx playwright install chromium > /dev/null)
	HEJ_SHOTS_URL="$SITE" HEJ_SHOTS_USER="$LOGIN" HEJ_SHOTS_PASS="$(cat "$STATE/pass")" \
		HEJ_SHOTS_POST="$post" HEJ_SHOTS_RAW="$RAW" node "$DIR/capture.mjs"

	echo "== Optimise"
	for file in "$RAW"/screenshot-*.png; do
		local name target quality
		name="$(basename "$file")"
		target="$OUT/$name"
		magick "$file" -filter Lanczos -resize 1280x960 -strip "$STATE/$name"
		for quality in 80-95 65-85 50-75 35-60; do
			pngquant --force --skip-if-larger --strip --speed 1 --quality="$quality" --output "$target" "$STATE/$name" \
				|| cp "$STATE/$name" "$target"
			[ "$(stat -f%z "$target")" -lt 307200 ] && break
		done
		echo "$name $(magick identify -format '%wx%h' "$target") $(( $(stat -f%z "$target") / 1024 )) KB"
	done
}

teardown() {
	local id
	id="$(site_id)"
	echo "== Teardown"
	if [ -n "$id" ]; then
		wp_net --exec='define( "HEJ_LOCATION_SCREENSHOTS_GUARD", true );' site delete "$id" --yes
		# wp_upload_dir() during the deletion creates the folder again, empty; rmdir only takes it if empty.
		rmdir "$WP_ROOT/wp-content/uploads/sites/$id" 2> /dev/null || true
	fi
	if wp_net user get "$LOGIN" --field=ID > /dev/null 2>&1; then
		wp_net user delete "$LOGIN" --network --yes
	fi
	rm -f "$GUARD"
	if [ -f "$STATE/mu-plugins-created" ]; then
		rmdir "$(dirname "$GUARD")" 2> /dev/null || true
		rm -f "$STATE/mu-plugins-created"
	fi
	rm -f "$STATE/pass"

	echo "== Proof"
	local fail=0
	if grep -qx "/$SLUG/" <<< "$(wp_net site list --field=path)"; then echo "FAIL site /$SLUG/ still listed"; fail=1; else echo "ok   no site /$SLUG/ in wp site list"; fi
	if [ -n "$id" ]; then
		local prefix tables
		prefix="$(wp_net db prefix)${id}_"
		tables="$(wp_net db query "SHOW TABLES LIKE '${prefix//_/\\_}%'" --skip-column-names | wc -l | tr -d ' ')"
		if [ "$tables" != 0 ]; then echo "FAIL $tables tables ${prefix}*"; fail=1; else echo "ok   no tables ${prefix}*"; fi
		if [ -e "$WP_ROOT/wp-content/uploads/sites/$id" ]; then echo "FAIL uploads/sites/$id exists"; fail=1; else echo "ok   no uploads/sites/$id"; fi
	fi
	if wp_net user get "$LOGIN" > /dev/null 2>&1; then echo "FAIL user $LOGIN exists"; fail=1; else echo "ok   user $LOGIN deleted"; fi
	if [ -e "$GUARD" ]; then echo "FAIL guard still in mu-plugins"; fail=1; else echo "ok   guard removed"; fi
	if [ -f "$STATE/before.txt" ]; then
		wp_net eval-file "$DIR/snapshot.php" --use-include > "$STATE/after.txt"
		if diff -u "$STATE/before.txt" "$STATE/after.txt"; then echo "ok   network state unchanged (place tables, network options, hej_location options of all sites, users, table count)"; else echo "DIFF see above"; fail=1; fi
	fi
	return "$fail"
}

case "${1:-all}" in
	setup) setup ;;
	capture) capture ;;
	teardown) teardown ;;
	all)
		trap 'teardown || true' EXIT
		setup
		capture
		trap - EXIT
		teardown
		;;
	*) echo "Usage: $0 [all|setup|capture|teardown]" >&2; exit 2 ;;
esac
