#!/usr/bin/env python3
"""Sign and verify a synthetic channel with disposable Ed25519 keys."""
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

root=Path(__file__).resolve().parents[1]
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
sign=runpy.run_path(str(root/'docs/tools/sign-update-channel.py'))['sign']
with tempfile.TemporaryDirectory() as name:
    p=Path(name);key=p/'key.pem';pub=p/'public.pem';channel=p/'channel.json';sig=p/'channel.json.sig'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True);key.chmod(0o600)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    raw=json.dumps({'build':2026120102,'version':'0.1b.2-dev','file':'SkyBridge-CMS-0.1b.2-dev.2026120102-folder.zip','bytes':100,'sha256':'a'*64,'changes':'fixture'}).encode()
    channel.write_bytes(raw);sign(channel,key,pub,openssl,sig)
    assert len(sig.read_bytes())==64 and channel.read_bytes()==raw
    try: sign(channel,key,pub,openssl,sig)
    except ValueError: pass
    else: raise AssertionError('Signature overwritten')
    key.chmod(0o644)
    try: sign(channel,key,pub,openssl,p/'other.sig')
    except ValueError: pass
    else: raise AssertionError('Unprotected key accepted')
print('PASS: offline signing, unchanged channel, no overwrite and protected private key.')
