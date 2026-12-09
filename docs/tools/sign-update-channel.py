#!/usr/bin/env python3
"""Sign the exact final channel bytes offline; never publish or generate a release."""
import argparse
import os
from pathlib import Path
import runpy
import stat
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[2]
C=runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))


def sign(channel,private,public,openssl,destination,catalog=False):
    raw=channel.read_bytes()
    if catalog:
        entries=C['parse_catalog'](raw)
        der=C['read_ed25519_public'](public,openssl)
        for _,message,sig in entries: C['verify_ed25519'](message,sig,der,openssl)
    else:
        C['parse_channel'](raw)
    C['require'](private.resolve(strict=True)==private and private.is_file() and not private.stat().st_mode&0o077 and ROOT not in private.parents,'Private key must be protected and outside the source tree')
    C['require'](destination.parent.is_dir() and not destination.exists() and not destination.is_symlink(),'Choose a new signature destination')
    with tempfile.TemporaryDirectory() as work:
        msg=Path(work)/'channel';sig=Path(work)/'sig';msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(private),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        signature=sig.read_bytes()
        if catalog: C['verify_catalog'](raw,signature,der,openssl)
        else: C['verify_channel'](raw,signature,public,openssl)
        C['require'](channel.read_bytes()==raw,'Channel changed while signing')
        with destination.open('xb') as f: f.write(signature);f.flush();os.fsync(f.fileno())
    print('PASS: Ed25519 signature of exact channel bytes:',destination)


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    for key in ('channel','private-key','public-key','signature'):p.add_argument('--'+key,type=Path,required=True)
    p.add_argument('--openssl',default='/usr/bin/openssl');p.add_argument('--catalog',action='store_true');a=p.parse_args()
    sign(a.channel,a.private_key,a.public_key,a.openssl,a.signature,a.catalog)
