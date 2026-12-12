#!/usr/bin/env python3
"""Signed native core input admission and native plan boundaries."""
from copy import deepcopy
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import stat
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
N=runpy.run_path(str(ROOT/'system/cli/update-agent-package-native.py'))
S,M,P,C=N['S'],N['M'],N['P'],N['C']
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
pack,receipt=F['pack'],F['receipt']
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,TypeError,KeyError):
        n+=1
    else: raise AssertionError('Invalid native input or plan accepted')


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)


def schema(version,steps):
    return M['canonical']({'format':1,'base':69,'target':version,'steps':steps,'objects':{}})


def native(steps):
    return {'format':N['FORMAT'],'steps':steps}


def cli_plan(source,target,core,modules=None,blocks=None):
    return {'from':source,'target':target,'core':core or [],'modules':modules or [],
            'core_blocks':blocks or {'fixture':[]},'changed':bool(core),'id':'e'*64}


sql70=b'CREATE TABLE core_fixture(id INTEGER);'
sql71=b'CREATE INDEX core_fixture_idx ON core_fixture(id);'
h70,h71=M['sha'](sql70),M['sha'](sql71)
schema_path='system/core/schema-contract.json'
old_files=dict(F['OLD_FILES'],**{schema_path:schema(69,{})})
old=receipt('0.2a.3-dev',20261209023,old_files,69)
new_files=dict(F['NEW_FILES'],**{schema_path:schema(69,{})})
migration_files=dict(new_files,**{'system/core/db.php':b'<?php const CMS_DB_SCHEMA=70;',
                                   schema_path:schema(70,{'70':h70})})
