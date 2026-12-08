#!/usr/bin/env bash
#
# Builds the WordPress.org zip: build/bible-plugin.zip.
#
# Run it after the assets and PHP dependencies are built:
#   npm ci && npm run build
#   ./bin/setup-scoper.sh && composer install --no-dev
#
# It copies the plugin into build/bible-plugin without anything listed in
# .distignore, removes the GitHub Plugin URI header (WP.org updates the plugin
# itself), checks that nothing dev-only slipped through, and zips it.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

SLUG="bible-plugin"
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

# The GitHub updater header is only for builds installed from GitHub.
sed -i.bak '/^ \* GitHub Plugin URI:/d' "$DEST/$SLUG.php"
rm -f "$DEST/$SLUG.php.bak"

# Nothing dev-only should be left.
leftovers=$(cd "$DEST" && find . \( -name '*.map' -o -name '.env' -o -name '.env.*' -o -name 'tests' -o -name 'phpunit.xml*' -o -name 'composer.lock' -o -name 'package*.json' \) -print)
if [ -n "$leftovers" ]; then
  echo "Dev files left in the build:" >&2
  echo "$leftovers" >&2
  exit 1
fi
if grep -q "GitHub Plugin URI" "$DEST/$SLUG.php"; then
  echo "The GitHub Plugin URI header is still in $SLUG.php." >&2
  exit 1
fi

(cd "$BUILD_DIR" && zip -qr "$SLUG.zip" "$SLUG")

echo "Built $ZIP ($(du -h "$ZIP" | cut -f1))"
