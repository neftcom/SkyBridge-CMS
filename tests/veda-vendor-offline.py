#!/usr/bin/env python3
"""Check transport byte reconstruction and the entire offline vendor package."""
import base64
import hashlib
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile

ROOT=Path(__file__).resolve().parents[1]
m=runpy.run_path(str(ROOT/'docs/tools/import-veda-vendors.py'))
decode=m['decode_member']
def row(path,data):
    return {'path':path,'bytes':len(data),'git_blob_sha1':hashlib.sha1(b'blob '+str(len(data)).encode()+b'\0'+data).hexdigest()}
def reject(fn):
    try:
        fn()
    except (ValueError,OSError):
        return
    raise AssertionError('Invalid transport was accepted')

with tempfile.TemporaryDirectory() as name:
    parts=Path(name).resolve()
    data=bytes(range(256))*1025
    spec=row(m['BUNDLE'],data)
    encoded=base64.b64encode(data)
    for i,(part,length) in enumerate(m['transport_parts'](0,spec)):
        (parts/part).write_bytes(encoded[i*m['CHUNK']:i*m['CHUNK']+length]+b'\n')
    assert decode(parts,0,spec)==data
    target=parts/'bundle-000.b64'
    original=target.read_bytes()
    target.write_bytes((b'A' if original[:1]!=b'A' else b'B')+original[1:])
    reject(lambda:decode(parts,0,spec))
    target.write_bytes(original[:-1])
    reject(lambda:decode(parts,0,spec))
    target.unlink()
    reject(lambda:decode(parts,0,spec))
    member=row('library/fixture.wasm',b'\0asm')
    (parts/'member-003.b64').write_bytes(base64.b64encode(b'\0asm')+b'\n')
    assert decode(parts,3,member)==b'\0asm'
if '--fixture-only' not in sys.argv:
    subprocess.check_call([sys.executable,'-B',str(ROOT/'docs/tools/import-veda-vendors.py'),'--check'])
print('VEDA_OFFLINE_VENDOR_CONTRACT=PASS')
