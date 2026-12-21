#!/usr/bin/env bash
# Builds the release folder dist/hej-location/ and the ZIP from it.
#
# Usage: bin/build-release.sh [--dir-only]
#
# The one rule for what ships is .distignore (also read by the WordPress.org
# deploy). build/ must exist (npm run build); it is gitignored but part of
# the release. The same script runs locally (composer release) and in CI, so
# Plugin Check and the GitHub release see the same files.
set -euo pipefail

cd "$(dirname "$0")/.."

slug="hej-location"
dist="dist"
target="$dist/$slug"
max_bytes=$((10 * 1024 * 1024))

dir_only=0
if [[ "${1:-}" == "--dir-only" ]]; then
	dir_only=1
fi

for entry in editor metabox dashboard blocks; do
	if [[ ! -f "build/$entry.js" || ! -f "build/$entry.asset.php" ]]; then
		echo "build/$entry.js is missing: run npm run build first." >&2
		exit 1
	fi
done

version=$(sed -n 's/^ \* Version: *\([^ ]*\).*/\1/p' hej-location.php | head -n 1)

rm -rf "$target" "$dist/$slug-$version.zip"
mkdir -p "$target"

rsync -a --delete --exclude-from=.distignore ./ "$target/"

echo "Release folder: $target ($(find "$target" -type f | wc -l | tr -d ' ') files)"

if [[ "$dir_only" -eq 1 ]]; then
	exit 0
fi

zip_path="$dist/$slug-$version.zip"
( cd "$dist" && zip -qr -X "$slug-$version.zip" "$slug" )

size=$(wc -c < "$zip_path" | tr -d ' ')
if (( size >= max_bytes )); then
	echo "$zip_path is $size bytes, the limit is $max_bytes." >&2
	exit 1
fi

echo "ZIP: $zip_path ($size bytes)"
