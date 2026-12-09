#!/usr/bin/env python3
"""Prepare unsigned typed metadata from independently reviewed folder archives.

No private key, live site, publication or installation authorization is used.
The existing offline channel signer is the only signing step.
"""
import argparse
import hashlib
import json
from pathlib import Path
import runpy
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]
E = runpy.run_path(str(ROOT / 'system/cli/update-agent-executor.py'))
C = E['IDENTITY']


def prepare(baseline, base_sha, target, target_sha, kind, changes):
    require = C['require']
    require(kind in ('file-patch', 'database-update'), 'Unknown update kind')
    require(isinstance(changes, str) and changes.strip() and len(changes.encode()) <= 8192,
            'Invalid update description')
    require(baseline.resolve(strict=True) == baseline and baseline.is_file()
            and target.resolve(strict=True) == target and target.is_file()
            and baseline != target, 'Expected separate canonical folder archives')
    with tempfile.TemporaryDirectory(prefix='cms-typed-offer-') as name:
        work = Path(name)
        old_dir, new_dir = work / 'old', work / 'new'
        old_dir.mkdir()
        new_dir.mkdir()
        old = E['verified_bundle'](baseline, base_sha, old_dir, historical=True)
        new = E['verified_bundle'](target, target_sha, new_dir)
        require(C['build_key'](new['build']) > C['build_key'](old['build'])
                and C['version_key'](new['version']) >= C['version_key'](old['version']),
                'Target must be newer')
        require(new['base'] <= old['schema'] <= new['schema'], 'Incompatible schema transition')
        require(all(old['files'].get(n) == new['files'].get(n) for n in E['PROTECTED_DATA']),
                'Storage layout requires separate qualification')
        offer = {
            'build': new['build'], 'version': new['version'], 'file': target.name,
            'bytes': target.stat().st_size, 'sha256': target_sha, 'changes': changes,
            'transition': {'kind': kind, 'schema': new['schema']},
        }
        if kind == 'file-patch':
            offer['transition'].update(base_build=old['build'], base_sha256=base_sha)
        else:
            offer['transition']['base_schema']=new['base']
        raw = (json.dumps(offer, ensure_ascii=False, separators=(',', ':')) + '\n').encode()
        require(C['parse_channel'](raw) == offer, 'Invalid offer')
        require(E['transition_kind'](offer, old, new) == kind, 'Invalid transition')
        if kind == 'file-patch':
            with zipfile.ZipFile(old_dir / 'payload.zip') as a, zipfile.ZipFile(new_dir / 'payload.zip') as b:
                def bounded(z, n):
                    require(z.getinfo(n).file_size <= 1048576, 'Oversized module contract')
                    return z.read(n)
                E['patch_module_contracts'](old, new, lambda n: bounded(a,n), lambda n: bounded(b,n))
        require(E['digest'](baseline) == base_sha and E['digest'](target) == target_sha,
                'Package changed during preparation')
        return raw


if __name__ == '__main__':
    p = argparse.ArgumentParser(description=__doc__)
    p.add_argument('--baseline', required=True, type=Path)
    p.add_argument('--baseline-sha256', required=True)
    p.add_argument('--target', required=True, type=Path)
    p.add_argument('--target-sha256', required=True)
    p.add_argument('--kind', required=True, choices=('file-patch','database-update'))
    p.add_argument('--changes', required=True)
    p.add_argument('--output', required=True, type=Path)
    a = p.parse_args()
    raw = prepare(a.baseline,a.baseline_sha256,a.target,a.target_sha256,a.kind,a.changes)
    with a.output.open('xb') as f:
        f.write(raw)
    print('OFFER_PREPARED_NOT_SIGNED', a.output)
