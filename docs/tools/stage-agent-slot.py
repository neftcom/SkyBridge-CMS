#!/usr/bin/env python3
"""Verify and stage a separately signed protocol-2 agent slot.

Use the current independently enrolled host trust and a reviewed bundle
record digest. No downloaded Python/PHP is imported or executed. Only a
new root-owned private destination can be created; no existing slot,
configuration, service, trust state, baseline or site is modified.
"""
import argparse
import io
import os
from pathlib import Path
import runpy
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[2]
G=runpy.run_path(str(Path(__file__).with_name('prepare-package-publication.py')))
B,S,M,P,C,need=[G[k] for k in ('B','S','M','P','C','need')]
V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-privileged.py'))
T=V['T']
MAX_MEMBER=2*2**20
MAX_ARCHIVE=16*2**20


def verify(package,bundle_pin,trust,openssl):
    package=Path(package)
    need(package.is_absolute() and package.resolve(strict=True)==package and package.is_dir() and
         P['digest'](bundle_pin),'Canonical reviewed slot package required')
    raw=G['reviewed_file'](package/'bundle.json',2**20)
    need(M['sha'](raw)==bundle_pin,'Slot bundle record differs from independent review')
    bundle=C['decode'](raw)
    P['shape'](bundle,('build','sha256','files'),'Invalid slot bundle receipt')
    P['build'](bundle['build'])
    need(P['digest'](bundle['sha256']) and type(bundle['files']) is dict and
         set(bundle['files'])=={'system/cli/'+name for name in V['FILES']} and
         all(P['digest'](h) for h in bundle['files'].values()),'Incomplete exact slot inventory')
    manifest=G['reviewed_file'](package/'manifest.json',2**20)
    signature=G['reviewed_file'](package/'manifest.sig',64)
    need(len(signature)==64,'Invalid agent signature length')
    admitted=V['verify_upgrade'](manifest,signature,trust,openssl,
        {'build':bundle['build'],'sha256':bundle['sha256']},bundle['files'])
    archive=G['reviewed_file'](package/'slot.zip',MAX_ARCHIVE)
    need(M['sha'](archive)==bundle['sha256'],'Signed slot archive digest differs')
    limits=dict(S['DEFAULT_BUDGET'],archive_bytes=MAX_ARCHIVE,expanded_bytes=MAX_ARCHIVE,
                members=len(V['FILES']))
    members={}
    with zipfile.ZipFile(io.BytesIO(archive)) as z:
        files,_=S['zip_inventory'](z,limits)
        need(set(files)==set(V['FILES']),'Unexpected signed slot archive member')
        for name in V['FILES']:
            data=S['read_member'](z,files[name],MAX_MEMBER)
            need(bool(data) and M['sha'](data)==admitted['files'][name],'Signed slot member differs')
            members[name]=data
    return {'bundle':bundle,'bundle_raw':raw,'manifest':manifest,'signature':signature,
            'members':members,'trust_generation':admitted['generation']}


def stage(package,bundle_pin,state,site,output,*,openssl='/usr/bin/openssl'):
    need(os.geteuid()==0,'Only the host owner may stage protected slots')
    package,state,site,output=map(Path,(package,state,site,output))
    for directory in (state,site,output.parent):
        need(directory.is_absolute() and directory.resolve(strict=True)==directory and directory.is_dir(),
             'Canonical host directory required')
    C['trusted_root'](state,True,True)
    C['trusted_root'](output.parent,True)
    tool=Path(openssl).resolve(strict=True)
    need(C['trusted_root'](tool).st_mode&0o111,'Protected OpenSSL executable required')
    for directory in (site,state,ROOT,package):
        need(B['separate'](directory,output),'Protected slot destination overlaps host or input')
    need(B['separate'](site,package) and B['separate'](state,package) and
         not output.exists() and not output.is_symlink(),'New external protected slot destination required')
    trust=T['load'](state)
    checked=verify(package,bundle_pin,trust,str(tool))
    with tempfile.TemporaryDirectory(prefix='.cms-slot-intake-',dir=output.parent) as tmp:
        out=Path(tmp)/'result';out.mkdir(mode=0o700)
        slot=out/'slot';slot.mkdir(mode=0o755)
        for name,data in checked['members'].items():
            S['write_private'](slot/name,data)
            (slot/name).chmod(0o644)
        for name,key in (('bundle.json','bundle_raw'),('manifest.json','manifest'),('manifest.sig','signature')):
            S['write_private'](out/name,checked[key])
        bundle=checked['bundle']
        proof=V['authorize_slot'](checked['manifest'],checked['signature'],trust,str(tool),
            {'build':bundle['build'],'sha256':bundle['sha256']},bundle['files'],slot)
        need(T['load'](state)==trust,'Enrolled trust changed during slot staging')
        result={'format':1,'state':'PROTECTED_SLOT_STAGED_NOT_ENROLLED','slot':str(output/'slot'),
                'manifest':str(output/'manifest.json'),'signature':str(output/'manifest.sig'),
                'bundle':bundle,'bundle_record_sha256':bundle_pin,'verification':proof,
                'host_qualification_required':True,'apply_authorized':False}
        S['write_private'](out/'intake-receipt.json',M['canonical'](result))
        S['fsync_dir'](slot);S['fsync_dir'](out)
        need(not output.exists() and not output.is_symlink(),'Slot destination already exists')
        out.rename(output);S['fsync_dir'](output.parent)
    return result


if __name__=='__main__':
    os.umask(0o077)
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--package',type=Path,required=True);p.add_argument('--bundle-sha256',required=True)
    p.add_argument('--state',type=Path,required=True);p.add_argument('--site',type=Path,required=True)
    p.add_argument('--output',type=Path,required=True);p.add_argument('--openssl',default='/usr/bin/openssl')
    args=p.parse_args()
    result=stage(args.package,args.bundle_sha256,args.state,args.site,args.output,openssl=args.openssl)
    import json
    print(json.dumps(result,ensure_ascii=False,indent=2))
