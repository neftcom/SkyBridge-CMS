#!/usr/bin/env python3
"""Build a separate verified compact candidate with every runtime file retained.
No code from the candidate is executed; not an installation or a signed release.
"""
import argparse
import base64
import hashlib
import gzip
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import sys
import zipfile

ROOT = Path(__file__).resolve().parents[2]
PACKAGE = runpy.run_path(str(ROOT/'system/cli/package-site.py'))
MANIFEST = PACKAGE['MANIFEST']


def sha256(data):
    return hashlib.sha256(data).hexdigest()


def record(path, data):
    return {'path':path,'bytes':len(data),'git_blob_sha1':hashlib.sha1(f'blob {len(data)}\0'.encode('ascii')+data).hexdigest()}


def build(destination, development=False):
    # Only a clean source tree verified by the ordinary source inventory.
    PACKAGE['verify_tree'](ROOT)
    raw=(ROOT/MANIFEST).read_bytes(); manifest=json.loads(raw)
    expected=PACKAGE['manifest_records'](raw)
    runtime=PACKAGE['install_records'](expected,enforce_budget=False)
    plan=json.loads(subprocess.check_output(['php','-d','error_reporting=-1',str(ROOT/'docs/tools/production-size.php'),str(ROOT),'--emit']))
    changes={p:base64.b64decode(v,validate=True) for p,v in (plan['changes'] or {}).items()}
    if not changes.keys()<=runtime.keys() or any(Path(p).suffix not in ('.php','.dat') or p.startswith(('data/','templates/base-minimal/','templates/components/')) or len(v)>=runtime[p][0] for p,v in changes.items()):
        raise ValueError('Compaction plan changed protected paths or enlarged files')
    if sum(runtime[p][0]-len(v) for p,v in changes.items())!=plan['conservative_saving']:
        raise ValueError('Compaction plan size mismatch')
    packed={}
    for path in runtime:
        if PACKAGE['locale_packable'](path):
            value=(ROOT/path).read_bytes()
            encoded=gzip.compress(value,compresslevel=9,mtime=0)
            if len(encoded)<len(value):
                if gzip.decompress(encoded)!=value: raise ValueError('Locale compression mismatch')
                packed[path]=encoded
    saved=sum(runtime[p][0]-len(v) for p,v in packed.items())
    if not development and plan['candidate_bytes']-saved>PACKAGE['INSTALL_LIMIT']:
        raise ValueError('Compacted runtime still exceeds the installation budget')
    target=Path(destination).absolute()
    if target.parent.resolve(strict=True)!=target.parent or target.is_relative_to(ROOT):
        raise ValueError('Candidate must be outside source tree in a canonical directory')
    target.mkdir(mode=0o700)
    try:
        candidate=target/'candidate';candidate.mkdir(mode=0o700)
        records=[];hashes={}
        for path in sorted(expected):
            value=changes.get(path)
            if value is None: value=packed.get(path)
            if value is None: value=(ROOT/path).read_bytes()
            name=path+'.gz' if path in packed else path
            out=candidate/name;out.parent.mkdir(parents=True,exist_ok=True);out.write_bytes(value)
            records.append(record(name,value))
            if path in runtime: hashes[name]=sha256(value)
        if changes:
            subprocess.run(['php','-n','-l',*(str(candidate/p) for p in changes)],capture_output=True,check=True)
        manifest['files']=records;manifest['release']='production-candidate';manifest['derived_from_manifest_sha256']=sha256(raw)
        actual=(json.dumps(manifest,ensure_ascii=False,indent=2)+'\n').encode('utf-8');(candidate/MANIFEST).write_bytes(actual)
        PACKAGE['verify_tree'](candidate)
        derived=PACKAGE['manifest_records'](actual)
        selected=PACKAGE['install_records'](derived,enforce_budget=not development)
        if (set(PACKAGE['logical_inventory'](derived))!=set(PACKAGE['logical_inventory'](expected)) or
                set(PACKAGE['logical_inventory'](selected))!=set(PACKAGE['logical_inventory'](runtime))):
            raise ValueError('Logical source or installation inventory changed')
        for path in packed:
            if gzip.decompress((candidate/(path+'.gz')).read_bytes())!=(ROOT/path).read_bytes():
                raise ValueError('Packed catalog differs from source')
        # Reproducible ZIP: file order, mode and timestamp fixed; ordinary
        # package verifier checks every emitted byte and both size ceilings.
        source=target/'source.zip';install=target/'install.zip'
        with zipfile.ZipFile(source,'w',compression=zipfile.ZIP_DEFLATED) as z:
            for path in sorted([*derived,MANIFEST]):
                info=zipfile.ZipInfo(path);info.create_system=3;info.external_attr=0o100644<<16;info.compress_type=zipfile.ZIP_DEFLATED
                z.writestr(info,(candidate/path).read_bytes())
        with zipfile.ZipFile(install,'w',compression=zipfile.ZIP_DEFLATED) as z:
            verified,_=PACKAGE['verified_zip'](source,z,install=True,enforce_budget=not development)
        count,size=PACKAGE['verify_install'](install,verified,enforce_budget=not development)
        with zipfile.ZipFile(install) as z:
            if any(sha256(z.read(p))!=digest for p,digest in hashes.items()): raise ValueError('Installation SHA-256 mismatch')
        PACKAGE['verify_tree'](ROOT)
        receipt={'status':'CANDIDATE_NOT_A_RELEASE','base_code_commit':manifest.get('base_code_commit'),
                 'source_manifest_sha256':sha256(raw),'candidate_manifest_sha256':sha256(actual),
                 'installation_files':count,'runtime_bytes':size,'zip_bytes':install.stat().st_size,
                 'source_zip_sha256':sha256(source.read_bytes()),'install_zip_sha256':sha256(install.read_bytes()),
                 'saved_bytes':sum(runtime[p][0]-len(v) for p,v in changes.items())+saved,'compacted_files':len(changes),
                 'packed_catalogs':{p:sha256(gzip.decompress((candidate/p).read_bytes())) for p in selected if p.endswith('.gz') and PACKAGE['locale_packable'](p[:-3])},'catalog_saved_bytes':saved,
                 'budget_bytes':PACKAGE['INSTALL_LIMIT'],'budget_pass':size<=PACKAGE['INSTALL_LIMIT'] and install.stat().st_size<=PACKAGE['INSTALL_LIMIT'],
                 'install_sha256':hashes}
        (target/'receipt.json').write_text(json.dumps(receipt,indent=2)+'\n',encoding='utf-8')
        return {k:v for k,v in receipt.items() if k!='install_sha256'}
    except BaseException:
        shutil.rmtree(target)
        raise


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('destination',help='New private directory outside the clean source tree')
    parser.add_argument('--development',action='store_true',help='Permit an oversized candidate for tests, never a release')
    args=parser.parse_args()
    try:
        print(json.dumps(build(args.destination,args.development),indent=2))
    except (OSError,ValueError,TypeError,subprocess.CalledProcessError) as error:
        print('Rejected:',str(error),file=sys.stderr);sys.exit(1)
