#!/usr/bin/env python3
"""Root-only initial pinned transition; never an unsigned HTTP update."""
import copy
import hashlib
import io
import json
import os
from pathlib import Path
import runpy
import tempfile
import zipfile
import sys

ROOT=Path(__file__).resolve().parents[1]
A=runpy.run_path(str(ROOT/'system/cli/update-agent.py'));E=A['E'];C=A['C'];T=A['T']
n=0

def ck(ok,label='bootstrap assertion'):
    global n
    assert ok,label
    n+=1

def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,zipfile.BadZipFile): n+=1
    else: raise AssertionError('Invalid bootstrap accepted')

def sha(raw): return hashlib.sha256(raw).hexdigest()

def pack(files):
    out=io.BytesIO()
    with zipfile.ZipFile(out,'w',zipfile.ZIP_DEFLATED) as z:
        for k,v in files.items(): z.writestr(k,v)
    return out.getvalue()

def bundle(path,build,agent=False,change=False):
    version=f'0.1b.{build}-dev'
    build=2026120100+build
    files={'VERSION':f'{version}\n{build}\n'.encode(),
           'system/core/db.php':b'<?php const CMS_DB_SCHEMA=40;', 'system/cli/database-update.php':b'<?php',
           'index.php':f'build {build}'.encode(),'.htaccess':b'# .cms-update-fence',
           'data/layout.json':b'{}','data/.htaccess':b'Require all denied'}
    if agent:
        files['system/update-agent.php']=b'<?php'
        for name in (*T['AGENT_FILES'],'update-agent-supervisor.py'):
            files['system/cli/'+name]=(ROOT/'system/cli'/name).read_bytes()
        if change: files['system/cli/update-agent.py']+=b'\n# changed'
    payload=pack(files);meta={'base':40,'target':40,'version':version,'zip':sha(payload),
        'files':{k:sha(v) for k,v in files.items()},'prior':{}}
    outer={'release.json':json.dumps(meta).encode(),'release.zip':payload,'.htaccess':b'fixture',
           'folder.php':b'fixture','index.php':b'fixture','template.php':b'fixture'}
    path.write_bytes(pack(outer));return E['digest'](path),outer

p={'format':C['PROFILE'],'site':'/srv/site','state':'/srv/state','php_cli':'/usr/bin/php',
   'openssl_cli':'/usr/bin/openssl','public_key':'/etc/cms/key.pub','service':{'manager':'systemd','unit':'php.service'},
   'roles':{'code':{'uid':0,'gid':0},'data':{'uid':82,'gid':82},'database':{'uid':82,'gid':82},'web':{'uid':82,'gid':82}}}
req={'operation':'bootstrap','build':2026120103,'sha256':'a'*64,'installer_sha256':None}
raw=json.dumps(req).encode();ck(C['request'](raw,0,p,operator=True)==req)
reject(lambda:C['request'](raw,82,p));reject(lambda:C['request'](raw,82,p,operator=True));reject(lambda:C['request'](raw,0,p))
for bad in ({**req,'path':'/etc'},{**req,'installer_sha256':'invalid'},{**req,'build':True}):
    reject(lambda:C['request'](json.dumps(bad).encode(),0,p,operator=True))
# Exercise the exact inventory acceptance without allowing arbitrary existing files.
with tempfile.TemporaryDirectory() as name:
    t=Path(name);site=t/'site';site.mkdir();(site/'install').mkdir();role={'uid':os.geteuid(),'gid':os.getegid()}
    records=[]
    for i in (1,2,3):
        z=t/f'{i}.zip';h,outer=bundle(z,i);work=t/f'work-{i}';work.mkdir();records.append(E['verified_bundle'](z,h,work))
        if i==2:
            for k,v in outer.items(): (site/'install'/k).write_bytes(v)
    old,prior,target=records
    reject(lambda:E['installed_folder'](site,old,target,role))
    ck(E['installed_folder'](site,old,target,role,prior))
    (site/'install/template.php').write_bytes(b'tampered')
    reject(lambda:E['installed_folder'](site,old,target,role,prior))
if '--root-fixture' in sys.argv[1:]:
    if os.geteuid()!=0: raise SystemExit('BLOCKED: root bootstrap fixture requires a disposable root environment')
    with tempfile.TemporaryDirectory(dir='/srv',prefix='cms-bootstrap-') as name:
        t=Path(name);state=t/'state';state.mkdir(mode=0o700);p['state']=str(state);p['site']=str(t/'site')
        p['public_key']=str(t/'release.pub')
        agent=t/'agent';agent.mkdir(mode=0o700)
        for item in (*T['AGENT_FILES'],'update-agent-supervisor.py'): (agent/item).write_bytes((ROOT/'system/cli'/item).read_bytes())
        supervisor=agent/'update-agent-supervisor.py';oldzip=t/'old.zip';oldsha,_=bundle(oldzip,1);work=t/'old-work';work.mkdir()
        old=E['verified_bundle'](oldzip,oldsha,work);E['atomic'](state/'baseline.json',old)
        active={'slot':'initial','build':2026120101,'files':{k:E['digest'](agent/k) for k in T['AGENT_FILES']}};E['atomic'](state/'agent-active.json',active)
        target=t/'target.zip';targetsha,_=bundle(target,3,True);stale=t/'stale.zip';stalesha,_=bundle(stale,2)
        reject(lambda:A['stage_bootstrap'](state,target,'b'*64))
        dest=A['stage_bootstrap'](state,target,targetsha);ck(E['digest'](dest)==targetsha);ck(A['stage_bootstrap'](state,target,targetsha)==dest)
        A['stage_bootstrap'](state,stale,stalesha)
        req={'operation':'bootstrap','build':2026120103,'sha256':targetsha,'installer_sha256':stalesha}
        review=lambda x=req:A['bootstrap_review'](p,x,agent,supervisor)
        z,meta,prior=review();ck(z==dest and meta['build']==2026120103 and prior['build']==2026120102)
        ck(review({**req,'installer_sha256':None})[2] is None)
        reject(lambda:review({**req,'build':2026120104}));reject(lambda:review({**req,'sha256':'f'*64}))
        changed=t/'changed.zip';changedsha,_=bundle(changed,3,True,True);A['stage_bootstrap'](state,changed,changedsha)
        reject(lambda:review({**req,'sha256':changedsha}))
        supervisor.write_bytes(b'changed');reject(review);supervisor.write_bytes((ROOT/'system/cli'/supervisor.name).read_bytes())
        E['atomic'](state/'baseline.json',{**old,'files':{**old['files'],'system/update-agent.php':'a'*64}});reject(review)
        E['atomic'](state/'baseline.json',old);E['atomic'](state/'agent-active.json',{**active,'slot':'build-2-aaaaaaaaaaaaaaaa'});reject(review)
        E['atomic'](state/'agent-active.json',active);dest.write_bytes(b'corrupt');reject(review)
print(f'PASS: {n} initial pinned bootstrap, operator-only request, immutable privileged code and intermediate installer assertions.')