mid_files=dict(migration_files,VERSION=b'0.2a.3-dev\n20261209025\n')
mid=receipt('0.2a.3-dev',20261209025,mid_files,70)
last_files=dict(new_files,**{'system/core/db.php':b'<?php const CMS_DB_SCHEMA=71;',
                              schema_path:schema(71,{'70':h70,'71':h71})})
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-native-input-') as name:
    top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    for path,raw in old_files.items(): put(site,path,raw)
    put(site,'data/private/core/site.sqlite3',b'Live database must never be opened')
    put(site,'modules/fixture/module.json',b'Independent module')
    before=files(site)
    key=top/'release.key';pub=top/'release.pub'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    key.chmod(0o600)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl)
    def sign(raw):
        msg=top/'message';sig=top/'signature';msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    def stage(pair,site=site):
        raw,archive=pair
        p,result=S['prepare'](raw,sign(raw),der,openssl,root,site,
                              open_stream=lambda url:io.BytesIO(archive))
        ck(result['state']=='STAGED_NOT_INSTALLED')
        return p
    def prepare(p,installed=old,backend='sqlite',site=site):
        return N['prepare_native_core'](root,p.name,site,role,installed,backend,der,openssl)
    def bad(pair):
        p=stage(pair);prior=set(root.iterdir())
        reject(lambda:prepare(p))
        ck(set(root.iterdir())==prior and files(site)==before)
    def migration(**kw):
        args={'effect':'migration','backend':'sqlite',
              'native_plan':native({'70':h70}),'migrations':{'database/migrations/000070.sql':sql70}}
        args.update(kw)
        return pack('core-full','core',migration_files,[(old,old_files)],
                    '0.2a.3-dev',20261210001,70,**args)
    patch=pack('core-cumulative','core',new_files,[(old,old_files)],
               '0.2a.3-dev',20261210001,69)
    p=stage(patch);work,empty=prepare(p)
    ck(empty['core_steps']=={} and empty['effect']=='files-only' and not (work/'update').exists())
    ck(empty['state']=='NATIVE_INPUTS_PREPARED_NOT_REHEARSED' and
       not empty['apply_authorized'] and empty['native_rehearsal_required'])
    ck(json.loads((work/'native-inputs.json').read_bytes())==empty)
    ck(N['compare_native_plans'](empty,cli_plan(69,69,{}),cli_plan(69,69,{}))=='e'*64)
    dw,de=F['dispatch'](root,p,site,role,old,'sqlite',{},[],der,openssl)
    ck(de['family']=='core-cumulative' and de['id']=='core' and de['native']['core_steps']=={})
    # Dispatch's cheap signed selection must not bypass full verification
    # by the native handler, even if the damaged item is not used by it.
    for member in ('package.zip','manifest.json','stage.json','tree/payload/index.php'):
        item=p/member;original=item.read_bytes();item.write_bytes(b'X'+original[1:])
        prior=set(root.iterdir())
        try:
            reject(lambda:F['dispatch'](root,p,site,role,old,'sqlite',{},[],der,openssl))
            ck(set(root.iterdir())==prior and files(site)==before)
        finally: item.write_bytes(original)
    prior=set(root.iterdir())
    reject(lambda:F['dispatch'](root,p,site,role,old,'sqlite',{},[],der,openssl,expected='0'*64))
    reject(lambda:F['dispatch'](root,p,site,role,old,'postgresql',{},[],der,openssl))
    ck(set(root.iterdir())==prior and files(site)==before)
    reject(lambda:prepare(p,backend='postgresql'))
    p=stage(migration());work,e=prepare(p)
    dw,de=F['dispatch'](root,p,site,role,old,'sqlite',{},[],der,openssl)
    ck(de['family']=='core-full' and de['database_effect']=='migration' and
       de['native']['core_steps']=={'70':h70} and (dw/'update/core/000070.sql').read_bytes()==sql70)
    ck(e['core_steps']=={'70':h70} and e['source']==old)
    ck((work/'update/core/000070.sql').read_bytes()==sql70)
    ck(json.loads((work/'update/manifest.json').read_bytes())=={'format':1,'files':{'core/000070.sql':h70}})
    ck(all(stat.S_IMODE(p.stat().st_mode)==(0o700 if p.is_dir() else 0o600) for p in work.rglob('*')))
    ck(files(site)==before)
    # Even a validly signed archive is rejected if the native chain, SQL or
    # input ownership differs from the signed target contract.
    bad(migration(native_plan={'review':'opaque fixture'}))
    bad(migration(native_plan=native({'70':'a'*64})))
    bad(migration(migrations={'database/migrations/000070.sql':b'wrong digest'}))
    bad(migration(migrations={'database/migrations/000070-other.sql':sql70}))
    bad(migration(migrations={'database/migrations/000070.sql':sql70,
                              'database/migrations/000071.sql':sql71}))
    bad(migration(migrations={}))
    bad(pack('core-full','core',new_files,[(old,old_files)],'0.2a.3-dev',20261210001,
             69,'configuration','sqlite',native_plan={'settings':{}}))
    # One full archive admits a union of signed SQL inputs, but the selected
    # source receives only the pending native steps.
    later=top/'later';later.mkdir()
    for path,raw in mid_files.items(): put(later,path,raw)
    pair=pack('core-full','core',last_files,[(old,old_files),(mid,mid_files)],
              '0.2a.3-dev',20261210001,71,'migration','sqlite',
              native_plan=native({'70':h70,'71':h71}),
              migrations={'database/migrations/000070.sql':sql70,'database/migrations/000071.sql':sql71})
    p=stage(pair,later);work,last=prepare(p,mid,site=later)
    ck(last['core_steps']=={'71':h71} and last['source']==mid)
    ck(set(files(work/'update'))=={'manifest.json','core/000071.sql'})
    ck(files(later)==mid_files and files(site)==before)
    # Existing native PHP CLI plan fields; no fixture stands in for execution.
    modules={'sitemap':{'from':1,'target':1,'storage':'none','steps':[],'objects':[]}}
    baseline=cli_plan(69,69,{},modules);candidate=cli_plan(69,70,{'70':h70},modules)
    after=cli_plan(70,70,{},modules)
    ck(N['compare_native_plans'](e,baseline,candidate,after)=='e'*64)
    for field,value in [('from',68),('target',71),('core',{'70':'a'*64}),('changed',False),
                        ('id','bad'),('modules',[]),('core_blocks',{'different':[]})]:
        broken=deepcopy(candidate);broken[field]=value
        reject(lambda:N['compare_native_plans'](e,baseline,broken,after))
    broken=deepcopy(candidate);broken['modules']['sitemap']['target']=2
    reject(lambda:N['compare_native_plans'](e,baseline,broken,after))
    broken=deepcopy(candidate);broken['modules']['sitemap']['steps']={'2':h70}
    reject(lambda:N['compare_native_plans'](e,baseline,broken,after))
    reject(lambda:N['compare_native_plans'](e,baseline,candidate,cli_plan(70,71,{'71':h71},modules)))
    reject(lambda:N['compare_native_plans'](empty,cli_plan(69,69,{}),cli_plan(69,70,{'70':h70})))
    reject(lambda:N['schema_chain']({'format':1,'base':69,'target':2147483647,'steps':{},'objects':{}},
                                    2147483647,[69]))
    ck(files(site)==before)
print(f'PASS: {n} signed native migration input, selected source, private staging and native plan boundary checks.')
