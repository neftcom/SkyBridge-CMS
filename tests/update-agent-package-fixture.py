#!/usr/bin/env python3
"""Shared signed package test archive construction. No test run or live I/O."""
from copy import deepcopy
import hashlib
import io
import os
import re
from pathlib import Path
import runpy
import subprocess
import tarfile
import warnings
import zipfile

ROOT=Path(__file__).resolve().parents[1]
S=runpy.run_path(str(ROOT/'system/cli/update-agent-package-stage.py'))
M=S['M'];P=S['P'];C=P['C']

def sha(b): return hashlib.sha256(b).hexdigest()


def schema_of(core):
    versions=re.findall(rb'const CMS_DB_SCHEMA=(\d+);',core['system/core/db.php'])
    if len(versions)!=1: raise ValueError('Exact fixture core schema declaration required')
    return int(versions[0])


# Last complete schema-69 update-centre tree. Keep the actual source bytes
# for migration qualification; do not make current schema-70 code pretend
# to be schema 69 or fabricate a new production migration in a fixture.
HISTORICAL_69='c1a52d8269eb3610d7c46dbdebdc81767b442faa'


def historical_schema69(dest,K,R):
    dest=Path(dest);dest.mkdir(mode=0o755)
    git=['git','-c','safe.directory='+str(ROOT),'-C',str(ROOT)]
    names=subprocess.check_output([*git,'ls-tree','--name-only',HISTORICAL_69],text=True,timeout=30).splitlines()
    wanted=sorted(set(names)&(set(K['ROOT_FILES'])|{'system','vid','templates','modules','vendor'}))
    with subprocess.Popen([*git,'archive','--format=tar',HISTORICAL_69,*wanted],stdout=subprocess.PIPE) as proc:
        try:
            with tarfile.open(fileobj=proc.stdout,mode='r|') as archive:
                archive.extractall(dest,filter='data')
        finally: proc.stdout.close()
        if proc.wait(timeout=60)!=0: raise RuntimeError('Historical native fixture extraction failed')
    role={'uid':dest.stat().st_uid,'gid':dest.stat().st_gid}
    core={p:(dest/p).read_bytes() for p in K['core_paths'](dest,role)}
    independent={p:(dest/p).read_bytes() for p in R['independent_paths'](dest,role)}
    if schema_of(core)!=69: raise ValueError('Historical source schema differs')
    return core,independent


def actual_70_migration(core):
    if schema_of(core)!=70: raise ValueError('Current native migration fixture requires schema 70')
    sql=(ROOT/'install/update/core/000070.sql').read_bytes()
    contract=C['decode'](core['system/core/schema-contract.json'])
    if contract['base']!=69 or contract['target']!=70 or contract['steps']!={'70':sha(sql)}:
        raise ValueError('Current reviewed migration digest differs')
    return sql,contract



def rows(files):
    return [{'path':p,'bytes':len(v),'sha256':sha(v)} for p,v in sorted(files.items())]


def receipt(version,build,files,schema=None,api=1):
    return {'version':version,'build':build,'api':api,'schema':schema,
            'inventory_sha256':sha(M['canonical'](rows(files)))}


