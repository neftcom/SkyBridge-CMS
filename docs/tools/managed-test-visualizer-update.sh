#!/usr/bin/env bash
# SPDX-License-Identifier: MIT
# Explicit operator-only orchestration for a dedicated, unenrolled TEST site.
# Reuses the existing code transaction and managed browser-set transaction.
set -Eeuo pipefail
umask 077
PUBLISHED= PUBLISHED_SHA=
if [[ $# == 12 && ${12} == --writers-paused ]]; then
    :
elif [[ $# == 15 && ${12} == --published-folder && ${15} == --writers-paused ]]; then
    PUBLISHED=${13} PUBLISHED_SHA=${14}
    [[ -n $PUBLISHED && $PUBLISHED_SHA =~ ^[0-9a-f]{64}$ ]]
else
    echo 'Usage: managed-test-visualizer-update.sh SOURCE_SHA SITE PHP FPM FPM_CONF FPM_UNIT WEB_USER BASELINE_ZIP BASELINE_SHA256 VENDOR_LOCK_SHA256 WORK [--published-folder TARGET_ZIP TARGET_SHA256] --writers-paused' >&2
    exit 2
fi
REV=$1 SITE=$2 PHP=$3 FPM=$4 CONF=$5 UNIT=$6 WEBUSER=$7
BASELINE=$8 OLDSHA=$9 LOCKSHA=${10} WORK=${11}
ROOT=$(cd -- "$(dirname -- "$0")/../.." && pwd -P)
[[ $(id -u) == 0 && $REV =~ ^[0-9a-f]{40}$ && $OLDSHA =~ ^[0-9a-f]{64}$ && $LOCKSHA =~ ^[0-9a-f]{64}$ ]]
[[ $UNIT =~ ^[A-Za-z0-9_.@-]+\.service$ && $WEBUSER =~ ^[A-Za-z0-9_-]+$ && $(id -u "$WEBUSER") != 0 ]]
for path in "$SITE" "$PHP" "$FPM" "$CONF" "$BASELINE" "$WORK"; do
    [[ $path == /* && $(realpath -e -- "$path") == "$path" ]]
done
[[ -d $SITE && -d $WORK && -O $WORK && $(stat -c '%a' "$WORK") == 700 ]]
if [[ -n $PUBLISHED ]]; then
    [[ $PUBLISHED == /* && $(realpath -e -- "$PUBLISHED") == "$PUBLISHED" && -f $PUBLISHED ]]
fi
[[ $(stat -c '%u' "$SITE/data/private/core/site.sqlite3") == $(id -u "$WEBUSER") ]]
[[ $WORK != "$ROOT" && $WORK != "$ROOT/"* && $WORK != "$SITE" && $WORK != "$SITE/"* ]]
[[ $ROOT != "$SITE" && $ROOT != "$SITE/"* && -x $PHP && -x $FPM && -f $CONF && -O $CONF && -f $BASELINE ]]
[[ $(git -C "$ROOT" rev-parse HEAD) == "$REV" && -z $(git -C "$ROOT" status --porcelain --untracked-files=all) ]]
STATE="$(dirname -- "$SITE")/.managed-update-$(basename -- "$SITE")"
for path in "$STATE/pending.json" "$STATE/vendor-pending.json" "$SITE/.cms-update-agent" "$SITE/.cms-update-fence"; do
    [[ ! -e $path && ! -L $path ]] || { echo "Refused: outstanding transaction or protected deployment: $path" >&2; exit 2; }
done
cd "$ROOT"
export PATH="$(dirname -- "$PHP"):$PATH"
# Source builds need the reviewed Node runtime; published archives already
# passed the external qualification gate and must retain their exact bytes.
if [[ -z $PUBLISHED ]]; then
    command -v node >/dev/null || { echo 'Refused: Node.js 22 or newer required for source qualification.' >&2; exit 2; }
    node -e 'if(Number(process.versions.node.split(".")[0])<22){console.error("Refused: Node.js 22 or newer required; found "+process.version);process.exit(2)}'
    echo "NODE=$(node -v)"
fi
echo "WORK=$WORK"
echo "SOURCE=$REV"
VERSION=$(sed -n '1p' VERSION)
BUILD=$(sed -n '2p' VERSION)
[[ $VERSION =~ ^[0-9][A-Za-z0-9.-]+$ && $BUILD =~ ^[0-9]{11}$ ]]
NEWZIP="$WORK/SkyBridge-CMS-$VERSION.$BUILD-folder.zip"
[[ ! -e $NEWZIP && ! -e $WORK/php-fpm.before && ! -e $WORK/php-fpm.next ]]
printf '%s  %s\n' "$OLDSHA" "$BASELINE" | sha256sum --check --status
printf '%s  %s\n' "$LOCKSHA" docs/veda/vendor-git-lock.json | sha256sum --check --status
python3 -B - "$BASELINE" "$SITE" "$BUILD" <<'PY'
import io, sys, zipfile
from pathlib import Path
with zipfile.ZipFile(sys.argv[1]) as outer, zipfile.ZipFile(io.BytesIO(outer.read('release.zip'))) as inner:
    old = inner.read('VERSION')
installed = (Path(sys.argv[2])/'VERSION').read_bytes()
if old != installed or int(old.decode('ascii').splitlines()[1]) >= int(sys.argv[3]):
    raise SystemExit('Refused: installed site does not match the reviewed earlier baseline.')
print('BASELINE=' + installed.decode('ascii').splitlines()[1])
PY
systemctl is-active --quiet "$UNIT"
unit_cmd=$(systemctl show "$UNIT" -p ExecStart --value)
[[ $unit_cmd == *"$FPM"* && $unit_cmd == *"$CONF"* ]] || { echo 'Refused: dedicated service configuration differs' >&2; exit 2; }
"$FPM" -t -y "$CONF"
CONF_SHA=$(sha256sum "$CONF" | awk '{print $1}')
# Prepare a change only to the dedicated [cms] pool. Do not edit other pools.
python3 -B - "$CONF" "$WORK/php-fpm.next" "$BUILD" <<'PY'
import re, stat, sys
from pathlib import Path
p, target = map(Path, sys.argv[1:3])
build = sys.argv[3]
if p.stat().st_uid != 0 or stat.S_IMODE(p.stat().st_mode) & 0o022:
    raise SystemExit('Refused: unprotected FPM config')
s = p.read_text(encoding='utf-8')
headers = list(re.finditer(r'(?m)^\[([^\]\r\n]+)\][ \t]*\r?\n', s))
matches = [i for i,m in enumerate(headers) if m.group(1) == 'cms']
if len(matches) != 1:
    raise SystemExit('Refused: exactly one dedicated [cms] pool required')
i = matches[0]
start = headers[i].end()
end = headers[i+1].start() if i+1 < len(headers) else len(s)
pool = re.sub(r'(?m)^[ \t]*env\[CMS_VISUALIZER_CANDIDATE\][ \t]*=[^\r\n]*(?:\r?\n|$)', '', s[start:end])
with target.open('x', encoding='utf-8') as out:
    out.write(s[:start] + 'env[CMS_VISUALIZER_CANDIDATE] = ' + build + '\n' + pool + s[end:])
PY

# Both paths verify the source inventory. In published mode compare its
# exact installation members with the independently pinned candidate.
python3 -B system/cli/package-site.py . --tree --check-install
if [[ -n $PUBLISHED ]]; then
    python3 -I -B docs/tools/verify-published-folder.py \
        --folder "$PUBLISHED" --sha256 "$PUBLISHED_SHA" \
        --baseline-sha256 "$OLDSHA" --output "$NEWZIP"
    NEWSHA=$PUBLISHED_SHA
else
    python3 -B tests/common-edition-contract.py
    python3 -B tests/locale-dictionaries.py
    python3 -B tests/documentation-contract.py
    python3 -B tests/veda-earth-basemap.py
    python3 -B tests/veda-earth-places.py
    node tests/veda-earth-places.mjs
    node tests/veda-earth-texture.mjs
    node tests/visualizer-vendor-links.mjs
    node tests/veda-scene-controls.mjs
    node tests/veda-result-tabs.mjs
    node tests/veda-analysis-views.mjs
    node tests/veda-section-overlay.mjs
    node tests/veda-observer-location.mjs
    "$PHP" tests/visualizer-chart-capacity.php
fi
# Keep the optional provider outside the verified clean package source.
if [[ -d "$SITE/vendor/astronomy-php/library" ]]; then
    python3 -B docs/tools/prepare-sky-test-tree.py --output "$WORK/sky-test-tree" --provider "$SITE/vendor/astronomy-php/library"
else
    python3 -B docs/tools/prepare-sky-test-tree.py --output "$WORK/sky-test-tree" --fetch
fi
if [[ -z $PUBLISHED ]]; then
    export CMS_TEST_SPATIAL_SKY_ROOT="$WORK/sky-test-tree"
    node tests/veda-astrology-layer.mjs
    "$PHP" tests/visualizer-spatial-sky.php
    "$PHP" tests/veda-sky-reference.php
    "$PHP" "$CMS_TEST_SPATIAL_SKY_ROOT/tests/veda-sky-reference.php" --provider
    python3 -B tests/visualizer-independent-consumer.py "$CMS_TEST_SPATIAL_SKY_ROOT"
    unset CMS_TEST_SPATIAL_SKY_ROOT
    "$PHP" tests/veda-observer-stage.php
    python3 -B tests/managed-browser-set.py
    python3 -B docs/tools/folder-package.py "$NEWZIP" --include-candidate-baseline
    NEWSHA=$(sha256sum "$NEWZIP" | awk '{print $1}')
fi
echo "PACKAGE=$NEWZIP"
echo "SHA256=$NEWSHA"

# Code and vendor are separate managed transactions. A later renderer error
# must not erase the successful code transaction or its retained backup.
phase=code
stopped=0
conf_changed=0
conf_tmp=
finish(){
    local rc=$?
    trap - EXIT
    if (( rc != 0 )); then
        set +e
        if [[ -n $conf_tmp ]]; then rm -f -- "$conf_tmp"; fi
        local restored=1
        if (( conf_changed )); then
            # A failed start must not leave new workers running while the
            # previous configuration is being restored.
            systemctl stop "$UNIT" || restored=0
            if (( restored )); then
                cp -a -- "$WORK/php-fpm.before" "$CONF" || restored=0
            fi
        fi
        if (( stopped && restored )); then
            if [[ ! -e $STATE/pending.json && ! -L $STATE/pending.json && ! -e $STATE/vendor-pending.json && ! -L $STATE/vendor-pending.json ]]; then
                systemctl start "$UNIT" || echo 'Dedicated FPM restart failed; operator recovery required.' >&2
            else
                echo 'Pending transaction retained; leave the service stopped and recover it explicitly.' >&2
            fi
        fi
        echo "TEST_UPDATE=FAILED phase=$phase work=$WORK" >&2
    fi
    exit "$rc"
}
trap finish EXIT
python3 -I -B docs/tools/candidate-host-config.py local \
    --site "$SITE" --php "$PHP" --service "$UNIT" --no-external-writers \
    --baseline-folder "$BASELINE" --baseline-sha256 "$OLDSHA" \
    --target-folder "$NEWZIP" --sha256 "$NEWSHA"
[[ $(sed -n '2p' "$SITE/VERSION") == "$BUILD" ]]
phase=browser-set
runtime_env=()
if [[ -n ${LD_LIBRARY_PATH:-} ]]; then runtime_env+=("LD_LIBRARY_PATH=$LD_LIBRARY_PATH"); fi
stopped=1
systemctl stop "$UNIT"
python3 -I -B docs/tools/managed-vendor-install.py install \
    --site "$SITE" --php "$PHP" --service "$UNIT" \
    --browser-set spatial-renderers --sha256 "$LOCKSHA" --writers-paused
runuser -u "$WEBUSER" -- env "${runtime_env[@]}" CMS_VISUALIZER_CANDIDATE="$BUILD" "$PHP" -r '
require $argv[1]."/system/core/vendor-inventory.php";
$r=cms_vendor_browser_report($argv[1],"spatial-renderers",$argv[2]);
echo json_encode($r,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
exit($r["status"]==="ready" && $r["admitted"] && $r["build"]===$argv[2] ? 0 : 1);
' "$SITE" "$BUILD"
phase=astronomy-provider
python3 -I -B docs/tools/managed-test-astro-provider.py \
    --site "$SITE" --php "$PHP" --service "$UNIT" \
    --source "$WORK/sky-test-tree/vendor/astronomy-php/library" --writers-paused
phase=astronomy-runtime
# Confirm the installed pinned provider before admitting the browser runtime.
runuser -u "$WEBUSER" -- env "${runtime_env[@]}" "$PHP" -r '
require $argv[1]."/system/core/api.php";
$r=cms_core_api_call("block.astronomy.equatorial_sample",["utc"=>time(),"bodies"=>["sun","moon","mercury","venus","mars","jupiter","saturn","uranus","neptune","pluto"]],null,1);
if(count($r["positions"])!==10)throw new RuntimeException("Incomplete ephemeris");
echo "ASTRONOMY_RUNTIME=PASS bodies=10 provider=".$r["engine"]["provider"].PHP_EOL;
' "$SITE"
phase=admission
printf '%s  %s\n' "$CONF_SHA" "$CONF" | sha256sum --check --status
cp -a -- "$CONF" "$WORK/php-fpm.before"
conf_tmp=$(mktemp "${CONF}.candidate.XXXXXXXX")
cp -a -- "$CONF" "$conf_tmp"
cat "$WORK/php-fpm.next" > "$conf_tmp"
conf_changed=1
mv -fT -- "$conf_tmp" "$CONF"
conf_tmp=
# Inspect the effective FPM pool (including parsed configuration), without
# emitting its other environment values or secrets to the operator log.
"$FPM" -tt -y "$CONF" 2>&1 | python3 -B docs/tools/verify-fpm-admission.py "$BUILD"
systemctl start "$UNIT"
systemctl is-active --quiet "$UNIT"
stopped=0
conf_changed=0
echo "VISUALIZER_ADMISSION=PASS build=$BUILD"
cat "$SITE/VERSION"
echo "TEST_UPDATE=PASS build=$BUILD source=$REV"
echo "Live HTTPS and actual browser checks remain required."
