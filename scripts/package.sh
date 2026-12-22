#!/usr/bin/env bash
# Builds the two zips a release ships, from the last commit:
#
#   build/freewp-flight.zip          Flight alone. The site has Blockstudio
#                                    already, as a plugin or in its theme.
#   build/freewp-flight-bundled.zip  The same Flight, with Blockstudio inside
#                                    it (bundled/vendor/).
#
# Each has an update file beside it (build/freewp-flight.json and
# build/freewp-flight-bundled.json, scripts/update-feed.php): what sites with
# that download read to learn of the release (inc/updates/). Both zips carry
# the library that reads it, in vendor/, pinned in composer.lock.
#
# Both unpack to a folder named freewp-flight, so either one replaces the
# other on a site without losing anything. Which Blockstudio is bundled is
# pinned in bundled/composer.lock. The release and CI run this same script,
# so what is tested is what ships.
#
# Run: bash scripts/package.sh (composer package). Needs git, Composer, zip
# and unzip. Uncommitted changes are not in the zips.
set -euo pipefail

root=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
slug=freewp-flight
out="$root/build"
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT

fail() {
	echo "package.sh: $1" >&2
	exit 1
}

mkdir -p "$out"
rm -f "$out/$slug".zip* "$out/$slug-bundled".zip* "$out/$slug".json "$out/$slug-bundled".json

# .gitattributes (export-ignore) keeps development files out.
git -C "$root" archive --format=tar --prefix="$slug/" HEAD | tar -x -C "$stage"
# What Flight itself runs on, without the development tools: the update checker.
git -C "$root" show HEAD:composer.json > "$stage/$slug/composer.json"
git -C "$root" show HEAD:composer.lock > "$stage/$slug/composer.lock"
composer install --working-dir="$stage/$slug" --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist
rm "$stage/$slug/composer.json" "$stage/$slug/composer.lock"
(cd "$stage" && zip -qr "$out/$slug.zip" "$slug")

mkdir "$stage/$slug/bundled"
git -C "$root" show HEAD:bundled/composer.json > "$stage/$slug/bundled/composer.json"
git -C "$root" show HEAD:bundled/composer.lock > "$stage/$slug/bundled/composer.lock"
composer install --working-dir="$stage/$slug/bundled" --no-dev --optimize-autoloader --no-interaction --no-progress --prefer-dist
rm "$stage/$slug/bundled/composer.json" "$stage/$slug/bundled/composer.lock"
(cd "$stage" && zip -qr "$out/$slug-bundled.zip" "$slug")

plain=$(unzip -Z1 "$out/$slug.zip")
bundled=$(unzip -Z1 "$out/$slug-bundled.zip")

for file in freewp-flight.php uninstall.php inc/namespace.php blocks/zone/zone.view.js LICENSE vendor/autoload.php vendor/yahnis-elsts/plugin-update-checker/license.txt; do
	grep -qxF "$slug/$file" <<< "$plain" || fail "$file is missing from $slug.zip"
	grep -qxF "$slug/$file" <<< "$bundled" || fail "$file is missing from $slug-bundled.zip"
done
for file in vendor/autoload.php vendor/blockstudio/blockstudio/blockstudio.php vendor/blockstudio/blockstudio/LICENSE; do
	grep -qxF "$slug/bundled/$file" <<< "$bundled" || fail "bundled/$file is missing from $slug-bundled.zip"
done
if grep -E "^$slug/(\.|bundled/|tests/|scripts/|docs/|build/|node_modules/|AGENTS\.md|CLAUDE\.md|CONTRIBUTING\.md|CODE_OF_CONDUCT\.md|SECURITY\.md|phpstan|phpcs|phpunit|package|composer|playwright)" <<< "$plain"; then
	fail "development files (above) are in $slug.zip; check .gitattributes"
fi
# vendor/ holds the update checker and Composer's own files, never a development tool.
if grep -E "^$slug/vendor/" <<< "$plain" | grep -v -E "^$slug/vendor/(autoload\.php|composer/([^/]+)?|yahnis-elsts/(plugin-update-checker/.*)?)?$"; then
	fail "development packages (above) are in $slug.zip"
fi
# Composer falls back to a full Git clone when the download fails.
if grep -q -E "^$slug/bundled/vendor/blockstudio/blockstudio/(\.git|tests|src)/" <<< "$bundled"; then
	fail "Composer cloned Blockstudio's source instead of downloading its package; run it again"
fi
if grep -q -E "^$slug/vendor/yahnis-elsts/plugin-update-checker/(\.git|examples)/" <<< "$plain"; then
	fail "Composer cloned the update checker's source instead of downloading its package; run it again"
fi
# The bundled zip is the plain one plus bundled/vendor/, and nothing else.
if ! diff <(sort <<< "$plain") <(grep -v "^$slug/bundled/" <<< "$bundled" | sort); then
	fail "the two zips differ outside bundled/ (above)"
fi

made=$(TZ=UTC git -C "$root" log -1 --format=%cd --date=format-local:'%Y-%m-%d %H:%M:%S')
for name in "$slug" "$slug-bundled"; do
	php "$root/scripts/update-feed.php" "$stage/$slug" "$name" "$made" > "$out/$name.json"
done

for zip in "$slug.zip" "$slug-bundled.zip"; do
	(cd "$out" && sha256sum "$zip" > "$zip.sha256")
	echo "build/$zip: $(unzip -Z1 "$out/$zip" | wc -l) files, $(stat -c %s "$out/$zip") bytes"
done
