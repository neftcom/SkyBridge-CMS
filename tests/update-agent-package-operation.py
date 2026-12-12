#!/usr/bin/env python3
"""Signed catalogue, shared lock, durable operation and interruption tests."""
import fcntl
import io
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
A=runpy.run_path(str(ROOT/'system/cli/update-agent-package-operation.py'))
K,S,M,P,C,E,T=[A[n] for n in ('K','S','M','P','C','E','T')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn,errors=(ValueError,OSError,RuntimeError)):
    global n
    try: fn()
    except errors: n+=1
    else: raise AssertionError('Invalid operation accepted')


class Interrupted(BaseException):
    pass


def fail():
    raise Interrupted()


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-preparation-operation-') as name:
    top=Path(name);state=top/'state';state.mkdir(mode=0o700);site=top/'site';site.mkdir()
    schema='system/core/schema-contract.json'
    contract=M['canonical']({'format':1,'base':69,'target':69,'steps':{},'objects':{}})
    old_files=dict(F['OLD_FILES'],**{schema:contract})
    old=F['receipt']('0.2a.3-dev',20261209023,old_files,69)
    for p,b in old_files.items():
        dest=site/p;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(b)
    db=site/'data/private/core/site.sqlite3';db.parent.mkdir(parents=True);db.write_bytes(b'untouched')
    before=files(site)
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    profile={'site':str(site),'state':str(state),'roles':{'code':role}}
    op=A['Preparation'](profile);tx=T['Transaction'](profile,None)
    key=top/'release.key';pub=top/'release.pub'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl)
    def sign(raw):
        msg=top/'message';sig=top/'signature';msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    def pair(build):
        new=dict(F['NEW_FILES'],**{schema:contract,'VERSION':f'0.2a.3-dev\n{build}\n'.encode()})
        return F['pack']('core-cumulative','core',new,[(old,old_files)],'0.2a.3-dev',build,69)
    low=pair(20261210001);high=pair(20261210002)
    def catalog(generation,pairs):
        raw=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
            'offers':[{'record':p[0].hex(),'signature':sign(p[0]).hex()} for p in pairs]})
        return raw,sign(raw)
    one=catalog(1,[low]);two=catalog(2,[low,high])
    calls=[]
    def stream(url):
        calls.append(url);return io.BytesIO(high[1])
    def prepare(cat=two,chosen=high,backend='sqlite',source=old,download=stream):
        return op.prepare(*cat,der,openssl,source,backend,{},[],'core-cumulative','core',
                          M['sha'](chosen[0]),open_stream=download)
    ck(op.status() is None and op.recover() is None)
    reject(lambda:prepare((two[0],b'x'*64)))
    ck(not calls and not (state/A['CATALOG']).exists())
    reject(lambda:prepare(chosen=low))
    ck(not calls and op.status() is None)
    ck(op.read(state,A['CATALOG'])=={'generation':2,'sha256':M['sha'](two[0])})
    reject(lambda:prepare(one,low))
    reject(lambda:prepare(catalog(2,[low]),low))
    reject(lambda:prepare(backend='postgresql'))
    reject(lambda:prepare(source=dict(old,build=20261209024)))
    ck(not calls)
    j,e=prepare()
    ck(j['phase']=='prepared' and j['apply_authorized'] is False and j['target']['build']==20261210002)
    ck(j['evidence_sha256']==M['sha'](M['canonical'](e)) and j['stage']==e['package_operation'])
    ck(j['work']==e['operation'] and (state/j['work']/'native-inputs.json').is_file())
    ck(op.status(j['id'])==j and op.status() is None and files(site)==before)
    ck((state/A['HISTORY']/(j['id']+'.json')).stat().st_mode&0o777==0o600)
    reject(lambda:op.status('../etc/passwd'))
    ck(op.status('f'*32) is None)
    with tx.lock():
        reject(lambda:prepare())
    E['atomic'](state/T['PENDING'],{'fixture':True})
    reject(lambda:prepare());reject(op.recover)
    E['remove'](state/T['PENDING'])
    # Hard interruption leaves active intent; no second operation or core
    # transaction can start until protected recovery has recorded the outcome.
    reject(lambda:prepare(download=lambda url:fail()),(Interrupted,))
    active=op.status()
    ck(active['phase']=='downloading' and active['stage'] is None)
    reject(lambda:prepare())
    def lock():
        with tx.lock(): pass
    reject(lock)
    interrupted=op.recover()
    ck(interrupted['phase']=='interrupted' and op.status(interrupted['id'])==interrupted)
    ck(op.recover() is None and op.status() is None and files(site)==before)
    # A staged archive remains after interruption during native preparation.
    dispatcher=A['D'];original=dispatcher['prepare']
    dispatcher['prepare']=lambda *args,**kwargs:fail()
    try: reject(prepare,(Interrupted,))
    finally: dispatcher['prepare']=original
    active=op.status();stage=state/active['stage']
    ck(active['phase']=='preparing' and (stage/'stage.json').is_file())
    interrupted=op.recover()
    ck(interrupted['phase']=='interrupted' and stage.is_dir() and files(site)==before)
    # Reuse the exact verified stage without a second network read or
    # extraction. The new operation still obtains its own native evidence.
    before_calls=len(calls)
    retried,ev=prepare(download=lambda url:fail())
    ck(retried['phase']=='prepared' and retried['id']!=interrupted['id'] and
       retried['stage']==stage.name and retried['work']!=j['work'] and len(calls)==before_calls)
    ck(ev['package_operation']==stage.name and not (state/A['RETRY']).exists())
    # Corrupted retained archive is not used: a new signed download and
    # stage are required. The interrupted history is not deleted or changed.
    dispatcher['prepare']=lambda *args,**kwargs:fail()
    try: reject(prepare,(Interrupted,))
    finally: dispatcher['prepare']=original
    damaged=op.recover();bad_stage=state/damaged['stage'];z=bad_stage/'package.zip'
    data=z.read_bytes();z.write_bytes(b'X'+data[1:])
    before_calls=len(calls);fresh,_=prepare()
    ck(len(calls)==before_calls+1 and fresh['stage']!=damaged['stage'] and fresh['phase']=='prepared')
    ck(op.status(damaged['id'])==damaged and z.read_bytes()!=data and files(site)==before)
    # A regular archive failure is archived rather than reported as success.
    reject(lambda:prepare(download=lambda url:io.BytesIO(b'corrupt')))
    ck(op.status() is None)
    history=state/A['HISTORY']
    records=[op.status(p.stem) for p in history.glob('*.json')]
    ck(len(records)==7 and sorted(x['phase'] for x in records)==['failed','interrupted','interrupted','interrupted','prepared','prepared','prepared'])
    failed=next(x for x in records if x['phase']=='failed')
    ck(failed['reason']=='preparation_failed' and failed['work'] is None)
    # Replay of a terminal publication after a process interruption is idempotent.
    E['atomic'](state/A['ACTIVE'],j)
    ck(op.recover()==j and op.status(j['id'])==j and op.status() is None)
    E['atomic'](state/A['ACTIVE'],dict(j,reason='tampered'))
    reject(op.recover);reject(lock)
    E['remove'](state/A['ACTIVE'])
    # Corrupted state must not reset the catalogue high-water mark.
    receipt=state/A['CATALOG'];saved=receipt.read_bytes();receipt.unlink()
    receipt.symlink_to(pub);reject(prepare);receipt.unlink();receipt.write_bytes(saved);receipt.chmod(0o600)
    ck(op.status(j['id'])==j and files(site)==before)
print(f'PASS: {n} signed catalogue selection, replay protection, shared lock, durable history, interruption and no-live-write assertions.')
