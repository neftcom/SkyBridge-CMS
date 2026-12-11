#!/usr/bin/env python3
"""Offline construction/signing of a protocol-2 protected agent slot.

Read exact reviewed Git objects, never the dirty working tree. A separate
agent signing key and independently pinned current trust are mandatory.
The development gate is not a production or host admission. No push,
installation, key rotation, service control or live-site change.
"""
import argparse
import os
from pathlib import Path
import runpy
import stat
import subprocess
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[2]
G=runpy.run_path(str(Path(__file__).with_name('prepare-package-publication.py')))
Q,B,S,M,P,C,need=[G[k] for k in ('Q','B','S','M','P','C','need')]
V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-privileged.py'))
T=V['T']
MAX_MEMBER=2*2**20
MAX_ARCHIVE=16*2**20


def trust_file(path,pin):
    need(P['digest'](pin),'Independently reviewed trust digest required')
    raw=G['reviewed_file'](path,8192)
    need(M['sha'](raw)==pin,'Current trust record differs from review')
    return T['trust_record'](C['decode'](raw))


def key_identity(key,repo,der,openssl):
    p=Path(key)
    need(p.is_absolute() and p.resolve(strict=True)==p and
         B['separate'](repo,p) and B['separate'](ROOT,p),'Protected external agent key required')
    st=p.lstat()
    need(stat.S_ISREG(st.st_mode) and st.st_uid==os.geteuid() and st.st_nlink==1 and
         stat.S_IMODE(st.st_mode) in (0o400,0o600),'Invalid agent private key permissions')
    for parent in p.parents:
        s=parent.stat()
        need(stat.S_ISDIR(s.st_mode) and s.st_uid in (0,os.geteuid()) and
             (not s.st_mode&0o022 or s.st_uid==0 and s.st_mode&stat.S_ISVTX),
             'Unprotected agent key ancestor')
    public=subprocess.check_output([openssl,'pkey','-in',str(p),'-pubout','-outform','DER'],timeout=120)
    need(C['ed25519_der'](public)==der,'Agent signing key does not match enrolled agent trust')
    need(B['K']['stamp'](p.lstat())==B['K']['stamp'](st),'Agent key changed during review')
    return B['K']['stamp'](st)


def build(repo,source,evidence,receipt_pin,trust_path,trust_pin,key,output,*,openssl='/usr/bin/openssl'):
    repo=Path(repo);output=Path(output);key=Path(key)
    need(repo.is_absolute() and repo.resolve(strict=True)==repo and
         G['git'](repo,'rev-parse','--show-toplevel').decode().strip()==str(repo),
         'Canonical reviewed source repository required')
    G['commit'](repo,source)
    rows=G['inventory'](repo,source);G['manifest'](repo,source,rows)
    proof=G['qualification'](repo,source,rows,evidence,receipt_pin)
    version,number=C['release_identity'](G['blob'](repo,source,'VERSION',rows,256))
    need(B['separate'](repo,Path(trust_path)) and B['separate'](ROOT,Path(trust_path)),
         'Keep current trust outside the source checkout')
    trust=trust_file(trust_path,trust_pin);der=T['key'](trust['agent'])
    key_stamp=key_identity(key,repo,der,openssl)
    need(output.is_absolute() and output.parent.resolve(strict=True)==output.parent and
         B['separate'](repo,output) and B['separate'](ROOT,output) and
         not output.exists() and not output.is_symlink(),'New external slot output required')
    # A newly added updater source cannot silently evade the transitive
    # inventory reviewed by the independent bootstrap.
    prefix='system/cli/'
    privileged={p[len(prefix):] for p in rows if p.startswith(prefix) and
                (p[len(prefix):].startswith('update-agent') and p.endswith('.py') or
                 p==prefix+'update-agent-db.php')}
    need(privileged==M['PRIVILEGED'],'Unreviewed or missing protected source member')
    members={name:G['blob'](repo,source,prefix+name,rows,MAX_MEMBER) for name in V['FILES']}
    need(sum(map(len,members.values()))<=MAX_ARCHIVE,'Protected slot size exceeds budget')
    with tempfile.TemporaryDirectory(prefix='.cms-agent-sign-',dir=output.parent) as tmp:
        work=Path(tmp);out=work/'result';out.mkdir(mode=0o700)
        archive=out/'slot.zip'
        with archive.open('xb') as f:
            os.fchmod(f.fileno(),0o600)
            with zipfile.ZipFile(f,'w',compression=zipfile.ZIP_DEFLATED,compresslevel=9) as z:
                for name,raw in sorted(members.items()):
                    B['put_zip'](z,name,raw)
            f.flush();os.fsync(f.fileno())
        raw=G['reviewed_file'](archive,MAX_ARCHIVE)
        bundle={'build':number,'sha256':M['sha'](raw),
                'files':{prefix+name:M['sha'](data) for name,data in members.items()}}
        manifest=M['canonical']({'format':V['FORMAT'],'protocol':2,'generation':trust['generation'],
            'build':number,'bundle':bundle['sha256'],
            'files':{name:bundle['files'][prefix+name] for name in V['FILES']}})
        signature=Q['sign'](manifest,key,der,openssl,work)
        need(B['K']['stamp'](key.lstat())==key_stamp and trust_file(trust_path,trust_pin)==trust,
             'Agent key or reviewed trust changed while signing')
        V['verify_upgrade'](manifest,signature,trust,openssl,
                            {'build':number,'sha256':bundle['sha256']},bundle['files'])
        bundle_raw=M['canonical'](bundle)
        S['write_private'](out/'bundle.json',bundle_raw)
        S['write_private'](out/'manifest.json',manifest)
        S['write_private'](out/'manifest.sig',signature)
        # Reuse the independent intake's archive/manifest verification
        # before returning a signed candidate. It never imports slot code.
        intake=runpy.run_path(str(Path(__file__).with_name('stage-agent-slot.py')))
        checked=intake['verify'](out,M['sha'](bundle_raw),trust,openssl)
        need(checked['bundle']==bundle and checked['members']==members,'Signed slot readback differs')
        result={'format':1,'state':'SIGNED_AGENT_SLOT_NOT_ENROLLED','source':source,
                'version':version,'build':number,'trust_generation':trust['generation'],
                'trust_sha256':trust_pin,'bundle_sha256':bundle['sha256'],
                'bundle_record_sha256':M['sha'](bundle_raw),'manifest_sha256':M['sha'](manifest),
                'qualification':proof,'members':len(members),
                'host_qualification_required':True,'apply_authorized':False}
        S['write_private'](out/'signing-receipt.json',M['canonical'](result))
        S['fsync_dir'](out)
        need(not output.exists() and not output.is_symlink(),'Output already exists')
        out.rename(output);S['fsync_dir'](output.parent)
    return result


if __name__=='__main__':
    os.umask(0o077)
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--repository',type=Path,required=True);p.add_argument('--source',required=True)
    p.add_argument('--evidence',type=Path,required=True);p.add_argument('--receipt-sha256',required=True)
    p.add_argument('--trust',type=Path,required=True);p.add_argument('--trust-sha256',required=True)
    p.add_argument('--agent-private-key',type=Path,required=True)
    p.add_argument('--output',type=Path,required=True);p.add_argument('--openssl',default='/usr/bin/openssl')
    args=p.parse_args()
    result=build(args.repository,args.source,args.evidence,args.receipt_sha256,args.trust,args.trust_sha256,
                 args.agent_private_key,args.output,openssl=args.openssl)
    import json
    print(json.dumps(result,ensure_ascii=False,indent=2))
