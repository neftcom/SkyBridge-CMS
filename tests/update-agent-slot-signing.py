#!/usr/bin/env python3
"""Separate agent key, exact Git slot, and protected root intake contracts."""
import argparse
from copy import deepcopy
import os
from pathlib import Path
import runpy
import shutil
import stat
import subprocess
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
A=runpy.run_path(str(ROOT/'docs/tools/sign-agent-slot.py'))
I=runpy.run_path(str(ROOT/'docs/tools/stage-agent-slot.py'))
F=runpy.run_path(str(ROOT/'tests/update-package-publication-gate.py'))
V,T,Q,M,C=[A[k] for k in ('V','T','Q','M','C')]
openssl=str(Path(shutil.which('openssl')).resolve(strict=True))
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,KeyError,TypeError,subprocess.CalledProcessError,zipfile.BadZipFile):
        n+=1
    else: raise AssertionError('Invalid protected slot accepted')


def main(root_test=False):
    os.umask(0o077)
    if root_test and os.geteuid()!=0:
        raise ValueError('Root slot qualification requires a protected host owner')
    with tempfile.TemporaryDirectory(prefix='cms-slot-fixture-',dir='/run' if root_test else None) as name:
        top=Path(name);repo=top/'repo';repo.mkdir(mode=0o700)
        put=F['put'];git=F['git'];save=F['save']
        git(repo,'init','-q','-b','main')
        git(repo,'config','user.name','CMS test');git(repo,'config','user.email','fixture@example.test')
        trust={'format':T['TRUST'],'generation':4}
        for purpose in ('release','agent'):
            key=top/(purpose+'.key');pub=top/(purpose+'.pub')
            subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
            key.chmod(0o600)
            subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
            trust[purpose]=C['read_ed25519_public'](pub,openssl).hex()
        trust_raw=M['canonical'](trust);trust_path=put(top,'trust.json',trust_raw)
        trust_pin=M['sha'](trust_raw)
        put(repo,'VERSION',b'0.2a.3-dev\n20261210050\n')
        # Real protected source bytes in a disposable, exact Git tree.
        original={}
        for name in sorted(M['PRIVILEGED']):
            raw=(ROOT/'system/cli'/name).read_bytes()
            put(repo,'system/cli/'+name,raw)
            if name in V['FILES']: original[name]=raw
        source=save(repo,'Independent source fixture')
        gate,pin=F['evidence'](top,source)
        failed,failed_pin=F['evidence'](top,source,bad='failed')
        skipped,skipped_pin=F['evidence'](top,source,bad='no-browser')
        key=top/'agent.key'
        def build(out,*,at=source,e=gate,p=pin,tp=trust_pin,private=key):
            return A['build'](repo,at,e,p,trust_path,tp,private,top/out,openssl=openssl)
        reject(lambda:build('bad-trust-pin',tp='0'*64))
        reject(lambda:build('bad-gate',p='0'*64))
        reject(lambda:build('failed-gate',e=failed,p=failed_pin))
        reject(lambda:build('skipped-browser',e=skipped,p=skipped_pin))
        reject(lambda:build('release-key',private=top/'release.key'))
        key.chmod(0o644);reject(lambda:build('unsafe-key'));key.chmod(0o600)
        # Exact source, not a dirty worktree or dirty index.
        changed=repo/'system/cli/update-agent-package-daemon.py'
        changed.write_bytes(b'local uncommitted code')
        git(repo,'add',str(changed.relative_to(repo)))
        prior_index=git(repo,'write-tree');prior_status=git(repo,'status','--porcelain')
        result=build('signed')
        pkg=top/'signed';bundle_pin=result['bundle_record_sha256']
        checked=I['verify'](pkg,bundle_pin,trust,openssl)
        ck(checked['members']==original and len(original)==len(V['FILES']))
        ck('update-agent-supervisor.py' not in checked['members'])
        ck(result['state']=='SIGNED_AGENT_SLOT_NOT_ENROLLED' and not result['apply_authorized'])
        ck(result['qualification']['production_qualified'] is False)
        ck(git(repo,'write-tree')==prior_index and git(repo,'status','--porcelain')==prior_status)
        ck(F['head'](repo)==source and changed.read_bytes()==b'local uncommitted code')
        again=build('repeat')
        for name in ('slot.zip','manifest.json','manifest.sig','bundle.json'):
            ck((pkg/name).read_bytes()==(top/'repeat'/name).read_bytes())
        ck(result==again)
        reject(lambda:build('signed'))
        reject(lambda:I['verify'](pkg,'0'*64,trust,openssl))
        reject(lambda:I['verify'](pkg,bundle_pin,dict(trust,generation=5),openssl))
        swapped=dict(trust,agent=trust['release'],release=trust['agent'])
        reject(lambda:I['verify'](pkg,bundle_pin,swapped,openssl))
        for name in ('manifest.json','manifest.sig','slot.zip','bundle.json'):
            p=pkg/name;raw=p.read_bytes()
            p.write_bytes(raw+b'tamper');reject(lambda:I['verify'](pkg,bundle_pin,trust,openssl))
            p.write_bytes(raw)
        # A regular archive signed with the correct key still may not
        # introduce an unclassified executable or omit a required file.
        bad=top/'extra-member';bad.mkdir(mode=0o700)
        with zipfile.ZipFile(bad/'slot.zip','w') as z:
            for name,data in original.items(): A['B']['put_zip'](z,name,data)
            A['B']['put_zip'](z,'unclassified.py',b'fixture')
        bundle=deepcopy(checked['bundle']);bundle['sha256']=M['sha']((bad/'slot.zip').read_bytes())
        braw=M['canonical'](bundle);put(bad,'bundle.json',braw)
        manifest=C['decode'](checked['manifest']);manifest['bundle']=bundle['sha256']
        wire=M['canonical'](manifest)
        put(bad,'manifest.json',wire)
        put(bad,'manifest.sig',Q['sign'](wire,key,T['key'](trust['agent']),openssl,top))
        reject(lambda:I['verify'](bad,M['sha'](braw),trust,openssl))
        # Future new updater sources must first be added to the trusted
        # inventory, even with a matching reviewed source manifest.
        git(repo,'reset','--hard',source)
        put(repo,'system/cli/update-agent-new-unclassified.py',b'fixture')
        unclassified=save(repo,'Unclassified agent source')
        other_gate=top/'other-gate';other_gate.mkdir(mode=0o700)
        e2,p2=F['evidence'](other_gate,unclassified)
        reject(lambda:build('unclassified',at=unclassified,e=e2,p=p2))
        ck(not (top/'unclassified').exists())
        if root_test:
            state=top/'state';state.mkdir(mode=0o700)
            put(state,'trust.json',trust_raw)
            site=top/'site';site.mkdir(mode=0o755)
            put(site,'sentinel',b'unchanged')
            out=top/'protected-slot'
            def stage(dest=out):
                return I['stage'](pkg,bundle_pin,state,site,dest,openssl=openssl)
            reject(lambda:stage(site/'slot'))
            reject(lambda:stage(state/'slot'))
            proof=stage()
            ck(proof['state']=='PROTECTED_SLOT_STAGED_NOT_ENROLLED' and not proof['apply_authorized'])
            ck(stat.S_IMODE(out.stat().st_mode)==0o700 and out.stat().st_uid==0)
            ck({p.name:p.read_bytes() for p in (out/'slot').iterdir()}==original)
            ck(V['verify_slot'](out/'slot',C['decode']((out/'manifest.json').read_bytes())))
            ck((state/'trust.json').read_bytes()==trust_raw and (site/'sentinel').read_bytes()==b'unchanged')
            ck({p.name for p in state.iterdir()}=={'trust.json'} and {p.name for p in site.iterdir()}=={'sentinel'})
            reject(stage)
            put(state,'trust.json',M['canonical'](dict(trust,generation=5)))
            reject(lambda:stage(top/'wrong-generation'))
            ck(not (top/'wrong-generation').exists())
        else:
            if os.geteuid()!=0:
                reject(lambda:I['stage'](pkg,bundle_pin,top,repo,top/'unprivileged-slot',openssl=openssl))
    print(f'AGENT_SLOT_SIGNING=PASS checks={n} members={len(V["FILES"])} root_intake={root_test}',flush=True)


if __name__=='__main__':
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('--root',action='store_true')
    main(p.parse_args().root)
