#!/usr/bin/env bash
# Run from an isolated checkout as the dedicated non-root acceptance account.
set -Eeuo pipefail
umask 077
ROOT=$(cd -- "$(dirname -- "$0")/../.." && pwd -P)
SHA=${1:?Exact source SHA required}
PREV=${2:?Previous exact SHA required}
WORK=${3:?Private result directory required}
[[ $(id -u) != 0 ]] || { echo 'BLOCKED: run as non-root acceptance user'; exit 2; }
[[ $SHA =~ ^[0-9a-f]{40}$ && $PREV =~ ^[0-9a-f]{40}$ ]] || exit 2
WORK=$(realpath -e -- "$WORK")
[[ -d $WORK && -O $WORK && $WORK != "$ROOT" && $WORK != "$ROOT/"* ]] || exit 2
[[ ! -e $WORK/logs && ! -e $WORK/summary.txt ]] || { echo 'Choose new result directory'; exit 2; }
cd "$ROOT"
[[ $(git rev-parse HEAD) == "$SHA" && -z $(git status --porcelain --untracked-files=all) ]] || exit 2
mkdir -m 700 "$WORK/logs" "$WORK/home"
ORIGINAL_HOME=${QA_ORIGINAL_HOME:-$(getent passwd "$(id -un)" | cut -d: -f6)}
export HOME="$WORK/home" PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1
unset PHPRC PHP_INI_SCAN_DIR
PHP_PREFIX=${CMS_TEST_PHP_PREFIX:-/opt/skybridge-cms/php-8.4.28}
PY_PREFIX=${CMS_TEST_PY_PREFIX:-/opt/skybridge-cms/acceptance-tools/playwright-1.65.3}
NODE_PREFIX=${CMS_TEST_NODE_PREFIX:-/opt/skybridge-cms/acceptance-tools/node-v22.22.0-linux-x64}
[[ ! -x $NODE_PREFIX/bin/node ]] || export PATH="$NODE_PREFIX/bin:$PATH"
SQLITE_LIB=${CMS_TEST_SQLITE_LIB_DIR:-/opt/skybridge-cms/sqlite-3.54.1/lib}
[[ ! -x $PHP_PREFIX/bin/php ]] || export PATH="$PHP_PREFIX/bin:$PATH"
[[ ! -x $PY_PREFIX/bin/python3 ]] || export PATH="$PY_PREFIX/bin:$PATH"
if [[ -r $SQLITE_LIB/libsqlite3.so.0 ]]; then
    export CMS_TEST_SQLITE_LIB_DIR="$SQLITE_LIB" LD_LIBRARY_PATH="$SQLITE_LIB"
fi
node_ok() { local major; major=$("$1" -p 'process.versions.node.split(".")[0]' 2>/dev/null) || return 1; [[ $major =~ ^[0-9]+$ ]] && ((major >= 22)); }
if ! node_ok "$(command -v node || true)"; then
    while IFS= read -r -d '' candidate; do
        if [[ -x $candidate ]] && node_ok "$candidate"; then export PATH="$(dirname "$candidate"):$PATH"; break; fi
    done < <(find /opt "$ORIGINAL_HOME/.nvm/versions/node" -maxdepth 6 -type f -path '*/bin/node' -print0 2>/dev/null || true)
fi
# Server qualification must reuse installed tools. Provisioning is separate.
if [[ ${BUILD_RUNTIME:-0} == 1 || ${INSTALL_BROWSER:-0} == 1 ]]; then
    echo 'BLOCKED: provision tools separately; server qualification only reuses installed runtimes.' >&2
    exit 2
fi
# Do not edit the installed PHP configuration or load an extension twice.
if ! php -r 'exit(extension_loaded("sodium") ? 0 : 1);'; then
    SODIUM_EXTENSION=${CMS_TEST_SODIUM_EXTENSION:-$ORIGINAL_HOME/.local/lib/skybridge-cms/php-8.4.28/sodium.so}
    if [[ -f $SODIUM_EXTENSION && -r $SODIUM_EXTENSION ]]; then
        [[ $SODIUM_EXTENSION =~ ^/[a-zA-Z0-9_./-]+$ ]] || exit 2
        mkdir -m 700 "$WORK/php-conf.d"
        printf 'extension="%s"\n' "$SODIUM_EXTENSION" > "$WORK/php-conf.d/90-acceptance-sodium.ini"
        export PHP_INI_SCAN_DIR=":$WORK/php-conf.d"
    fi
fi
if [[ -n ${CMS_TEST_CHROMIUM:-} ]]; then
    : # Explicit operator selection takes precedence over automatic discovery.
