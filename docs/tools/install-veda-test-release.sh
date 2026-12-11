#!/usr/bin/env bash
# Prepare the recorded clean release on a dedicated test host, then use the
# existing qualification, owner setup, atomic switch and rollback procedure.
set -Eeuo pipefail
umask 022
[[ $# == 1 || ( $# == 4 && $2 == --resume && $3 =~ ^/var/tmp/skybridge-test-release\.[A-Za-z0-9]{8}$ && $4 =~ ^[0-9]{10,11}$ ) ]] || {
    echo 'Usage: install-veda-test-release.sh https://TEST_HOST [--resume WORK EXPECTED_CURRENT_BUILD]' >&2; exit 2
}
[[ $1 =~ ^https://([a-z0-9][a-z0-9.-]*)$ ]] || { echo 'Usage: install-veda-test-release.sh https://TEST_HOST' >&2; exit 2; }
host=${BASH_REMATCH[1]}; origin=$1
[[ $(id -u) == 0 && -t 0 ]] || { echo 'Use a deployment administrator and an interactive SSH terminal.' >&2; exit 2; }
site="${CMS_TEST_VHOST_PARENT:-/var/www/skybridge-cms}/$host"
qa=${CMS_TEST_QA_USER:-cms-acceptance}; site_user=${CMS_TEST_SITE_USER:-skybridge-cms}
unit=${CMS_TEST_FPM_UNIT:-skybridge-cms-php-fpm.service}
php="${CMS_TEST_PHP_PREFIX:-/opt/skybridge-cms/php-8.4.28}/bin/php"
sqlite_lib=${CMS_TEST_SQLITE_LIB_DIR:-/opt/skybridge-cms/sqlite-3.54.1/lib}
recipe=$(dirname -- "$(realpath -- "$0")")/../veda/test-install-release.json
mapfile -t values < <(python3 - "$recipe" <<'PY'
import json,re,sys
r=json.load(open(sys.argv[1]))
fields=(('source_commit','[a-f0-9]{40}'),('build','[0-9]{11}'),
        ('members_sha256','[a-f0-9]{64}'),('schema69_fixture_commit','[a-f0-9]{40}'))
for key,pattern in fields:
    v=r[key]
    if not re.fullmatch(pattern,v): raise ValueError('Invalid release identity')
    print(v)
PY
)
[[ ${#values[@]} == 4 && -f $site/VERSION && -x $php && ! -L $site && $(realpath -e -- "$site") == "$site" ]]
sha=${values[0]}; build=${values[1]}; members=${values[2]}; schema69=${values[3]}
old=$(sed -n '2p' "$site/VERSION")
[[ $old =~ ^[0-9]{10,11}$ ]] || { echo 'Cannot identify current installation.' >&2; exit 2; }
if [[ $# == 4 && $old != "$4" && $old != "$build" ]]; then echo "Site build changed to $old" >&2; exit 2; fi
if [[ $old == "$build" ]]; then echo "Build $build already installed at $origin"; exit 0; fi
(( 10#$old < 10#$build )) || { echo "Target already has a newer build: $old" >&2; exit 2; }
[[ $(id -u "$qa") != 0 && $(id -u "$site_user") != 0 && $site_user != "$qa" ]]
systemctl is-active --quiet "$unit"
if [[ $# == 4 ]]; then
    work=$3
else
    work=$(mktemp -d /var/tmp/skybridge-test-release.XXXXXXXX)
    chmod 0755 "$work"
fi
[[ $(realpath -e -- "$work") == "$work" && $(stat -c %u "$work") == 0 && $((8#$(stat -c %a "$work") & 0022)) == 0 ]] || exit 2
exec 8>"$work/installer.lock"
flock -n 8 || { echo "An installer is already connected to $work"; exit 2; }
source_dir=$work/source; results=$work/results; qa_source=$results/checkout
export GIT_CONFIG_COUNT=1 GIT_CONFIG_KEY_0=safe.directory GIT_CONFIG_VALUE_0="$source_dir"
as_qa(){ runuser -u "$qa" -- env LD_LIBRARY_PATH="$sqlite_lib" "$@"; }
echo "RELEASE=$build CURRENT=$old SOURCE=$sha TEST_SITE=$origin WORK=$work"
prepare_release() {
    install -d -m 0700 -o "$qa" -g "$(id -gn "$qa")" "$results"
    local upstream bootstrap history_from local_reader
    upstream=https://github.com/neftcom/SkyBridge-CMS.git
    git init -q "$source_dir"
    bootstrap=$(git -C "$(dirname -- "$(realpath -- "$0")")" rev-parse --show-toplevel)
    if git -C "$bootstrap" rev-parse --verify --quiet "$sha^" >/dev/null; then
        echo "Preparing release from the downloaded commits"
        git -C "$source_dir" fetch --no-tags --depth=2 "$bootstrap" "$sha"
    else
        echo "Downloading release source"
        git -C "$source_dir" fetch --progress --no-tags --depth=2 "$upstream" "$sha"
    fi
    git -C "$source_dir" checkout -q --detach FETCH_HEAD
    [[ $(git -C "$source_dir" rev-parse HEAD) == "$sha" && $(sed -n '2p' "$source_dir/VERSION") == "$build" ]]
    local prev
    prev=$(git -C "$source_dir" rev-parse HEAD^)
    # The native update rehearsal reads the real schema-69 tree using git archive.
    # Fetch it alongside the release without checking it out or moving HEAD.
    if ! git -C "$source_dir" cat-file -e "$schema69^{commit}" 2>/dev/null; then
        history_from=$upstream
        if git -C "$bootstrap" cat-file -e "$schema69^{commit}" 2>/dev/null; then
            history_from=$bootstrap
        fi
        echo "Preparing historical schema-69 test source $schema69"
        git -C "$source_dir" fetch --progress --no-tags --no-write-fetch-head --depth=1 \
            "$history_from" "$schema69:refs/skybridge/qualification/schema69"
    fi
    git -C "$source_dir" grep -q -F 'const CMS_DB_SCHEMA=69;' "$schema69" -- system/core/db.php || {
        echo "Missing schema-69 test source at $schema69" >&2
        exit 2
    }
    echo "Preparing private checkout for $qa"
    as_qa git init -q "$qa_source"
    # Local Git transport drops the caller's command-scope safe.directory settings.
    # Authorize only this root-owned repository in the upload-pack process.
    local_reader="git -c safe.directory='$source_dir' -c safe.directory='$source_dir/.git' upload-pack"
    as_qa git -C "$qa_source" fetch --upload-pack="$local_reader" --no-tags --depth=2 \
        "$source_dir" "$sha" "$schema69:refs/skybridge/qualification/schema69"
    as_qa git -C "$qa_source" checkout -q --detach "$sha"
    [[ $(as_qa git -C "$qa_source" rev-parse HEAD^) == "$prev" ]]
    as_qa git -C "$qa_source" cat-file -e "$schema69^{tree}"
    echo "Preparing astronomy provider"
    as_qa python3 -B "$qa_source/docs/tools/prepare-sky-test-tree.py" --fetch --output "$results/sky"
}
if [[ $# == 1 ]]; then
    prepare_release
else
    [[ -d $source_dir/.git && $(realpath -e -- "$source_dir") == "$source_dir" ]] || {
        echo "Missing prepared release source in $work" >&2; exit 2
    }
    unsafe=$(find "$source_dir" -ignore_readdir_race -xdev \( ! -user root -o -type l -o -perm /022 \) -print -quit)
    [[ -z $unsafe ]] || { echo "Unprotected prepared release source" >&2; exit 2; }
fi
# Only this root-owned checkout may supply the privileged replacement script.
[[ $(realpath -e -- "$source_dir") == "$source_dir" && $(stat -c %u "$source_dir") == 0 &&
   $((8#$(stat -c %a "$source_dir") & 0022)) == 0 && $(git -C "$source_dir" rev-parse HEAD) == "$sha" &&
   -z $(git -C "$source_dir" status --porcelain --untracked-files=all) ]] || {
    echo "Prepared source differs from release $sha" >&2; exit 2
}
prev=$(git -C "$source_dir" rev-parse HEAD^)
[[ $(as_qa git -C "$qa_source" rev-parse HEAD) == "$sha" &&
   $(as_qa git -C "$qa_source" rev-parse HEAD^) == "$prev" && $(as_qa cat "$results/sky/VERSION") == "$(cat "$source_dir/VERSION")" ]] || exit 2
as_qa git -C "$qa_source" cat-file -e "$schema69^{tree}"
source "$(dirname -- "$(realpath -- "$0")")/test-release-qualification.sh"
qualify_workspace
candidate="$results/candidate"
if as_qa test -d "$candidate"; then
    as_qa python3 -B "$qa_source/docs/tools/clean-site-candidate.py" --sha "$sha" --check "$candidate" --php "$php"
else
    echo "Building installation candidate"
    as_qa python3 -B "$qa_source/docs/tools/clean-site-candidate.py" --sha "$sha" --output "$candidate" --renderers \
        --provider-source "$results/sky/vendor/astronomy-php/library" --php "$php"
fi
# Compare extracted file content, independent of zlib and ZIP timestamps.
as_qa python3 - "$candidate/site" "$members" <<'PY'
import hashlib,sys
from pathlib import Path
root=Path(sys.argv[1]); h=hashlib.sha256()
for path in sorted((p for p in root.rglob('*') if p.is_file()),key=lambda p:p.relative_to(root).as_posix()):
    with path.open('rb') as f: digest=hashlib.file_digest(f,'sha256').digest()
    h.update(path.relative_to(root).as_posix().encode()+b'\0'+digest)
if h.hexdigest()!=sys.argv[2]: raise SystemExit('Prepared files differ from qualified ZIP.')
print('QUALIFIED_ZIP_MEMBERS=PASS')
PY
bash "$source_dir/docs/tools/replace-clean-site.sh" "$sha" "$old" "$site" "$origin" \
    "$report" "$candidate" "$qa" "$site_user" "$unit"
