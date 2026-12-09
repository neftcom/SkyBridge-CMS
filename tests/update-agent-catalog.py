#!/usr/bin/env python3
"""Signed catalogue selection and offline offer/publication contract."""
import hashlib
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
C=runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))
T=runpy.run_path(str(ROOT/'system/cli/update-agent-trust.py'))
P=runpy.run_path(str(ROOT/'docs/tools/prepare-update-offer.py'))
I=runpy.run_path(str(ROOT/'docs/tools/prepare-update-catalog.py'))
S=runpy.run_path(str(ROOT/'docs/tools/sign-update-channel.py'))
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,zipfile.BadZipFile,subprocess.CalledProcessError): n+=1
    else: raise AssertionError('Invalid update metadata accepted')


def encoded(obj):
    return json.dumps(obj,separators=(',',':')).encode()


def sha(b): return hashlib.sha256(b).hexdigest()


def folder(directory,build,schema=69,base=69,extra=None):
    version='0.2a.3-dev'
    files={'VERSION':f'{version}\n{build}\n'.encode(),
           'system/core/db.php':f'<?php const CMS_DB_SCHEMA={schema};'.encode(),
           'system/cli/database-update.php':b'<?php // fixture','index.php':f'build {build}'.encode(),
           '.htaccess':b'# .cms-update-fence','system/site-maintenance.php':b'<?php // .cms-update-fence',
           'system/update-agent-probe.php':b'<?php // fixture','modules/known/module.json':b'{}',
           'data/layout.json':b'{"schema":"sps.storage","version":2}','data/.htaccess':b'Require all denied'}
    files.update(extra or {})
    path=directory/f'SkyBridge-CMS-{version}.{build}-folder.zip'
    payload=directory/f'{build}.payload'
    with zipfile.ZipFile(payload,'w') as z:
        for name,raw in files.items(): z.writestr(name,raw)
    raw=payload.read_bytes();payload.unlink()
    meta={'base':base,'target':schema,'version':version,'zip':sha(raw),
          'files':{name:sha(content) for name,content in files.items()},'prior':{}}
    with zipfile.ZipFile(path,'w') as z:
        for name in ('.htaccess','folder.php','index.php','template.php'): z.writestr(name,b'fixture')
        z.writestr('release.json',encoded(meta));z.writestr('release.zip',raw)
    return path,sha(path.read_bytes())


with tempfile.TemporaryDirectory(prefix='cms-signed-catalog-') as name:
    top=Path(name);downloads=top/'downloads';downloads.mkdir()
    def pair(label):
        key=top/(label+'.key');pub=top/(label+'.pub')
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        key.chmod(0o600)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        return key,pub
    key,pub=pair('release');other,other_pub=pair('agent')
    trust={'format':T['TRUST'],'generation':0,'release':C['read_ed25519_public'](pub,openssl).hex(),
           'agent':C['read_ed25519_public'](other_pub,openssl).hex()}
    old,oldsha=folder(downloads,20261209023)
    patch,psha=folder(downloads,20261209024)
    db,dsha=folder(downloads,20261209025,70)
    next_patch,nsha=folder(downloads,20261209026,70)
    bad,bsha=folder(downloads,20261209027,69,extra={'modules/known/schema.sql':b'CREATE TABLE x(y);'})
    def offer(base,base_hash,target,target_hash,kind):
        return P['prepare'](base,base_hash,target,target_hash,kind,'reviewed fixture')
    reject(lambda:offer(old,oldsha,bad,bsha,'file-patch'))
    reject(lambda:offer(old,oldsha,db,dsha,'file-patch'))
    reject(lambda:offer(old,'0'*64,patch,psha,'file-patch'))
    reject(lambda:offer(patch,psha,old,oldsha,'file-patch'))
    messages=[offer(old,oldsha,patch,psha,'file-patch'),offer(old,oldsha,db,dsha,'database-update'),
              offer(db,dsha,next_patch,nsha,'file-patch')]
    for raw in messages:
        parsed=C['parse_channel'](raw);p=downloads/f"release.{parsed['build']}.json"
        p.write_bytes(raw);S['sign'](p,key,pub,openssl,p.with_name(p.name+'.sig'))
    index=downloads/'catalog.json';index.write_bytes(I['prepare'](downloads,pub,openssl))
    sig=downloads/'catalog.json.sig';S['sign'](index,key,pub,openssl,sig,catalog=True)
    raw=index.read_bytes();signature=sig.read_bytes()
    entries=C['verify_catalog'](raw,signature,bytes.fromhex(trust['release']),openssl)
    ck([x[0]['build'] for x in entries]==[20261209026,20261209025,20261209024])
    baseline={'build':20261209023,'version':'0.2a.3-dev','schema':69,'bundle':oldsha}
    ck(C['select_catalog'](entries,baseline)[0]['build']==20261209025)
    ck(C['select_catalog'](entries[::2],baseline)[0]['build']==20261209024)
    reject(lambda:C['select_catalog'](entries[::2],dict(baseline,bundle='f'*64)))
    ck(C['select_catalog'](entries,dict(baseline,build=20261209025,schema=70,bundle=dsha))[0]['build']==20261209026)
    ck(C['select_catalog'](entries,dict(baseline,build=20261209026,schema=70,bundle=nsha))[0]['build']==20261209026)
    reject(lambda:C['select_catalog'](entries,dict(baseline,schema=68)))
    reject(lambda:C['verify_catalog'](raw+b' ',signature,bytes.fromhex(trust['release']),openssl))
    reject(lambda:C['verify_catalog'](raw,signature,bytes.fromhex(trust['agent']),openssl))
    duplicate=json.loads(raw);duplicate['offers'].append(duplicate['offers'][0])
    reject(lambda:C['parse_catalog'](encoded(duplicate)))
    tampered=json.loads(raw);tampered['offers'][0]['signature']='00'*64
    damaged=top/'damaged.json';damaged.write_bytes(encoded(tampered))
    reject(lambda:S['sign'](damaged,key,pub,openssl,top/'damaged.sig',catalog=True))
    ck(not (top/'damaged.sig').exists())
    calls=[]
    def optional(name): calls.append(name);return raw
    def fetch(name,limit,exact_size=False):
        calls.append(name);ck(name=='catalog.json.sig' and limit==64 and exact_size);return signature
    chosen,evidence,evidence_sig=T['latest_offer'](trust,openssl,baseline,optional,fetch)
    ck(chosen['build']==20261209025 and evidence==messages[1])
    ck(T['offer'](evidence,evidence_sig,trust,openssl)==chosen)
    ck(calls==['catalog.json','catalog.json.sig'])
    legacy={'build':20261209020,'version':'0.2a.3-dev','file':'SkyBridge-CMS-0.2a.3-dev.20261209020-folder.zip',
            'bytes':1,'sha256':'a'*64,'changes':'legacy'}
    ch=top/'channel.json';ch.write_bytes(encoded(legacy));lsig=top/'channel.sig'
    S['sign'](ch,key,pub,openssl,lsig)
    def fallback(name,limit,exact_size=False):
        return {'channel.json':ch.read_bytes(),'channel.json.sig':lsig.read_bytes()}[name]
    ck(T['latest_offer'](trust,openssl,baseline,lambda _:None,fallback)[0]==legacy)
    reject(lambda:T['latest_offer'](trust,openssl,baseline,lambda _:raw+b' ',fetch))
    patch.write_bytes(b'changed')
    reject(lambda:I['prepare'](downloads,pub,openssl))
print(f'PASS: {n} typed package preparation, catalog signature and maximum compatible build checks.')
