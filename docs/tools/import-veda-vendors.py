#!/usr/bin/env python3
"""Import exact optional vendor trees without copying upstream history or activating code."""
import argparse
import hashlib
import json
from pathlib import Path
import re
import shutil
import stat
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[2]
IDS = ('cesiumjs', 'threejs', 'echarts')
LOCK = ROOT / 'docs/veda/vendor-git-lock.json'


def git(repo, *args):
    return subprocess.check_output(['git', '-C', str(repo), *args])


def require(ok, msg):
    if not ok:
        raise ValueError(msg)


def blob_id(data):
    return hashlib.sha1(b'blob ' + str(len(data)).encode('ascii') + b'\0' + data).hexdigest()


def read_lock():
    doc = json.loads(LOCK.read_bytes())
    require(doc['format'] == 1 and set(doc['vendors']) == set(IDS), 'Invalid vendor lock')
    require(re.fullmatch('[a-f0-9]{40}', doc['commit']), 'Invalid source commit')
    for vendor, spec in doc['vendors'].items():
        require(re.fullmatch('[a-f0-9]{40}', spec['tree']), 'Invalid tree pin')
        seen = set()
        for row in spec['files']:
            path = row['path']
            require(isinstance(path, str) and all(re.fullmatch('[A-Za-z0-9_.-]+', p) and p not in ('.','..')
                    for p in path.split('/')) and path not in seen and row['mode'] == '100644'
                    and type(row['bytes']) is int and 0 <= row['bytes'] <= 8388608
                    and re.fullmatch('[a-f0-9]{40}', row['git_blob_sha1']), 'Invalid vendor member')
            seen.add(path)
        require('receipt.json' in seen and 'provenance/package.json' in seen and
                any(p in seen for p in ('library/LICENSE','library/LICENSE.md','library/LICENSE.txt')),
                'Missing provenance/license')
    return doc


def verify(root, spec):
    require(root.is_dir() and not root.is_symlink() and root.resolve() == root, 'Unsafe vendor directory')
    actual = set()
    for path in root.rglob('*'):
        mode = path.lstat().st_mode
        require(not stat.S_ISLNK(mode) and (stat.S_ISDIR(mode) or stat.S_ISREG(mode)),
                'Unsafe vendor member: ' + str(path))
        if stat.S_ISREG(mode):
            actual.add(path.relative_to(root).as_posix())
    expected = {row['path'] for row in spec['files']}
    require(actual == expected, 'Vendor membership differs: ' + root.name)
    for row in spec['files']:
        path = root.joinpath(*row['path'].split('/'))
        require(path.stat().st_size == row['bytes'], 'Vendor size differs: ' + row['path'])
        require(blob_id(path.read_bytes()) == row['git_blob_sha1'], 'Vendor blob differs: ' + row['path'])


def stage(repo, ref, lock, destination, missing):
    actual = git(repo, 'rev-parse', '--verify', ref + '^{commit}').decode().strip()
    require(actual == lock['commit'], 'Source commit differs')
    for vendor in missing:
        spec = lock['vendors'][vendor]
        sha = git(repo, 'rev-parse', actual + ':vendor/' + vendor).decode().strip()
        require(sha == spec['tree'], 'Vendor source tree differs: ' + vendor)
        target = destination / vendor
        target.mkdir()
        for row in spec['files']:
            data = git(repo, 'cat-file', 'blob', row['git_blob_sha1'])
            require(len(data) == row['bytes'] and blob_id(data) == row['git_blob_sha1'],
                    'Unexpected source bytes: ' + row['path'])
            path = target.joinpath(*row['path'].split('/'))
            path.parent.mkdir(parents=True, exist_ok=True)
            with path.open('xb') as out:
                out.write(data)
        verify(target, spec)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    source = parser.add_mutually_exclusive_group(required=True)
    source.add_argument('--check', action='store_true', help='Verify source bytes without network')
    source.add_argument('--source-repo', type=Path, help='Existing separate Veda Git checkout')
    source.add_argument('--fetch', action='store_true', help='Fetch pinned commit into a temporary repository')
    a = parser.parse_args()
    lock = read_lock()
    vendor_root = ROOT / 'vendor'
    require(vendor_root.resolve(strict=True) == vendor_root and vendor_root.is_dir(), 'Unsafe vendor root')
    missing = []
    for vendor in IDS:
        dest = vendor_root / vendor
        if dest.exists() or dest.is_symlink():
            verify(dest, lock['vendors'][vendor])
            print('VERIFIED', vendor, len(lock['vendors'][vendor]['files']))
        else:
            missing.append(vendor)
    if a.check:
        if missing:
            print('MISSING', ','.join(missing))
            return 1
        print('VEDA_VENDOR_SOURCE=PASS')
        return 0
    if missing:
        with tempfile.TemporaryDirectory(prefix='.veda-vendor-', dir=ROOT.parent) as temp:
            temp = Path(temp)
            out = temp / 'staged'
            out.mkdir()
            if a.fetch:
                repo = temp / 'source'
                repo.mkdir()
                git(repo, 'init', '--quiet')
                git(repo, 'fetch', '--no-tags', '--depth=1', lock['source'], lock['commit'])
                ref = 'FETCH_HEAD'
            else:
                repo = a.source_repo.resolve(strict=True)
                require(repo != ROOT and ROOT not in repo.parents, 'Use a separate source repository')
                ref = lock['commit']
            stage(repo, ref, lock, out, missing)
            for vendor in missing:
                dest = vendor_root / vendor
                require(not dest.exists() and not dest.is_symlink(), 'Destination appeared during staging')
            for vendor in missing:
                shutil.move(str(out / vendor), str(vendor_root / vendor))
                print('IMPORTED', vendor, len(lock['vendors'][vendor]['files']))
    for vendor in IDS:
        verify(vendor_root / vendor, lock['vendors'][vendor])
    print('VEDA_VENDOR_SOURCE=PASS; source only, runtime admission unchanged')
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
