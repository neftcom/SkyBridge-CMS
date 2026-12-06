#!/usr/bin/env python3
"""Check completed source package version/build policy using exact Git trees."""
import argparse
from datetime import date
from pathlib import Path
import re
import runpy
import subprocess
import sys

ROOT = Path(__file__).resolve().parents[2]
PACKAGE = runpy.run_path(str(ROOT / 'system/cli/package-site.py'))
CONTRACT = runpy.run_path(str(ROOT / 'system/cli/update-agent-contract.py'))
version_key = CONTRACT['version_key']
METADATA = {'VERSION', 'system/build-id.txt'}


def require(ok, message):
    if not ok:
        raise ValueError(message)


def validate_build(raw):
    require(isinstance(raw, str) and re.fullmatch(r'[0-9]{10}', raw), 'Expected build YYYYMMDDNN')
    date(int(raw[:4]), int(raw[4:6]), int(raw[6:8]))
    require(1 <= int(raw[8:]) <= 99, 'Build sequence must be 01–99')
    return int(raw)


def compare(previous_version, previous_build, current_version, current_build, runtime_changed):
    old, new = version_key(previous_version), version_key(current_version)
    before, after = validate_build(previous_build), validate_build(current_build)
    require(new >= old, 'Application version regressed')
    if runtime_changed:
        require(after > before, 'Changed runtime requires a strictly newer build')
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
    require(METADATA <= runtime.keys(), 'Missing runtime version metadata')
    return {p: v for p, v in runtime.items() if p not in METADATA}


def check(previous, current='HEAD', root=ROOT):
    before, after = commit(root, previous), commit(root, current)
    require(subprocess.run(['git','-C',str(root),'merge-base','--is-ancestor',before,after],
                           stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode == 0,
            'Previous completed build must be an ancestor of the candidate')
    def metadata(sha, path):
        return git(root,'show',f'{sha}:{path}').decode('utf-8').strip()
    a,b = snapshot(root,before), snapshot(root,after)
    changes = sorted(k for k in a.keys()|b.keys() if a.get(k)!=b.get(k))
    result=compare(metadata(before,'VERSION'),metadata(before,'system/build-id.txt'),
                   metadata(after,'VERSION'),metadata(after,'system/build-id.txt'),bool(changes))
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
