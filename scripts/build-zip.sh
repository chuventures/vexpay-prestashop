#!/usr/bin/env bash
# Builds the installable module zip: dist/vexpay-<version>.zip with one folder, vexpay/, holding
# only the module (no tests, no composer files, no vendor/: the module has no dependencies).
# Usage: packages/vexpay/plugin-prestashop/scripts/build-zip.sh
set -euo pipefail

PKG="$(cd "$(dirname "$0")/.." && pwd)"
cd "$PKG"
VERSION=$(sed -nE 's/.*<version><!\[CDATA\[([^]]+)\]\]><\/version>.*/\1/p' vexpay/config.xml)
MAIN_VERSION=$(sed -nE "s/.*this->version = '([^']+)'.*/\1/p" vexpay/vexpay.php)
if [ -z "$VERSION" ] || [ "$VERSION" != "$MAIN_VERSION" ]; then
  echo "config.xml ($VERSION) and vexpay.php ($MAIN_VERSION) disagree on the version" >&2
  exit 1
fi
node scripts/index-guards.mjs --check
node ../commerce-core/scripts/copy-core.mjs check vexpay

mkdir -p dist
OUT="$PKG/dist/vexpay-$VERSION.zip"
rm -f "$OUT"
STAGE="$(mktemp -d "${TMPDIR:-/tmp}/vexpay-prestashop.XXXXXX")"
trap 'rm -rf "$STAGE"' EXIT
# Tracked files only, so nothing local (caches, editor files) ends up in the zip.
git ls-files -z vexpay | tar --null -T - -cf - | tar -xf - -C "$STAGE"
(cd "$STAGE" && zip -qr -X "$OUT" vexpay)
echo "$OUT"
