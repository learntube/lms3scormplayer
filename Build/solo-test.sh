#!/bin/bash
# Installs the ZIP of this extension alone, as a customer does, and tests it there:
#
# 1. Composer: a fresh TYPO3 14 (typo3/cms-base-distribution), the ZIPs unpacked into packages/,
#    "composer require lms3/<key>:^14.0".
# 2. Without Composer (classic mode): the TYPO3 14 package of get.typo3.org, the ZIPs unpacked into typo3conf/ext/
#    and activated, as the upload in the Extension Manager does.
#
# Each with SQLite, then Build/solo-test/smoke.php of the extension. Nothing else is installed: only the ZIPs given
# and the Player when the extension needs it (its ZIP when given, otherwise from the Composer registry in
# $LMS3_REGISTRY, made into a ZIP like the others).
#
#   Build/solo-test.sh build/<key>_<version>.zip [build/lms3scormplayer_<version>.zip]
#
# Needs php, composer, curl, unzip; Ghostscript for the PDF slideshows. The same file is in lms3scormplayer,
# lms3scormreport, lms3pdfslides and lms3scormcreator.
set -euo pipefail

root=$(cd "$(dirname "$0")/.." && pwd)
json() { php -r '$j = json_decode(file_get_contents($argv[1]), true); foreach (explode(".", $argv[2]) as $k) { $j = $j[$k] ?? ""; } echo is_string($j) ? $j : "";' "$1" "$2"; }
name=$(json "$root/composer.json" name)
key=$(php -r '$j = json_decode(file_get_contents($argv[1]), true); echo $j["extra"]["typo3/cms"]["extension-key"];' "$root/composer.json")
work=$(mktemp -d)
zips=$work/zips
mkdir -p "$zips"
for zip in "$@"; do cp "$zip" "$zips/"; done
log=$work/log
quiet() { "$@" > "$log" 2>&1 || { cat "$log"; echo "failed: $*"; return 1; }; }

# the Player, when this extension needs it and no ZIP of it is given
if grep -q '"lms3/lms3scormplayer"' "$root/composer.json" && ! ls "$zips"/lms3scormplayer_*.zip > /dev/null 2>&1; then
  : "${LMS3_REGISTRY:?the Player is needed: give its ZIP, or the Composer registry in LMS3_REGISTRY}"
  mkdir "$work/fetch"
  (cd "$work/fetch" && echo '{}' > composer.json && composer config repositories.lms3 composer "$LMS3_REGISTRY" \
    && { composer archive lms3/lms3scormplayer '^14.0' --format=zip --dir="$zips" --file=lms3scormplayer_registry -q 2> /dev/null \
      || composer archive lms3/lms3scormplayer '14.x-dev' --format=zip --dir="$zips" --file=lms3scormplayer_registry -q; })
fi

# unpacks the ZIPs into <folder>/<key>/; a composer.json without version gets the one of ext_emconf.php, as the ZIP
# build does (Build/release-zip.php)
unpack() {
  for zip in "$zips"/*.zip; do
    local dir
    dir=$(mktemp -d)
    unzip -q "$zip" -d "$dir"
    php -r '$file = $argv[1] . "/composer.json"; $j = json_decode(file_get_contents($file), true);
      if (!isset($j["version"])) { $_EXTKEY = "e"; $EM_CONF = []; include $argv[1] . "/ext_emconf.php";
        $j = array_slice($j, 0, 1, true) + ["version" => $EM_CONF["e"]["version"]] + $j;
        file_put_contents($file, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"); }' "$dir"
    local k
    k=$(php -r '$j = json_decode(file_get_contents($argv[1]), true); echo $j["extra"]["typo3/cms"]["extension-key"];' "$dir/composer.json")
    mkdir -p "$1"
    rm -rf "${1:?}/$k"
    mv "$dir" "$1/$k"
    echo "  $k $(json "$1/$k/composer.json" version) from $(basename "$zip")"
  done
}
setup() {
  quiet "$@" setup --driver=sqlite --admin-username=admin --admin-user-password='Solo-Test-2026!x' \
    --admin-email=admin@example.invalid --project-name=solo --create-site=http://localhost:8080/ --server-type=other --force --no-interaction
}

echo "=== $key with Composer"
site=$work/composer
quiet composer create-project 'typo3/cms-base-distribution:^14' "$site" --no-interaction --prefer-dist --no-progress
cd "$site"
unpack "$site/packages"
quiet composer config repositories.local '{"type": "path", "url": "packages/*", "options": {"symlink": false}}'
quiet composer require "$name:^14.0" --no-interaction --no-progress
installed=$(composer show 'lms3/*' --name-only 2> /dev/null | tr '\n' ' ')
echo "  installed: $installed"
for package in $installed; do
  if [ "$package" != "$name" ] && [ "$package" != lms3/lms3scormplayer ]; then
    echo "FAIL Composer installed $package as well: $name must work without it"
    exit 1
  fi
done
setup vendor/bin/typo3
quiet vendor/bin/typo3 extension:setup
quiet vendor/bin/typo3 cache:warmup
TYPO3_CLI="$site/vendor/bin/typo3" APP_ROOT="$site" php "$root/Build/solo-test/smoke.php"

echo "=== $key without Composer (classic mode)"
quiet curl -sSfL -o "$work/typo3.tar.gz" https://get.typo3.org/14/tar.gz
tar -xzf "$work/typo3.tar.gz" -C "$work"
src=$(ls -d "$work"/typo3_src-14*)
site=$work/classic
mkdir -p "$site/typo3conf/ext"
cd "$site"
ln -s "$src" typo3_src && ln -s typo3_src/index.php index.php && ln -s typo3_src/typo3 typo3
export TYPO3_PATH_ROOT=$site TYPO3_PATH_APP=$site
echo "  $(basename "$src")"
setup php typo3/sysext/core/bin/typo3
unpack "$site/typo3conf/ext"
# the Player first: the others depend on it
for k in lms3scormplayer $(ls typo3conf/ext); do
  if [ -d "typo3conf/ext/$k" ] && ! grep -q "'$k'" typo3conf/PackageStates.php; then
    quiet php typo3/sysext/core/bin/typo3 extension:activate "$k"
  fi
done
quiet php typo3/sysext/core/bin/typo3 cache:flush
echo "  active: $(grep -o "'lms3[a-z_]*'" typo3conf/PackageStates.php | tr -d "'" | tr '\n' ' ')"
TYPO3_CLI="$site/typo3/sysext/core/bin/typo3" APP_ROOT="$site" php "$root/Build/solo-test/smoke.php"

cd / && rm -rf "$work"
echo "=== $key works alone, with and without Composer"
