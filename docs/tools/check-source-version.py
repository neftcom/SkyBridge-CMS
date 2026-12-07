#!/usr/bin/env python3
"""Check completed source package version/build policy using exact Git trees."""
import argparse
from datetime import datetime, timezone
from pathlib import Path
import runpy
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
PACKAGE = runpy.run_path(str(ROOT / 'system/cli/package-site.py'))
CONTRACT = runpy.run_path(str(ROOT / 'system/cli/update-agent-contract.py'))
version_key = CONTRACT['version_key']
validate_build = CONTRACT['validate_build']
build_key = CONTRACT['build_key']
METADATA = {'VERSION', 'system/build-id.txt'}


def require(ok, message):
    if not ok:
        raise ValueError(message)


def compare(previous_version, previous_build, current_version, current_build, runtime_changed):
    old, new = version_key(previous_version), version_key(current_version)
    before, after = validate_build(previous_build), validate_build(current_build)
    require(new >= old, 'Application version regressed')
    if runtime_changed:
        require(build_key(after) > build_key(before), 'Changed runtime requires a strictly newer calendar build')
    else:
        require(current_version == previous_version and after == before,
                'Documentation/tests/metadata-only changes must keep version and build')
    return {'version': current_version, 'build': after, 'runtime_changed': runtime_changed}


def git(root, *args):
    return subprocess.check_output(['git', '-C', str(root), *args])


def commit(root, rev):
    return git(root, 'rev-parse', '--verify', '--end-of-options', rev+'^{commit}').decode().strip()


def snapshot(root, sha):
    records = {}
    for row in git(root, 'ls-tree', '-r', '-l', '-z', '--full-tree', sha).split(b'\0'):
        if not row:
            continue
        meta, path = row.split(b'\t', 1)
        mode, kind, digest, size = meta.decode('ascii').split()
        require(kind == 'blob' and mode in ('100644','100755'), 'Unsupported source tree entry')
        name = path.decode('utf-8')
        require(PACKAGE['safe'](name), 'Unsafe source path')
        records[name] = (int(size), digest)
    # Use the same inclusion policy as the distribution verifier; don't
    # classify by hand-written extensions or directory approximations.
    runtime = PACKAGE['install_records'](records)
    require('VERSION' in runtime, 'Missing runtime version metadata')
    return {p: v for p, v in runtime.items() if p not in METADATA}


def check(previous, current='HEAD', root=ROOT):
    before, after = commit(root, previous), commit(root, current)
    require(subprocess.run(['git','-C',str(root),'merge-base','--is-ancestor',before,after],
                           stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode == 0,
            'Previous completed build must be an ancestor of the candidate')
    def identity(sha, historical=False):
        raw = git(root,'show',f'{sha}:VERSION')
        legacy = bool(git(root,'ls-tree','--name-only',sha,'system/build-id.txt'))
        require(historical or not legacy, 'Obsolete split build metadata in current candidate')
        if legacy:
            return CONTRACT['archived_release_identity'](raw,git(root,'show',f'{sha}:system/build-id.txt'))
        return CONTRACT['release_identity'](raw)
    a,b = snapshot(root,before), snapshot(root,after)
    changes = sorted(k for k in a.keys()|b.keys() if a.get(k)!=b.get(k))
    old_version, old_build = identity(before,historical=True)
    new_version, new_build = identity(after)
    result=compare(old_version,str(old_build),new_version,str(new_build),bool(changes))
    if changes:
        # Validate against the commit that actually assigned VERSION. A later
        # manifest-only or test commit must not invalidate a completed package.
        stamp = git(root,'log','-1','--first-parent','--format=%ct',after,'--','VERSION').decode().strip()
        require(bool(stamp), 'Missing build assignment commit')
        assigned_day = datetime.fromtimestamp(int(stamp),timezone.utc).strftime('%Y%m%d')
        require(str(new_build)[:8] == assigned_day, 'Build date differs from UTC assignment day')
    return result | {'previous':before,'current':after,'changed_runtime_paths':changes}


if __name__=='__main__':
    import json
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--previous',required=True,help='Exact preceding completed source package SHA')
    parser.add_argument('--current',default='HEAD',help='Exact candidate SHA (default HEAD)')
    args=parser.parse_args()
    try:
        print(json.dumps(check(args.previous,args.current),indent=2))
    except (ValueError,TypeError,KeyError,OSError,subprocess.CalledProcessError) as error:
        sys.exit(f'Version policy failed: {error}')