def pack(family,ident,target_files,sources,version,build,schema=None,effect='files-only',backend='any',
         native_plan=None,migrations=None,mutate=None,extra=None,remove=None,alter=None):
    target=receipt(version,build,target_files,schema)
    offer={'format':P['OFFER_FORMAT'],'family':family,'id':ident,'target':target,
           'sources':[s for s,_ in sources],
           'compatible_core':{'api_min':1,'api_max':1,'build_min':20261209001,'build_max':20261210099,
                              'schema_min':69,'schema_max':70},'requires':[],
           'database':{'effect':effect,'backend':backend,'plan_sha256':None},
           'artifact':{'file':'','bytes':1,'sha256':'0'*64,'manifest_sha256':'0'*64,'revision':'a'*40}}
    db_files=dict(migrations or {})
    plan=None
    if effect!='files-only':
        plan_raw=M['canonical']({'format':M['PLAN_FORMAT'],'family':family,'id':ident,'backend':backend,
                    'effect':effect,'target':target,'sources':offer['sources'],
                    'inputs':rows(db_files),'native_plan':native_plan or {'review':'fixture-only'}})
        plan={'path':'database/plan.json','bytes':len(plan_raw),'sha256':sha(plan_raw)}
        offer['database']['plan_sha256']=plan['sha256']
    manifest={'format':M['FORMAT'],'family':family,'id':ident,'target':target,
              'files':rows(target_files),'sources':[{'receipt':s,'files':rows(old),
                  'delete':sorted(old.keys()-target_files.keys())} for s,old in sources],
              'database':{'effect':effect,'backend':backend,'plan':plan,'inputs':rows(db_files)}}
    # Keep the signed offer independent of deliberate manifest corruption.
    manifest=deepcopy(manifest)
    if mutate: mutate(manifest)
    wire=M['canonical'](manifest)
    payload=target_files
    if family=='core-cumulative':
        old=sources[0][1]
        payload={p:v for p,v in target_files.items() if old.get(p)!=v}
    contents={'manifest.json':wire,**{'payload/'+p:v for p,v in payload.items()},**db_files}
    if plan: contents[plan['path']]=plan_raw
    if remove: del contents[remove]
    if alter: contents.update(alter)
    result=io.BytesIO()
    with zipfile.ZipFile(result,'w',compression=zipfile.ZIP_DEFLATED) as z:
        for path,data in contents.items(): z.writestr(path,data)
        with warnings.catch_warnings():
            warnings.simplefilter('ignore',UserWarning)
            for path,data in extra or []: z.writestr(path,data)
    archive=result.getvalue()
    offer['artifact'].update(bytes=len(archive),sha256=sha(archive),manifest_sha256=sha(wire))
    offer['artifact']['file']=P['artifact_path'](offer)
    return M['canonical'](offer),archive


OLD_FILES={'.htaccess':b'fixture','VERSION':b'0.2a.3-dev\n20261209023\n',
           'index.php':b'old','system/core/db.php':b'<?php const CMS_DB_SCHEMA=69;',
           'system/core/keep.php':b'keep','system/core/old.php':b'old'}
OLD=receipt('0.2a.3-dev',20261209023,OLD_FILES,69)
NEW_FILES=dict(OLD_FILES,**{'VERSION':b'0.2a.3-dev\n20261210001\n','index.php':b'new','system/core/new.php':b'added'})
del NEW_FILES['system/core/old.php']


def patch(**kwargs):
    return pack('core-cumulative','core',NEW_FILES,[(OLD,OLD_FILES)],'0.2a.3-dev',20261210001,69,**kwargs)


def template_files(**extras):
    return {'templates/base-minimal/template.json':M['canonical']({'schema':'sps.theme','version':'1.1.0',
            'setup':{'format':2,'modules':{'sitemap':{'activate':True}},'vendor_requirements':{'fixture':{}}}}),
            'templates/base-minimal/style.css':b'body{}',**extras}


def theme(**kwargs):
    return pack('template','base-minimal',template_files(),[(None,{})],'1.1.0',20261210001,**kwargs)



def dispatch(root,stage,site,role,core,backend,components,component_rows,der,openssl,expected=None):
    """Test only: simulate the digest pinned by a verified catalogue selection."""
    d=runpy.run_path(str(ROOT/'system/cli/update-agent-package-dispatch.py'))
    selected=sha((stage/'offer.json').read_bytes()) if expected is None else expected
    work,e=d['prepare'](root,stage.name,site,role,core,backend,components,component_rows,
                        der,openssl,expected_offer_sha256=selected)
    assert e['state']=='PREPARED_NOT_AUTHORIZED' and e['apply_authorized'] is False
    assert e['offer_sha256']==selected and e['operation']==work.name and e['package_operation']==stage.name
    assert e['native_review_required'] and e['catalogue_revalidation_required']
    return work,e
