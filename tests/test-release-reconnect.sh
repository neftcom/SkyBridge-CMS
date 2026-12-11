#!/usr/bin/env bash
# Exercise the operator's reconnect state machine with an isolated service stand-in.
set -Eeuo pipefail
root=$(cd "$(dirname "$0")/.." && pwd -P)
source "$root/docs/tools/test-release-qualification.sh"
temp=$(mktemp -d)
trap 'rm -rf -- "$temp"' EXIT
work=$temp/skybridge-test-release.ABCDEFGH
results=$work/results; qa_source=$results/checkout
qa=$(id -un); origin=https://fixture.example; sha=$(printf 'a%.0s' {1..40}); prev=$(printf 'b%.0s' {1..40})
sqlite_lib=/fixture/lib
mkdir -p "$results/qa/logs" "$qa_source"
as_qa(){ "$@"; }
legacy_qualification_active(){ [[ -e $temp/legacy-running ]]; }
systemctl(){
    case $1 in
        is-failed) [[ -e $temp/failed ]];;
        show) if [[ -e $temp/running ]]; then echo active; else echo inactive; fi;;
        *) return 2;;
    esac
}
journalctl(){ echo 'RUN: core'; }
systemd-run(){
    local args=("$@") last="${!#}"
    [[ $last == "$results"/qa.* && -d $last ]]
    [[ " ${args[*]} " == *" --uid=$qa "* && " ${args[*]} " == *" $sha $prev $last " ]]
    echo "$last" >>"$temp/launches"
    touch "$temp/running"
    # This process has no terminal or file descriptors from the SSH controller.
    setsid bash -c '
        for ((i=0;i<200;++i)); do
            if [[ -e "$1/finish" ]]; then
                printf "SOURCE_SHA=%s\nSERVER_TESTS=PASS\n" "$3" >"$2/summary.txt"
                rm "$1/running"; exit 0
            fi
            sleep .05
        done
        exit 1' _ "$temp" "$last" "$sha" </dev/null >/dev/null 2>&1 &
}
sleep(){
    if [[ -e $temp/drop ]]; then exit 75; fi
    touch "$temp/finish"
    command sleep .1
}
printf 'PASS: environment\n' >"$results/qa/summary.txt"
touch "$temp/legacy-running"
if (qualify_workspace); then exit 1; fi
[[ ! -e $temp/launches ]]
rm "$temp/legacy-running"
touch "$temp/drop"
set +e
(qualify_workspace)
rc=$?
set -e
[[ $rc == 75 && -e $temp/running && ! -e $temp/finish ]]
rm "$temp/drop"
qualify_workspace
[[ $(wc -l <"$temp/launches") == 1 && $report == "$(cat "$temp/launches")" ]]
[[ $(cat "$results/qa/summary.txt") == 'PASS: environment' ]]
qualify_workspace
[[ $(wc -l <"$temp/launches") == 1 ]]
touch "$temp/failed"
if (qualify_workspace); then exit 1; fi
rm "$temp/failed"
echo SERVER_TESTS=FAIL >"$report/summary.txt"
if (qualify_workspace); then exit 1; fi
rm "$work/qualification-run"
printf 'SOURCE_SHA=%s\nSERVER_TESTS=PASS\n' "$sha" >"$results/qa/summary.txt"
qualify_workspace
[[ $report == "$results/qa" && $(wc -l <"$temp/launches") == 1 ]]
echo "TEST_RELEASE_RECONNECT=PASS"