elif [[ -d $ORIGINAL_HOME/.cache/ms-playwright ]]; then
    export PLAYWRIGHT_BROWSERS_PATH="$ORIGINAL_HOME/.cache/ms-playwright" CMS_TEST_CHROMIUM=managed
elif command -v chromium >/dev/null; then
    export CMS_TEST_CHROMIUM="$(command -v chromium)"
elif command -v chromium-browser >/dev/null; then
    export CMS_TEST_CHROMIUM="$(command -v chromium-browser)"
fi
SUMMARY="$WORK/summary.txt"
PASSED=0 FAILED=0
QUALIFICATION_START=$SECONDS
{ echo "SOURCE_SHA=$SHA"; cat VERSION; echo "REPORT_DIR=$WORK"; id; command -v php; php -v | head -n 1; node -v || true; echo "BROWSER_CACHE=${PLAYWRIGHT_BROWSERS_PATH:-default}"; } | tee "$SUMMARY"
run_case() {
    local name=$1 rc=0 started=$SECONDS; shift
    echo "RUN: $name"
    if [[ $name == full-gate ]]; then
        # Keep the complete log while displaying actual gate progress, including
        # every failure. No second full run is needed to diagnose omitted cases.
        local -a pipeline
        if "$@" 2>&1 | tee "$WORK/logs/$name.log" | awk '
            /^(PASS|FAIL|BLOCKED|NOT_RUN)[[:space:]]+[[:alnum:]_-]+:/ {
                n++; if ($1 != "PASS" || n % 25 == 0) { print "GATE [" n "] " $0; fflush() }
            }
            /^ACCEPTANCE_EXIT=/ { print; fflush() }
        '; then :; else
            pipeline=("${PIPESTATUS[@]}")
            rc=${pipeline[0]}
            if [[ $rc == 0 ]]; then rc=1; fi
        fi
    else
        "$@" >"$WORK/logs/$name.log" 2>&1 || rc=$?
    fi
    if [[ $rc == 0 ]]; then PASSED=$((PASSED+1)); echo "PASS: $name" | tee -a "$SUMMARY";
    else FAILED=$((FAILED+1)); echo "FAIL: $name RC=$rc" | tee -a "$SUMMARY"; tail -n 20 "$WORK/logs/$name.log"; fi
    echo "TIMING: $name SECONDS=$((SECONDS-started)) RC=$rc" | tee -a "$SUMMARY"
    return "$rc"
}
run_case package python3 -B system/cli/package-site.py . --tree --check-install || exit 1
run_case source-size python3 -B tests/source-file-size.py --previous "$PREV" || true
run_case composition python3 -B tests/common-edition-contract.py || true
run_case clean-install-preparation python3 -B tests/clean-site-candidate.py || true
run_case search-policy php tests/search-policy-regression.php || true
run_case signed-evidence php tests/signed-evidence.php || true
run_case flat-update-identity python3 -B tests/flat-update-identity.py || true
run_case locales python3 -B tests/locale-dictionaries.py || true
ENV_OK=0; run_case environment python3 -B docs/tools/acceptance-runtime.py check && ENV_OK=1 || true
run_case core python3 -B tests/common-native-matrix.py core || true
run_case spatial python3 -B tests/common-native-matrix.py spatial || true
run_case veda python3 -B tests/common-native-matrix.py veda || true
for name in chat-job-receipts chat-history-query avatar-settings contact-delivery-receipts content-feeds max-forum-connection digest-queue-order digest-search-policy digest-scaled-queue site-diagnostics site-diagnostics-feedback sitemap-state telegram-forum-format messaging-service text-library-model payments-model; do
    run_case "$name" php "tests/$name.php" || true
done
BROWSER_OK=0; run_case browser-runtime python3 -B tests/browser_runtime.py && BROWSER_OK=1 || true
if [[ $ENV_OK == 1 && $BROWSER_OK == 1 ]]; then
    run_case full-gate python3 -B docs/tools/run-native-gate.py --sha "$SHA" --output "$WORK/full" || true
else echo 'FULL_GATE=BLOCKED' | tee -a "$SUMMARY"; fi
{ echo "TOTAL_SECONDS=$((SECONDS-QUALIFICATION_START))"; echo "PASSED=$PASSED"; echo "FAILED=$FAILED"; echo "REPORT_DIR=$WORK"; [[ $FAILED == 0 ]] && echo SERVER_TESTS=PASS || echo SERVER_TESTS=FAIL; } | tee -a "$SUMMARY"
test "$FAILED" -eq 0
