#!/usr/bin/env python3
"""Verify and restore the exact renderer source inventory without any network."""
import argparse
import base64
import hashlib
import json
from pathlib import Path
import re
import runpy
import stat
import tempfile

ROOT = Path(__file__).resolve().parents[2]
LOCK = ROOT / 'docs/veda/vendor-git-lock.json'
PARTS = ROOT / 'downloads/vendor/cesiumjs/parts'
IDS = ('cesiumjs', 'threejs', 'echarts')
BUNDLE = 'library/Build/Cesium/Cesium.js'
CHUNK = 262144
MAX_MEMBER = 8388608


def require(ok, msg):
    if not ok:
        raise ValueError(msg)


def blob_id(data):
    return hashlib.sha1(b'blob ' + str(len(data)).encode('ascii') + b'\0' + data).hexdigest()


def read_lock():
    doc = json.loads(LOCK.read_bytes())
    require(doc['format'] == 1 and set(doc['vendors']) == set(IDS), 'Invalid vendor lock')
    for vendor, spec in doc['vendors'].items():
        require(re.fullmatch('[a-f0-9]{40}', spec['tree']), 'Invalid provenance tree')
        seen = set()
        for row in spec['files']:
            path = row['path']
            require(isinstance(path, str) and all(re.fullmatch('[A-Za-z0-9_.-]+', p) and p not in ('.','..')
                    for p in path.split('/')) and path not in seen and row['mode'] == '100644'
                    and type(row['bytes']) is int and 0 <= row['bytes'] <= MAX_MEMBER
                    and re.fullmatch('[a-f0-9]{40}', row['git_blob_sha1']), 'Invalid vendor member')
            seen.add(path)
        require('receipt.json' in seen and 'provenance/package.json' in seen and
                any(p in seen for p in ('library/LICENSE','library/LICENSE.md','library/LICENSE.txt')),
                'Missing provenance/license')
    return doc


def regular(path, length):
    require(path.resolve(strict=True) == path and stat.S_ISREG(path.lstat().st_mode),
            'Unsafe package member: ' + str(path))
    require(path.stat().st_size == length, 'Size differs: ' + str(path))
    return path.read_bytes()


def verify_bytes(row, data):
    require(len(data) == row['bytes'] and blob_id(data) == row['git_blob_sha1'],
            'Original member digest differs: ' + row['path'])


def transport_parts(i, row):
    length = ((row['bytes'] + 2) // 3) * 4
    if row['path'] == BUNDLE:
        return [('bundle-%03d.b64' % j, min(CHUNK, length-j*CHUNK))
                for j in range((length+CHUNK-1)//CHUNK)]
    return [('member-%03d.b64' % i, length)]


def decode_member(parts, i, row):
    chunks = []
    for name, length in transport_parts(i, row):
        raw = regular(parts / name, length + 1)
        require(raw.endswith(b'\n'), 'Invalid transport terminator: ' + name)
        decoded = base64.b64decode(raw[:-1], validate=True)
        require(base64.b64encode(decoded) == raw[:-1], 'Noncanonical transport: ' + name)
        chunks.append(decoded)
    data = b''.join(chunks)
    verify_bytes(row, data)
    return data


def verify_directory(root, spec):
    require(root.resolve(strict=True) == root and root.is_dir(), 'Unsafe vendor directory')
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
        verify_bytes(row, regular(root / row['path'], row['bytes']))


def stage(destination, lock, parts=PARTS, source=ROOT):
    require(parts.resolve(strict=True) == parts and parts.is_dir(), 'Unsafe transport directory')
    cesium = lock['vendors']['cesiumjs']
    expected = {name for i,row in enumerate(cesium['files']) for name,_ in transport_parts(i,row)}
    require({p.name for p in parts.iterdir()} == expected, 'Cesium transport membership differs')
    for vendor in IDS:
        spec = lock['vendors'][vendor]
        target = destination / 'vendor' / vendor
        target.mkdir(parents=True)
        original = source / 'vendor' / vendor
        if vendor != 'cesiumjs':
            verify_directory(original, spec)
        for i,row in enumerate(spec['files']):
            data = (decode_member(parts, i, row) if vendor == 'cesiumjs'
                    else regular(original / row['path'], row['bytes']))
            verify_bytes(row, data)
            output = target / row['path']
            output.parent.mkdir(parents=True, exist_ok=True)
            with output.open('xb') as f:
                f.write(data)
        verify_directory(target, spec)
    # Verify original SHA-256 receipts, registry identity and required assets.
    runpy.run_path(str(ROOT / 'docs/tools/visualizer-vendor-integrity.py'))['verify'](destination)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    mode = parser.add_mutually_exclusive_group(required=True)
    mode.add_argument('--check', action='store_true', help='Verify every original byte offline')
    mode.add_argument('--output', type=Path, help='New separate renderer source directory')
    a = parser.parse_args()
    lock = read_lock()
    if a.output is None:
        with tempfile.TemporaryDirectory(prefix='cms-veda-vendor-') as name:
            stage(Path(name).resolve(), lock)
    else:
        target = a.output.absolute()
        parent = target.parent.resolve(strict=True)
        require(target.parent == parent and not target.exists() and not target.is_symlink()
                and target != ROOT and not target.is_relative_to(ROOT),
                'Choose a new canonical directory outside the CMS source')
        with tempfile.TemporaryDirectory(prefix='.cms-veda-vendor-', dir=parent) as name:
            work = Path(name).resolve() / 'verified'
            work.mkdir(mode=0o700)
            stage(work, lock)
            require(not target.exists() and not target.is_symlink(), 'Destination appeared')
            work.rename(target)
    print('VEDA_VENDOR_SOURCE=PASS; exact offline restoration, runtime admission unchanged')
    return 0


if __name__ == '__main__':
    raise SystemExit(main())
