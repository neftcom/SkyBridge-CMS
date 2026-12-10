#!/usr/bin/env python3
"""Verify a pinned unsigned test folder against the exact reviewed source.
No site, network, FPM configuration or signed-channel mutation.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import re
import runpy
import shutil
import stat
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]
host = runpy.run_path(str(ROOT/'docs/tools/candidate-host.py'))
builder = runpy.run_path(str(ROOT/'docs/tools/folder-package.py'))
require = host['require']
digest = host['DIGEST']


def compare(published, pin, rebuilt, work):
    """Compare exact uncompressed members, not platform-dependent deflate bytes."""
    identity = host['extract_folder'](published, pin, work/'published-payload.zip')
    reference = host['extract_folder'](rebuilt, digest(rebuilt), work/'reference-payload.zip')
    require(identity == reference, 'Published folder differs from source build')
    with zipfile.ZipFile(published) as actual, zipfile.ZipFile(rebuilt) as expected:
        raw = actual.read('release.json')
        reference_raw = expected.read('release.json')
        meta, reference_meta = json.loads(raw), json.loads(reference_raw)
        # Both inner inventories and both inner ZIP digests have already been
        # verified by the shared intake. Only deflate transport may differ.
        require({k:v for k,v in meta.items() if k!='zip'} ==
                {k:v for k,v in reference_meta.items() if k!='zip'},
                'Published package inventory or baseline contract differs from source')
        for member in ('.htaccess','folder.php','template.php'):
            require(actual.read(member)==expected.read(member),
                    'Published launcher member differs: '+member)
        old = hashlib.sha256(reference_raw).hexdigest().encode()
        new = hashlib.sha256(raw).hexdigest().encode()
        index = expected.read('index.php')
        marker = b"define('SPS_FOLDER_PACKAGE', '"+old+b"');"
        require(index.count(marker)==1 and actual.read('index.php') ==
                index.replace(marker,b"define('SPS_FOLDER_PACKAGE', '"+new+b"');",1),
                'Published launcher contract differs')
    return identity


def review(source, pin, baseline_pin, output):
    require(host['SHA'].fullmatch(pin) and host['SHA'].fullmatch(baseline_pin),
            'Independent outer archive SHA-256 pins required')
    require(source.resolve(strict=True)==source and source.is_file() and
            0<source.stat().st_size<=host['LIMIT'], 'Canonical bounded published folder required')
    require(output.parent.resolve(strict=True)==output.parent and
            not output.parent.is_relative_to(ROOT) and not os.path.lexists(output),
            'Use a new private destination outside the source checkout')
    mode=output.parent.stat()
    require(mode.st_uid==os.geteuid() and stat.S_IMODE(mode.st_mode)&0o077==0,
            'Private operator work directory required')
    old = host['offer_record'](json.loads((ROOT/'downloads/candidate.json').read_bytes()))
    require(old['sha256']==baseline_pin, 'Installed baseline pin differs from source candidate')
    with tempfile.TemporaryDirectory(prefix='cms-published-review-',dir=output.parent) as name:
        work=Path(name)
        checked=work/'published.zip'
        # Copy into the private directory before validating or extracting.
        with source.open('rb') as inp, checked.open('xb') as out:
            remaining=host['LIMIT']+1
            while remaining:
                chunk=inp.read(min(remaining,1048576))
                if not chunk:break
                out.write(chunk)
                remaining-=len(chunk)
            require(remaining>0,'Published folder size limit exceeded')
        require(digest(checked)==pin,'Published folder SHA-256 differs')
        rebuilt=work/'reference.zip'
        builder['build'](rebuilt,include_candidate_baseline=True)
        identity=compare(checked,pin,rebuilt,work)
        # Publish exactly the independently pinned original bytes, never the
        # locally recompressed reference. The destination must be absent.
        os.link(checked,output)
    return identity


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--folder',required=True,type=Path)
    parser.add_argument('--sha256',required=True)
    parser.add_argument('--baseline-sha256',required=True)
    parser.add_argument('--output',required=True,type=Path)
    args=parser.parse_args()
    os.umask(0o077)
    version,build=review(args.folder,args.sha256,args.baseline_sha256,args.output)
    print(f'PUBLISHED_FOLDER_REVIEW=PASS version={version} build={build}')


if __name__=='__main__':
    main()
