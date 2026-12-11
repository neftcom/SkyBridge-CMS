#!/usr/bin/env bash
# Sourced by the root operator. Only the test account runs the qualification.
qualification_marker() {
    as_qa grep -Fxq -- "$2" "$1/summary.txt" 2>/dev/null
}

# A pre-detachment release may leave an orphan test after its shell disappears.
# Look at process paths only. Never display arguments or read credential inputs.
legacy_qualification_active() {
    python3 - "$qa_source" "$(id -u "$qa")" "$origin" "$$" <<'PY'
import os, sys
from pathlib import Path
src, uid, origin, me = sys.argv[1:]
for p in Path('/proc').glob('[0-9]*'):
    if p.name == me:
        continue
    try:
        owner = p.stat().st_uid
        args = (p/'cmdline').read_bytes().split(b'\0')
        if owner == 0 and len(args) == 4 and args[0].rsplit(b'/',1)[-1] == b'bash' and args[1].endswith(b'/install-veda-test-release.sh') and args[2] == os.fsencode(origin):
            sys.exit(0)
        if owner == int(uid) and (os.readlink(p/'cwd') == src or
                any(a.startswith(os.fsencode(src+'/')) for a in args)):
            sys.exit(0)
    except (OSError, ValueError):
        continue
sys.exit(1)
PY
}

qa_unit_running() {
    local state
    state=$(systemctl show "$1" --property=ActiveState --value) || return 1
    [[ $state == active || $state == activating || $state == reloading || $state == deactivating ]]
}

qualify_workspace() {
    local state="$work/qualification-run" name='' service='' latest='' line='' ticks=0
    report="$results/qa"
    # The receipt is verified again by replace-clean-site before switching.
    if [[ -f $state ]]; then
        IFS= read -r name < "$state"
        [[ $name =~ ^qa\.[A-Za-z0-9]{8}$ ]] || return 2
        report="$results/$name"
        service="skybridge-qa-${work##*.}-${name##*.}.service"
    fi
    if [[ -z $service ]] && legacy_qualification_active; then
        echo "Earlier installation or test still active; reconnect when it finishes. Logs: $report" >&2
        return 2
    fi
    if [[ -n $service ]] && systemctl is-failed --quiet "$service"; then
        journalctl -u "$service" -n 15 --no-pager -o cat
        echo "Server qualification failed: $report" >&2; return 1
    fi
    if qualification_marker "$report" SERVER_TESTS=FAIL; then
        echo "SERVER_TESTS=FAIL in $report" >&2; return 1
    fi
    if qualification_marker "$report" SERVER_TESTS=PASS && { [[ -z $service ]] || ! qa_unit_running "$service"; }; then
        qualification_marker "$report" "SOURCE_SHA=$sha" || { echo "Test report source mismatch" >&2; return 2; }
        echo "Reusing completed server tests: $report"; return 0
    fi
    if [[ -z $service ]] || ! qa_unit_running "$service"; then
        report=$(as_qa mktemp -d "$results/qa.XXXXXXXX"); name=${report##*/}
        service="skybridge-qa-${work##*.}-${name##*.}.service"
        printf '%s\n' "$name" >"$state.next"; mv -T -- "$state.next" "$state"
        local -a environment=()
        local key
        for key in CMS_TEST_PHP_PREFIX CMS_TEST_PY_PREFIX CMS_TEST_NODE_PREFIX CMS_TEST_CHROMIUM CMS_TEST_SODIUM_EXTENSION PLAYWRIGHT_BROWSERS_PATH; do
            if [[ -n ${!key:-} ]]; then environment+=("--setenv=$key=${!key}"); fi
        done
        systemd-run --unit="$service" --service-type=exec --uid="$qa" --gid="$(id -gn "$qa")" \
            --property=StandardOutput=journal --property=StandardError=journal \
            --working-directory="$qa_source" --setenv="LD_LIBRARY_PATH=$sqlite_lib" \
            --setenv="CMS_TEST_SQLITE_LIB_DIR=$sqlite_lib" --setenv="CMS_TEST_SPATIAL_SKY_ROOT=$results/sky" \
            "${environment[@]}" /bin/bash "$qa_source/docs/tools/server-qualification.sh" "$sha" "$prev" "$report" || return 1
    fi
    echo "SERVER_TEST_UNIT=$service REPORT=$report"
    while qa_unit_running "$service"; do
        line=$(journalctl -u "$service" -n 1 --no-pager -o cat)
        if [[ $line =~ ^RUN:\ (core|veda|spatial)$ ]]; then
            line+=" $(as_qa tail -n 8 "$report/logs/${BASH_REMATCH[1]}.log" 2>/dev/null | awk '/^NATIVE_CASE=/ {name=$0} END {print name}' || true)"
        fi
        if [[ $line != "$latest" ]] || (( ticks % 6 == 0 )); then
            printf '%(%T)T  %s\n' -1 "$line"
            latest=$line
        fi
        ticks=$((ticks+1))
        sleep 10
    done
    if ! systemctl is-failed --quiet "$service" && qualification_marker "$report" SERVER_TESTS=PASS &&
            qualification_marker "$report" "SOURCE_SHA=$sha"; then
        echo "SERVER_TESTS=PASS"; return 0
    fi
    journalctl -u "$service" -n 15 --no-pager -o cat
    echo "Server qualification did not pass: $report" >&2; return 1
}
