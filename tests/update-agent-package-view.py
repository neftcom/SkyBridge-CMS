#!/usr/bin/env python3
"""Read-only signed catalogue and history projection, pagination, fail closed."""
import io
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-view.py'))
T,K,S,M,P,E,O=[V[n] for n in ('T','K','S','M','P','E','O')]
C=P['C']
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,KeyError,TypeError):
        n+=1
    else: raise AssertionError('Invalid overview accepted')


openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-update-overview-') as name:
    top=Path(name);state=top/'state';state.mkdir(mode=0o700);site=top/'site';site.mkdir()
    schema='system/core/schema-contract.json'
    contract=M['canonical']({'format':1,'base':69,'target':69,'steps':{},'objects':{}})
    old_files=dict(F['OLD_FILES'],**{schema:contract})
    old=F['receipt']('0.2a.3-dev',20261209023,old_files,69)
    for p,b in old_files.items():
        dest=site/p;dest.parent.mkdir(parents=True,exist_ok=True);dest.write_bytes(b)
    db=site/'data/private/core/site.sqlite3';db.parent.mkdir(parents=True);db.write_bytes(b'untouched')
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    profile={'site':str(site),'state':str(state),'roles':{'code':role}}
    prep=O['Preparation'](profile)
    key=top/'release.key';pub=top/'release.pub';msg=top/'message';sig=top/'signature'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl)
    def sign(raw):
        msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    def pair(build):
        new=dict(F['NEW_FILES'],**{schema:contract,'VERSION':f'0.2a.3-dev\n{build}\n'.encode()})
        return F['pack']('core-cumulative','core',new,[(old,old_files)],'0.2a.3-dev',build,69)
    low=pair(20261210001);high=pair(20261210002)
    def catalog(generation,offers):
        raw=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
            'offers':[{'record':p[0].hex(),'signature':sign(p[0]).hex()} for p in offers]})
        return raw,sign(raw)
    templates=[F['pack']('template','fixture-'+str(i),{'templates/fixture-'+str(i)+'/template.json':b'{}'},
                          [(None,{})],'1.0.0',20261210001) for i in range(30)]
    cat=catalog(2,[low,high,*templates])
    def view(pair=cat,backend='sqlite',**kw):
        return V['overview'](profile,old,backend,{},*pair,der,openssl,**kw)
    result=view();rows=result['catalogue']['rows']
    ck(result['state']=='ready' and result['apply_authorized'] is False and result['catalogue_generation']==2)
    ck(len(rows)==25 and result['catalogue']['more'] and not result['history']['rows'])
    ck(rows[0]['family']=='core-cumulative' and rows[0]['target']['build']==20261210002)
    ck(set(rows[0]['target'])=={'version','build','schema'})
    second=view(catalogue_page=2)
    ck(len(second['catalogue']['rows'])==6 and not second['catalogue']['more'])
    ck(not (state/O['CATALOG']).exists())
    ck(view((None,None))['catalogue_generation'] is None)
    ck(view(backend='postgresql')['catalogue']['rows'][0]['backend']=='postgresql')
    reject(lambda:view((cat[0],b'x'*64)))
    for bad in (0,-1,True,'1',2**31): reject(lambda:view(history_page=bad))
    with prep.transaction.lock():
        busy=view()
        ck(busy['state']=='busy' and busy['catalogue_generation'] is None and not busy['history']['rows'])
    record,_=prep.prepare(*cat,der,openssl,old,'sqlite',{},[],'core-cumulative','core',M['sha'](high[0]),
                          open_stream=lambda url:io.BytesIO(high[1]))
    current=view()
    row=current['history']['rows'][0]
    ck(row['state']=='prepared' and row['operation']==record['id'] and row['source']['build']==old['build'])
    ck(set(row)=={'family','component','source','target','backend','database_effect','operation','state','created_at'})
    reject(lambda:view(catalog(1,[high])))
    reject(lambda:view(catalog(2,[high])))
    # Archive 26 independent failed preparations; paging is not retention.
    for i in range(26):
        j=dict(record,id=f'{i+1:032x}',phase='failed',work=None,evidence_sha256=None,
               reason='preparation_failed',created_ns=record['created_ns']+i+1)
        prep.validate(j)
        E['atomic'](prep.history/(j['id']+'.json'),j)
    all_before={p.name:p.read_bytes() for p in prep.history.iterdir()}
    first,second=view(),view(history_page=2)
    ck(len(first['history']['rows'])==25 and first['history']['more'])
    ck(len(second['history']['rows'])==2 and not second['history']['more'])
    ck(len({x['operation'] for x in first['history']['rows']+second['history']['rows']})==27)
    ck(second['history']['rows'][-1]['state']=='prepared')
    active=dict(record,id='f'*32,phase='downloading',stage=None,work=None,evidence_sha256=None,
                created_ns=record['created_ns']+99,reason='')
    E['atomic'](state/O['ACTIVE'],active)
    recovering=view()
    ck(recovering['state']=='recovery_required' and recovering['history']['rows'][0]['state']=='recovery_required')
    E['remove'](state/O['ACTIVE'])
    # An unfinalized application storage is not a successful installation.
    job,stage=prep.transaction.paths(record);job.mkdir(mode=0o700)
    ck(view(history_page=2)['history']['rows'][-1]['state']=='recovery_required')
    job.rmdir()
    # Corrupted private records must not leak data or fabricate success.
    path=prep.history/(record['id']+'.json')
    E['atomic'](path,dict(record,reason='tampered'))
    reject(view)
    E['atomic'](path,record)
    extra=prep.history/'unknown';extra.write_bytes(b'secret');reject(view);extra.unlink()
    ck({p.name:p.read_bytes() for p in prep.history.iterdir()}==all_before)
    ck(db.read_bytes()==b'untouched' and view()['state']=='ready')
print(f'PASS: {n} signed overview, exact compatibility, pagination, history binding, lock and fail-closed assertions.')
