#!/usr/bin/env python3
"""Verify original renderer trees, exact member hashes and rejection of altered files."""
import hashlib
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
m = runpy.run_path(str(ROOT / 'docs/tools/import-veda-vendors.py'))


def reject(fn):
    try:
        fn()
    except (ValueError, OSError):
        return
    raise AssertionError('Invalid vendor tree was accepted')


with tempfile.TemporaryDirectory() as name:
    root = Path(name).resolve()
    data = b'\0asm' + bytes(range(256))
    row = {'path': 'library/fixture.wasm', 'bytes': len(data),
           'git_blob_sha1': hashlib.sha1(b'blob ' + str(len(data)).encode() + b'\0' + data).hexdigest()}
    spec = {'files': [row]}
    target = root / row['path']
    target.parent.mkdir()
    target.write_bytes(data)
    m['verify_directory'](root, spec)
    target.write_bytes(b'X' + data[1:])
    reject(lambda: m['verify_directory'](root, spec))
    target.write_bytes(data[:-1])
    reject(lambda: m['verify_directory'](root, spec))
    target.unlink()
    reject(lambda: m['verify_directory'](root, spec))
    target.write_bytes(data)
    extra = root / 'extra.b64'
    extra.write_bytes(b'legacy transport')
    reject(lambda: m['verify_directory'](root, spec))
    extra.unlink()
    target.unlink()
    target.symlink_to(__file__)
    reject(lambda: m['verify_directory'](root, spec))

if '--fixture-only' not in sys.argv:
    subprocess.check_call([sys.executable, '-B', str(ROOT / 'docs/tools/import-veda-vendors.py'), '--check'])
    assert all((ROOT / 'vendor' / name / 'receipt.json').is_file() for name in m['IDS'])
    assert not (ROOT / 'downloads/vendor/cesiumjs').exists()
print('VEDA_OFFLINE_VENDOR_CONTRACT=PASS')
