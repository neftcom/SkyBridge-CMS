#!/usr/bin/env bash
# Explicit operator action on an isolated test vhost. No upgrade or data import.
# Retire the entire old tree; stop only the dedicated PHP-FPM service.
set -Eeuo pipefail
umask 077
[[ $# == 9 ]] || { echo "Usage: $0 SHA OLD_BUILD SITE HTTPS_ORIGIN QA_DIR CANDIDATE QA_USER SITE_USER FPM_UNIT" >&2; exit 2; }
SHA=$1; OLD=$2; SITE=$3; ORIGIN=$4; QA=$5; CANDIDATE=$6; QA_USER=$7; SITE_USER=$8; FPM=$9
ROOT=$(cd -- "$(dirname -- "$0")/../.." && pwd -P)
PHP_PREFIX="${CMS_TEST_PHP_PREFIX:-/opt/skybridge-cms/php-8.4.28}"
PHP=$PHP_PREFIX/bin/php
FPM_BIN=$PHP_PREFIX/sbin/php-fpm
CONF="${CMS_TEST_FPM_CONFIG:-/etc/skybridge-cms/php-fpm.conf}"
SQLITE_LIB="${CMS_TEST_SQLITE_LIB_DIR:-/opt/skybridge-cms/sqlite-3.54.1/lib}"
die(){ echo "BLOCKED: $*" >&2; exit 1; }
[[ $(id -u) == 0 ]] || die 'Run only as the deployment administrator'
[[ $SHA =~ ^[0-9a-f]{40}$ && $OLD =~ ^[0-9]{10,11}$ ]] || die 'Invalid source or installed build'
[[ $(git -c safe.directory="$ROOT" -C "$ROOT" rev-parse HEAD) == "$SHA" ]] || die 'Source SHA mismatch'
[[ $ORIGIN =~ ^https://([a-z0-9][a-z0-9.-]*[a-z0-9])$ ]] || die 'Explicit HTTPS vhost required'
HOST=$(basename -- "$SITE")
[[ $ORIGIN == "https://$HOST" && $SITE == /* && $SITE == "$(realpath -e -- "$SITE")" && -d $SITE ]] || die 'Site path or vhost mismatch'
P=$(dirname -- "$SITE")
[[ $P != / && $(stat -c %u "$P") == 0 && $((8#$(stat -c %a "$P") & 0022)) == 0 ]] || die 'Site parent must be controlled by root'
[[ -f $SITE/VERSION && ! -L $SITE/VERSION && $(sed -n '2p' "$SITE/VERSION") == "$OLD" ]] || die 'Installed build changed; do not retire an unknown site'
[[ ! -e $SITE/.cms-update-agent && ! -L $SITE/.cms-update-agent && ! -e $SITE/.cms-update-fence && ! -L $SITE/.cms-update-fence ]] || die 'Protected updater enrollment/fence requires its documented decommissioning first'
[[ $FPM =~ ^[a-zA-Z0-9_.@-]+\.service$ && $FPM == *php*fpm* ]] || die 'Dedicated PHP-FPM unit required'
[[ $QA_USER != "$SITE_USER" && $(id -u "$QA_USER") != 0 && $(id -u "$SITE_USER") != 0 ]] || die 'Separate non-root acceptance and site users required'
[[ -x $PHP && -r $SQLITE_LIB/libsqlite3.so.0 ]] || die 'Verified existing PHP/SQLite runtime required'
[[ $QA == "$(realpath -e -- "$QA")" && $CANDIDATE == "$(realpath -e -- "$CANDIDATE")" && -d $QA && -d $CANDIDATE ]] || die 'Canonical QA and candidate directories required'
[[ $QA != "$SITE" && $QA != "$SITE/"* && $CANDIDATE != "$SITE" && $CANDIDATE != "$SITE/"* && $P != "$CANDIDATE" && $P != "$CANDIDATE/"* ]] || die 'Preparation must be independent of old installation'
[[ -z $(find "$SITE" -type l -print -quit) ]] || die 'Old tree contains a link; inspect external storage before removal'
python3 - "$SITE" <<'PY'
import re,sys
site=sys.argv[1]
for line in open('/proc/self/mountinfo',encoding='utf-8'):
    path=re.sub(r'\\([0-7]{3})',lambda m:chr(int(m[1],8)),line.split()[4])
    if path==site or path.startswith(site+'/'):
        raise SystemExit('BLOCKED: mount within old installation: '+path)
PY
BUILD=$(sed -n '2p' "$ROOT/VERSION")
[[ $BUILD =~ ^[0-9]{11}$ && $BUILD != "$OLD" ]] || die 'Unexpected candidate build'
# Verify full development evidence, not a PASS label copied from an older build.
python3 - "$QA" "$SHA" "$BUILD" <<'PY'
import hashlib,json,sys
from pathlib import Path
q=Path(sys.argv[1])
r=q/'full'
def require(ok,msg):
    if not ok: raise SystemExit('BLOCKED: '+msg)
def sha(p):
    with p.open('rb') as f: return hashlib.file_digest(f,'sha256').hexdigest()
summary=(q/'summary.txt').read_text().splitlines()
require('SOURCE_SHA='+sys.argv[2] in summary and 'SERVER_TESTS=PASS' in summary,
        'Server qualification incomplete')
receipt=json.loads((r/'receipt.json').read_bytes())
require(receipt['source_sha']==sys.argv[2] and str(receipt['build'])==sys.argv[3]
        and receipt['exit']==0 and receipt['profile']=='development-browser',
        'Full development receipt identity or exit differs')
require(receipt['log_sha256']==sha(r/'gate.log') and receipt['report_sha256']==sha(r/'report.json'),
        'Qualification evidence changed')
report=json.loads((r/'report.json').read_bytes())
require(report['failed'] is False and bool(report['results']) and
        not any(x['status'] in ('FAIL','BLOCKED') for x in report['results']),
        'Development gate failed or blocked')
PY
runuser -u "$QA_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" python3 -B "$ROOT/docs/tools/clean-site-candidate.py" \
    --sha "$SHA" --check "$CANDIDATE" --php "$PHP"
# Optional physical provider is a separate, exact-pinned test dependency.
if [[ -d $CANDIDATE/site/vendor/astronomy-php/library ]]; then
    runuser -u "$QA_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" "$PHP" \
        "$ROOT/tests/astro-calculations-provider.php" "$CANDIDATE/site/vendor/astronomy-php/library"
fi
systemctl is-active --quiet "$FPM" || die 'Dedicated FPM service is not active'
systemctl is-active --quiet apache2.service || die 'Apache is not active'
exec 9>"$P/.cms-clean-replace-$HOST.lock"
flock -n 9 || die 'Another replacement is running'
[[ $(sed -n '2p' "$SITE/VERSION") == "$OLD" ]] || die 'Installed build changed under lock'
RETIRE=$(mktemp -d "$P/.cms-retired-$OLD.XXXXXXXX")
PREPARED=$(mktemp -d "$P/.cms-prepared-$BUILD.XXXXXXXX")
chmod 0700 "$RETIRE"
stopping=0; success=0; conf_changed=0; conf_tmp=
cleanup(){
    local rc=$?
    trap - EXIT INT TERM
    if [[ $success != 1 ]]; then
        if (( conf_changed )) || [[ -d $RETIRE/previous ]]; then
            systemctl stop "$FPM" || { echo 'ROLLBACK_BLOCKED: dedicated FPM still running'; exit 3; }
        fi
        if (( conf_changed )); then
            local restore
            restore=$(mktemp "${CONF}.restore.XXXXXXXX")
            cp -a -- "$RETIRE/php-fpm.before" "$restore" &&
                mv -fT -- "$restore" "$CONF" || { echo 'ROLLBACK_BLOCKED: FPM config'; exit 3; }
        fi
        if [[ -d $RETIRE/previous ]]; then
            if [[ -d $SITE ]]; then
                mv -T -- "$SITE" "$RETIRE/failed-new" || { echo 'ROLLBACK_BLOCKED: failed new directory'; exit 3; }
            fi
            mv -T -- "$RETIRE/previous" "$SITE" || { echo 'ROLLBACK_BLOCKED: recover previous manually'; exit 3; }
        fi
        if [[ $stopping == 1 ]]; then
            systemctl start "$FPM" || { echo 'ROLLBACK_BLOCKED: start dedicated FPM manually'; exit 3; }
        fi
        echo "REPLACE_RESULT=NOT_APPLIED_OR_ROLLED_BACK; evidence=$RETIRE" >&2
    fi
    if [[ -n $conf_tmp ]]; then rm -f -- "$conf_tmp"; fi
    chmod 0700 "$PREPARED" || true
    exit "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
# Freeze the candidate under root ownership; verify copied bytes before
# granting the site account write access to the new data directory.
[[ -z $(find "$CANDIDATE" ! -type f ! -type d -print -quit) ]] || die 'Unsafe candidate member'
cp -a -- "$CANDIDATE/." "$PREPARED/"
[[ -z $(find "$PREPARED" ! -type f ! -type d -print -quit) ]] || die 'Unsafe copied candidate member'
chown -R root:root "$PREPARED"
find "$PREPARED" -type d -exec chmod 0755 {} +
find "$PREPARED" -type f -exec chmod 0644 {} +
runuser -u "$QA_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" python3 -B "$ROOT/docs/tools/clean-site-candidate.py" \
    --sha "$SHA" --check "$PREPARED" --php "$PHP"
STAGE=$PREPARED/site
[[ ! -e $STAGE/data/private/core/site.sqlite3 ]] || die 'Prepared site is not empty'
SITE_GROUP=$(id -gn "$SITE_USER")
chown -R "$SITE_USER:$SITE_GROUP" "$STAGE/data"
find "$STAGE/data" -type d -exec chmod 0700 {} +
find "$STAGE/data" -type f -exec chmod 0600 {} +
runuser -u "$SITE_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" "$PHP" \
    "$STAGE/system/cli/runtime-check.php" --release >"$RETIRE/runtime.json"
read -r -p 'New owner email: ' EMAIL </dev/tty
read -r -s -p 'New owner password: ' PASSWORD </dev/tty
echo >&2
read -r -s -p 'Repeat password: ' REPEAT </dev/tty
echo >&2
[[ $PASSWORD == "$REPEAT" && ${#PASSWORD} -ge 12 ]] || die 'Password differs or is too short'
unset REPEAT
printf '%s\n' "$PASSWORD" | runuser -u "$SITE_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" "$PHP" \
    "$STAGE/system/cli/init-site.php" 'SkyBridge Veda' "$EMAIL" "$ORIGIN" --theme=veda
unset PASSWORD EMAIL
# The source checkout is private to the QA user. Root opens the reviewed
# helper and passes it via stdin; the site account needs no access to QA.
runuser -u "$SITE_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" "$PHP" -- "$STAGE" < "$ROOT/docs/tools/check-clean-site.php"
[[ -f $STAGE/data/private/core/site.sqlite3 && $(stat -c %a "$STAGE/data/private/core/site.sqlite3") == 600 ]] || die 'New database permissions'
# The verified fresh source has only known installer files. The CLI
# setup is complete, so remove that entire entrypoint from the served tree.
# Retain the exact bytes privately; do not delete arbitrary paths.
[[ -d $STAGE/install && ! -L $STAGE/install && ! -e $STAGE/install/update && ! -e $STAGE/update ]] || die 'Unexpected clean installer layout'
mv -T -- "$STAGE/install" "$RETIRE/fresh-installer"
# Renderer admission belongs to the protected host operator, never PHP
# installation input. A site with no staged set stays in its safe fallback.
CONF_SHA=
if [[ -d $STAGE/vendor/spatial-renderers/assets ]]; then
    [[ -x $FPM_BIN && -f $CONF && ! -L $CONF && $(realpath -e -- "$CONF") == "$CONF" ]] || die 'Dedicated FPM config required'
    unit_cmd=$(systemctl show "$FPM" -p ExecStart --value)
    [[ $unit_cmd == *"$FPM_BIN"* && $unit_cmd == *"$CONF"* ]] || die 'Effective dedicated service differs'
    "$FPM_BIN" -t -y "$CONF" >"$RETIRE/fpm-before.log" 2>&1
    runuser -u "$SITE_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" CMS_VISUALIZER_CANDIDATE="$BUILD" "$PHP" -r '
require $argv[1]."/system/core/vendor-inventory.php";
$r=cms_vendor_browser_report($argv[1],"spatial-renderers",$argv[2]);
if($r["status"]!=="ready"||!$r["admitted"]||$r["build"]!==$argv[2])exit(1);
echo "STAGED_RENDERER_INTEGRITY=PASS".PHP_EOL;
' "$STAGE" "$BUILD"
    CONF_SHA=$(sha256sum "$CONF" | awk '{print $1}')
    python3 -B "$ROOT/docs/tools/prepare-fpm-admission.py" "$CONF" "$RETIRE/php-fpm.next" "$BUILD"
    cp -a -- "$CONF" "$RETIRE/php-fpm.before"
    printf '%s  %s\n' "$CONF_SHA" "$RETIRE/php-fpm.before" | sha256sum --check --status
fi
# Only now stop the dedicated runtime, move old tree out of the web root and
# activate the complete new directory. No old DB, assets, tokens or user files
# enter it. Apache and other sites are not restarted.
stopping=1
systemctl stop "$FPM"
if [[ -n $CONF_SHA ]]; then
    printf '%s  %s\n' "$CONF_SHA" "$CONF" | sha256sum --check --status
    conf_tmp=$(mktemp "${CONF}.candidate.XXXXXXXX")
    cp -a -- "$CONF" "$conf_tmp"
    cat "$RETIRE/php-fpm.next" >"$conf_tmp"
    conf_changed=1
    mv -fT -- "$conf_tmp" "$CONF";conf_tmp=
    "$FPM_BIN" -tt -y "$CONF" 2>&1 | python3 -B "$ROOT/docs/tools/verify-fpm-admission.py" "$BUILD"
fi
mv -T -- "$SITE" "$RETIRE/previous"
mv -T -- "$STAGE" "$SITE"
systemctl start "$FPM"
http(){
    curl --noproxy '*' --resolve "$HOST:443:127.0.0.1" --silent --show-error \
        --retry 5 --retry-connrefused --retry-delay 1 --max-time 20 \
        --output "$RETIRE/$2" --write-out '%{http_code}' "$ORIGIN$1"
}
[[ $(http '/?lang=ru' home.html) == 200 ]] || die 'HTTPS home failed'
grep -Fq 'data-veda-home-astrology' "$RETIRE/home.html" || die 'Missing main astrology action'
grep -Fq 'veda_tool=astrology' "$RETIRE/home.html" || die 'Missing astrology workspace link'
for mode in visualizer astronomy astrology; do
    [[ $(http "/?veda_tool=$mode&lang=ru" "$mode.html") == 200 ]] || die "Workspace failed: $mode"
done
grep -Fq 'data-veda-observer' "$RETIRE/visualizer.html" || die 'Missing site observer workspace'
grep -Fq 'veda-workspace' "$RETIRE/astronomy.html" || die 'Missing astronomy view'
grep -Fq 'veda-workspace' "$RETIRE/astrology.html" || die 'Missing astrology view'
[[ $(http '/library?lang=ru' library.html) == 200 ]] || die 'Library failed'
[[ $(http '/astrology?lang=ru' chart.html) == 200 ]] || die 'Chart page failed'
for path in '/data/private/core/site.sqlite3' '/system/core/db.php' '/vendor/astronomy-php/library/composer.json' '/vendor/spatial-renderers/assets/receipt.json'; do
    status=$(http "$path" denied.html)
    [[ $status == 403 || $status == 404 ]] || die "Private path was not denied: $path ($status)"
done
[[ $(sed -n '2p' "$SITE/VERSION") == "$BUILD" ]] || die 'Active build differs'
systemctl is-active --quiet "$FPM"
systemctl is-active --quiet apache2.service
success=1
echo "REPLACE_RESULT=PASS CLEAN_TEST_INSTALL build=$BUILD"
echo "ACTIVE=$SITE"
echo "RETIRED_PRIVATE=$RETIRE/previous"
echo "PREPARATION=$PREPARED"
echo "HTTPS_EVIDENCE=$RETIRE"
if [[ -n $CONF_SHA ]]; then echo "TEST_RENDERER_ADMISSION=PASS build=$BUILD";fi
echo 'Test-only installation; no production admission granted. Run authenticated browser tests.'
