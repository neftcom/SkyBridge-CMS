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
stopping=0; success=0
cleanup(){
    local rc=$?
    trap - EXIT INT TERM
    if [[ $success != 1 ]]; then
        if [[ -d $RETIRE/previous ]]; then
            systemctl stop "$FPM" || true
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
runuser -u "$SITE_USER" -- env LD_LIBRARY_PATH="$SQLITE_LIB" "$PHP" -r '
define("DR",$argv[1]);require DR."/system/install-site.php";require_once DR."/system/core/db-update.php";
$db=cms_db();
if(cms_owner_row($db)===null||cms_site_config($db)["template"]!=="veda"||
    (int)$db->query("SELECT count(*) FROM core_accounts")->fetchColumn()!==1||
    (int)$db->query("SELECT count(*) FROM core_content_entries")->fetchColumn()!==0||
    cms_core_site_block_selection($db)!==["geometry","position","astronomy"])
    throw new RuntimeException("Unexpected clean site state");
foreach(["veda","astro-calculations","astro-calendar","astro-interpretation"] as $id)
    if(!Module::enabled($id))throw new RuntimeException("Unavailable module: ".$id);
cms_db_integrity($db,true);cms_core_verify_schema($db,CMS_DB_SCHEMA);
echo "FRESH_SITE_DATABASE=PASS\n";' "$STAGE"
[[ -f $STAGE/data/private/core/site.sqlite3 && $(stat -c %a "$STAGE/data/private/core/site.sqlite3") == 600 ]] || die 'New database permissions'
# Only now stop the dedicated runtime, move old tree out of the web root and
# activate the complete new directory. No old DB, assets, tokens or user files
# enter it. Apache and other sites are not restarted.
stopping=1
systemctl stop "$FPM"
mv -T -- "$SITE" "$RETIRE/previous"
mv -T -- "$STAGE" "$SITE"
systemctl start "$FPM"
http(){
    curl --noproxy '*' --resolve "$HOST:443:127.0.0.1" --silent --show-error \
        --retry 5 --retry-connrefused --retry-delay 1 --max-time 20 \
        --output "$RETIRE/$2" --write-out '%{http_code}' "$ORIGIN$1"
}
[[ $(http '/?lang=ru' home.html) == 200 ]] || die 'HTTPS home failed'
for mode in visualizer astronomy astrology; do
    grep -Fq "veda_tool=$mode" "$RETIRE/home.html" || die "Missing Veda link: $mode"
    [[ $(http "/?veda_tool=$mode&lang=ru" "$mode.html") == 200 ]] || die "Workspace failed: $mode"
done
grep -Fq 'data-visualizer-panel' "$RETIRE/visualizer.html" || die 'Missing neutral visualizer'
grep -Fq 'veda-workspace' "$RETIRE/astronomy.html" || die 'Missing astronomy view'
grep -Fq 'veda-workspace' "$RETIRE/astrology.html" || die 'Missing astrology view'
[[ $(http '/library?lang=ru' library.html) == 200 ]] || die 'Library failed'
[[ $(http '/astrology?lang=ru' chart.html) == 200 ]] || die 'Chart page failed'
for path in '/data/private/core/site.sqlite3' '/system/core/db.php' '/vendor/astronomy-php/library/composer.json' '/modules/veda/assets/receipt.json'; do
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
echo 'No production release or renderer admission granted; run authenticated tests.'
