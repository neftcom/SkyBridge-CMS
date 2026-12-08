#!/usr/bin/env python3
"""Verify the exact dormant visualizer vendor subset against the acquisition receipts."""
import hashlib
import json
from pathlib import Path, PurePosixPath
import re
import stat

ROOT = Path(__file__).resolve().parents[2]
PLAN = ROOT/'docs/tools/visualizer-vendors.json'
IDS = ('cesiumjs','threejs','echarts')


def require(ok, message):
    if not ok:
        raise ValueError(message)


def regular(path):
    require(path.resolve(strict=True)==path and stat.S_ISREG(path.lstat().st_mode),
            'Unsafe vendor member: '+str(path))
    return path.read_bytes()


def verify(root):
    root = Path(root).resolve(strict=True)
    plan = json.loads(PLAN.read_bytes())
    specs = {p['id']:p for p in plan['packages']}
    require(set(specs)==set(IDS), 'Unexpected vendor plan')
    rows = []
    for vendor in IDS:
        spec = specs[vendor]
        base = root/'vendor'/vendor
        receipt = json.loads(regular(base/'receipt.json'))
        require(receipt.get('format')==1 and receipt.get('id')==vendor and
                receipt.get('state')=='STAGED_NOT_QUALIFIED' and
                receipt.get('registry_integrity_verified') is True and
                receipt.get('runtime_enabled') is False and
                receipt.get('name')==spec['npm'] and receipt.get('version')==spec['version'] and
                receipt.get('license')==spec['license'] and
                receipt.get('upstream_sha256')==spec['upstream_sha256'],
                'Vendor receipt/pin differs: '+vendor)
        members = {'receipt.json'}
        library_bytes = 0
        for member in receipt['files']:
            name = member['path']
            require(isinstance(name,str) and not any(c in name for c in ('\\',':','\0')) and
                    all(p not in ('','.','..') for p in name.split('/')) and
                    name.startswith(('library/','provenance/')) and name not in members,
                    'Unexpected receipt member: '+str(name))
            require(type(member['bytes']) is int and member['bytes']>=0 and
                    re.fullmatch('[a-f0-9]{64}',member['sha256']), 'Invalid member digest')
            path = base.joinpath(*PurePosixPath(name).parts)
            raw = regular(path)
            require(len(raw)==member['bytes'] and hashlib.sha256(raw).hexdigest()==member['sha256'],
                    'Vendor byte mismatch: '+vendor+'/'+name)
            members.add(name)
            if name.startswith('library/'):
                library_bytes += len(raw)
            rows.append({'path':'vendor/'+vendor+'/'+name,'bytes':len(raw),
                         'git_blob_sha1':hashlib.sha1(b'blob '+str(len(raw)).encode()+b'\0'+raw).hexdigest(),
                         'sha256':member['sha256'],'upstream_sha256':spec['upstream_sha256']})
        actual = set()
        for path in base.rglob('*'):
            mode = path.lstat().st_mode
            require(not stat.S_ISLNK(mode) and (stat.S_ISDIR(mode) or stat.S_ISREG(mode)),
                    'Unexpected linked or special vendor member')
            if stat.S_ISREG(mode):
                actual.add(path.relative_to(base).as_posix())
        require(actual==members and library_bytes==receipt['library_bytes'] and library_bytes>0,
                'Vendor inventory differs: '+vendor)
        require('provenance/package.json' in members and 'provenance/registry.json' in members and
                any('library/'+name in members for name in spec['license_names']),
                'Missing original vendor provenance/license: '+vendor)
        for group in spec['choose']:
            require(sum('library/'+name in members for name in group)==1,
                    'Missing/ambiguous required vendor choice: '+vendor)
        for name in spec['files']:
            require('library/'+name in members, 'Missing required vendor file: '+name)
        print('VENDOR_BYTES_VERIFIED '+vendor+' '+str(library_bytes), flush=True)
    return rows


if __name__=='__main__':
    verify(ROOT)
