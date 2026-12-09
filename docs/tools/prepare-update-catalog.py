#!/usr/bin/env python3
"""Build a bounded signed-catalog candidate from reviewed downloads sidecars.

Each release.<build>.json has its own Ed25519 .sig and a matching full
archive. This tool verifies them with the operator's pinned public key.
It creates only unsigned catalog.json bytes for the existing offline signer.
"""
import argparse
import hashlib
import json
from pathlib import Path
import runpy

ROOT=Path(__file__).resolve().parents[2]
C=runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))


def prepare(downloads,public,openssl):
    require=C['require']
    require(downloads.resolve(strict=True)==downloads and downloads.is_dir(),'Canonical downloads directory required')
    offers=sorted(downloads.glob('release.*.json'))
    require(0<len(offers)<=C['CATALOG_COUNT'],'Invalid number of published offers')
    der=C['read_ed25519_public'](public,openssl);entries=[]
    for path in offers:
        require(path.resolve(strict=True)==path and path.is_file() and path.stat().st_size<=8192,
                'Invalid release record')
        sigpath=path.with_name(path.name+'.sig')
        require(sigpath.resolve(strict=True)==sigpath and sigpath.is_file() and sigpath.stat().st_size==64,
                'Missing individual release signature')
        raw=path.read_bytes();sig=sigpath.read_bytes()
        C['verify_ed25519'](raw,sig,der,openssl);offer=C['parse_channel'](raw)
        require(path.name==f"release.{offer['build']}.json" and 'transition' in offer,
                'Invalid typed release filename')
        archive=downloads/offer['file']
        require(archive.resolve(strict=True)==archive and archive.is_file() and archive.stat().st_size==offer['bytes'],
                'Missing or incorrect archive')
        with archive.open('rb') as stream:
            require(hashlib.file_digest(stream,'sha256').hexdigest()==offer['sha256'],'Archive digest differs')
        entries.append((C['build_key'](offer['build']),{'record':raw.hex(),'signature':sig.hex()}))
    result=(json.dumps({'format':C['CATALOG_FORMAT'],'offers':[row for _,row in sorted(entries,key=lambda item:item[0],reverse=True)]},
                       separators=(',',':'))+'\n').encode()
    C['parse_catalog'](result)
    return result


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--downloads',type=Path,required=True)
    p.add_argument('--public-key',type=Path,required=True)
    p.add_argument('--openssl',default='/usr/bin/openssl')
    p.add_argument('--output',type=Path,required=True)
    a=p.parse_args()
    raw=prepare(a.downloads,a.public_key,a.openssl)
    with a.output.open('xb') as f: f.write(raw)
    print('CATALOG_PREPARED_NOT_SIGNED',a.output)
