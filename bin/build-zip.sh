#!/usr/bin/env bash
#
# Builds the release ZIP: dist/nsol-custom-fields-<version>.zip, with everything listed in .distignore left out.
#   bin/build-zip.sh            build assets, package, verify
#   bin/build-zip.sh --no-build use the assets in build/ as they are
# The ZIP holds one folder, nsol-custom-fields/, so WordPress installs it under the right name.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$PLUGIN_DIR"
SLUG="nsol-custom-fields"
VERSION="$(sed -n 's/^ \* Version: *//p' "$SLUG.php" | head -1 | tr -d '[:space:]')"
[[ -n "$VERSION" ]] || { echo "Cannot read the version from $SLUG.php"; exit 1; }

if [[ "${1:-}" != "--no-build" ]]; then
	npm run build --silent
fi
for f in build/builder.js build/fields.js build/definitions.js build/blocks.js build/migration.js; do
	[[ -s "$f" ]] || { echo "Missing compiled asset $f (run npm run build)"; exit 1; }
done

STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/$SLUG" dist

# Everything except what .distignore names (patterns are paths or names, as in the WordPress.org deploy convention).
EXCLUDES=()
while IFS= read -r line; do
	[[ -z "$line" || "$line" == \#* ]] && continue
	EXCLUDES+=(--exclude="$line")
done < .distignore
EXCLUDES+=(--exclude=dist)
rsync -a "${EXCLUDES[@]}" ./ "$STAGE/$SLUG/"

# Never ship a stray hidden file.
find "$STAGE/$SLUG" -name '.*' -not -name . -not -name .. -print -exec rm -rf {} + 2>/dev/null || true

OUT="dist/$SLUG-$VERSION.zip"
rm -f "$OUT"
(cd "$STAGE" && zip -qr -X "$PLUGIN_DIR/$OUT" "$SLUG")

echo "Built $OUT ($(du -h "$OUT" | cut -f1), $(unzip -Z1 "$OUT" | grep -vc '/$') files)"
