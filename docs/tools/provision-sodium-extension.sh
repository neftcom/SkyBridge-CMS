#!/usr/bin/env bash
# Build ONLY the missing extension, against the installed PHP ABI.
set -Eeuo pipefail
umask 077
ROOT=$(cd -- "$(dirname -- "$0")/../.." && pwd -P)
[[ $(id -u) != 0 ]] || { echo 'BLOCKED: use dedicated non-root acceptance account'; exit 2; }
PREFIX=${CMS_TEST_PHP_PREFIX:-/opt/skybridge-cms/php-8.4.28}
export PATH="$PREFIX/bin:$PATH"
if [[ -r /opt/skybridge-cms/sqlite-3.54.1/lib/libsqlite3.so.0 ]]; then
    export LD_LIBRARY_PATH=/opt/skybridge-cms/sqlite-3.54.1/lib
fi
unset PHPRC PHP_INI_SCAN_DIR
PHP="$PREFIX/bin/php"
[[ -x $PHP && $("$PHP" -r 'echo PHP_VERSION;') == 8.4.28 ]] || { echo 'BLOCKED: exact installed PHP 8.4.28 required'; exit 2; }
DEST="$HOME/.local/lib/skybridge-cms/php-8.4.28"
MODULE="$DEST/sodium.so"
if "$PHP" -r 'exit(extension_loaded("sodium") ? 0 : 1);'; then
    "$PHP" "$ROOT/tests/signed-evidence.php"
    echo 'SODIUM=EXISTING_PHP_EXTENSION'
    exit 0
fi
if [[ -f $MODULE && ! -L $MODULE ]]; then
    "$PHP" -d "extension=$MODULE" "$ROOT/tests/signed-evidence.php"
    echo "SODIUM=REUSED $MODULE"
    exit 0
fi
[[ ! -e $MODULE && ! -L $MODULE ]] || exit 2
ARCHIVE=${1:?Path to existing verified PHP 8.4.28 source archive required}
[[ -f $ARCHIVE && -r $ARCHIVE && ! -L $ARCHIVE ]] || { echo 'BLOCKED: source archive missing'; exit 2; }
for tool in "$PREFIX/bin/phpize" "$PREFIX/bin/php-config"; do
    [[ -x $tool ]] || { echo "BLOCKED: $tool unavailable"; exit 2; }
done
[[ $("$PREFIX/bin/php-config" --version) == 8.4.28 ]] || exit 2
for tool in autoconf cc make pkg-config; do
    command -v "$tool" >/dev/null || { echo "BLOCKED: $tool unavailable"; exit 2; }
done
pkg-config --exists libsodium || { echo 'BLOCKED: libsodium development headers missing'; exit 2; }
echo "0c8ec360e5dd8154f270b2fd50cd44ecc824e6ee39c85f911312b80d4daecd72  $ARCHIVE" | sha256sum -c -
WORK=$(mktemp -d)
trap 'rm -rf -- "$WORK"' EXIT
tar -xJf "$ARCHIVE" -C "$WORK" --no-same-owner --strip-components=2 php-8.4.28/ext/sodium
cd "$WORK/sodium"
"$PREFIX/bin/phpize"
./configure --with-php-config="$PREFIX/bin/php-config" --with-sodium
make -j2
"$PHP" -d "extension=$PWD/modules/sodium.so" "$ROOT/tests/signed-evidence.php"
mkdir -p -m 700 "$DEST"
install -m 600 modules/sodium.so "$DEST/.sodium.$$.so"
# The non-root owner controls the destination; no system php.ini changes.
mv -n "$DEST/.sodium.$$.so" "$MODULE"
rm -f -- "$DEST/.sodium.$$.so"
"$PHP" -d "extension=$MODULE" "$ROOT/tests/signed-evidence.php"
echo "SODIUM=READY $MODULE"
