#!/usr/bin/env bash
#
# Builds the WordPress.org zip: build/tbp-bible-reader.zip.
#
# Run it after the assets and PHP dependencies are built:
#   npm ci && npm run build
#   ./bin/setup-scoper.sh && composer install --no-dev
#
# It copies the plugin into build/tbp-bible-reader without anything listed in
# .distignore, removes the GitHub Plugin URI header (WP.org updates the plugin
# itself), guards vendor-scoped/ files against direct access, checks that
# nothing dev-only slipped through, and zips it.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

# The WordPress.org slug. It names the folder in the zip (and so the installed
# plugin folder) and matches the text domain. The main file keeps its name so
# GitHub installs, whose folder is bible-plugin/, stay active after updating.
SLUG="tbp-bible-reader"
MAIN="bible-plugin.php"
BUILD_DIR="build"
DEST="$BUILD_DIR/$SLUG"
ZIP="$BUILD_DIR/$SLUG.zip"

for required in dist/manifest.json vendor/autoload.php vendor-scoped/autoload.php vendor-scoped/scoper-autoload.php; do
  if [ ! -f "$required" ]; then
    echo "Missing $required: run npm run build and composer install --no-dev (after bin/setup-scoper.sh) first." >&2
    exit 1
  fi
done

rm -rf "$DEST" "$ZIP"
mkdir -p "$DEST"

rsync -a --exclude-from=.distignore ./ "$DEST/"

# vendor/ only needs Composer's autoloader for src/ in a --no-dev install.
if [ -d "$DEST/vendor/bin" ]; then
  echo "vendor/ has dev packages in it: run composer install --no-dev first." >&2
  exit 1
fi

# Plugin Check wants every file that runs code when loaded to stop on direct
# access. That covers the libraries' bootstrap and functions files and
# Composer's autoloaders, which are generated after scoping, so it's done here.
php bin/add-abspath-guards.php "$DEST/vendor-scoped"

# The GitHub updater header is only for builds installed from GitHub.
sed -i.bak '/^ \* GitHub Plugin URI:/d' "$DEST/$MAIN"
rm -f "$DEST/$MAIN.bak"

# Nothing dev-only should be left. The plugin's own package.json and
# package-lock.json are expected (see .distignore); any others aren't.
leftovers=$(cd "$DEST" && find . \( -name '*.map' -o -name '.env' -o -name '.env.*' -o -name 'tests' -o -path './vendor-scoped/*/test' -o -path './vendor-scoped/*/example' -o -name 'phpunit.xml*' -o -name 'composer.lock' -o \( -name 'package*.json' ! -path './package.json' ! -path './package-lock.json' \) \) -print; if [ -d bible-plugin ]; then echo ./bible-plugin; fi)
if [ -n "$leftovers" ]; then
  echo "Dev files left in the build:" >&2
  echo "$leftovers" >&2
  exit 1
fi
if grep -q "GitHub Plugin URI" "$DEST/$MAIN"; then
  echo "The GitHub Plugin URI header is still in $MAIN." >&2
  exit 1
fi

(cd "$BUILD_DIR" && zip -qr "$SLUG.zip" "$SLUG")

echo "Built $ZIP ($(du -h "$ZIP" | cut -f1))"
