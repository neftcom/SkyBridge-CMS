#!/usr/bin/env python3
"""Unified package offer candidate: exact compatibility and real signatures."""
from copy import deepcopy
import hashlib
import json
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
P = runpy.run_path(str(ROOT/'system/cli/update-agent-package-contract.py'))
C = P['C']
n = 0


def ck(ok):
    global n
    assert ok
    n += 1


def reject(fn):
    global n
    try:
        fn()
    except (ValueError,TypeError,KeyError,OverflowError,RecursionError):
        n += 1
    else:
        raise AssertionError('Invalid package metadata accepted')


def raw(value):
    return json.dumps(value,ensure_ascii=False,separators=(',',':')).encode()


def rec(version,build,schema=None,api=1,digest='a'):
    return {'version':version,'build':build,'schema':schema,'api':api,'inventory_sha256':digest*64}


OLD = rec('0.2a.3-dev',20261209023,69)
NEW = rec('0.2a.3-dev',20261210001,70,digest='b')
SAME = rec('0.2a.3-dev',20261210001,69,digest='c')
BOUNDS = {'api_min':1,'api_max':1,'build_min':20261209001,'build_max':20261210001,'schema_min':69,'schema_max':70}


def offer(family,name,target,sources,effect='files-only',backend='any',requires=None):
    value={'format':P['OFFER_FORMAT'],'family':family,'id':name,'target':target,'sources':sources,
           'compatible_core':BOUNDS,'requires':requires or [],
           'database':{'effect':effect,'backend':backend,'plan_sha256':None if effect=='files-only' else 'e'*64},
           'artifact':{'file':'','bytes':123,'sha256':'d'*64,'manifest_sha256':'f'*64,'revision':'a'*40}}
    value=deepcopy(value)
    value['artifact']['file']=P['artifact_path'](value)
    return value


full=offer('core-full','core',NEW,[OLD],'migration','sqlite')
patch=offer('core-cumulative','core',SAME,[OLD])
module=offer('module','sitemap',rec('1.2.0',20261210002,2),[None,rec('1.1.0',20261209001,1)],'migration','sqlite')
vendor=offer('vendor','mail-library',rec('1.0.0',20261210001),[None],'configuration','sqlite')
block=offer('block','position',rec('1.0.1',20261210003),[None])
template=offer('template','base-minimal',rec('1.1.0',20261210001),[None])
for o in (full,patch,module,vendor,block,template):
    ck(P['parse_offer'](raw(o))==o)
ck(P['artifact_url'](patch)=='https://raw.githubusercontent.com/neftcom/SkyBridge-CMS/'+'a'*40+
   '/downloads/patches/core-0.2a.3-dev.20261210001-from-20261209023.zip')


def changed(o,fn):
    v=deepcopy(o);fn(v);return v


for o in (
    changed(template,lambda v:v['database'].update(effect='configuration',backend='sqlite',plan_sha256='e'*64)),
    changed(template,lambda v:v['target'].update(schema=1)),
    changed(template,lambda v:v['requires'].append({'family':'vendor','id':'library','api':1,'min_version':'1.0.0','min_build':20261209001})),
    changed(patch,lambda v:v['database'].update(effect='migration',backend='sqlite',plan_sha256='e'*64)),
    changed(patch,lambda v:v['target'].update(schema=70)),
    changed(patch,lambda v:v['sources'].append(rec('0.2a.3-dev',20261209024,69))),
    changed(full,lambda v:v['sources'].__setitem__(0,None)),
    changed(full,lambda v:v['sources'].append(OLD)),
    changed(full,lambda v:v['target'].update(build=OLD['build'])),
    changed(full,lambda v:v['target'].update(version='0.1a.1-dev')),
    changed(full,lambda v:v['target'].update(schema=68)),
    changed(full,lambda v:v['database'].update(backend='any')),
    changed(full,lambda v:v['database'].update(effect='configuration')),
    changed(full,lambda v:v['compatible_core'].update(schema_min=70)),
    changed(full,lambda v:v['artifact'].update(file='../core.zip')),
    changed(full,lambda v:v['artifact'].update(revision='main')),
    changed(full,lambda v:v['artifact'].update(bytes=True)),
    changed(full,lambda v:v['artifact'].update(manifest_sha256='0'*63)),
    changed(full,lambda v:v.update(url='https://other.example/')),
    changed(module,lambda v:v['target'].update(version='01.2.0')),
    changed(module,lambda v:v['target'].update(version='1.2.0-01')),
    changed(module,lambda v:v.update(id='a/../b')),
    changed(module,lambda v:v['requires'].append({'family':'module','id':'sitemap','api':1,'min_version':'1.0.0','min_build':20261209001})),
):
    reject(lambda o=o:P['parse_offer'](raw(o)))
reject(lambda:P['parse_offer'](raw(full).replace(b'"format":',b'"format":"invalid","format":',1)))
reject(lambda:P['parse_offer'](b' '*8193))
reject(lambda:C['parse_channel'](raw(full)))  # no legacy authority
ck(P['version_key']('module','1.2.0-rc.2')<P['version_key']('module','1.2.0-rc.10')<P['version_key']('module','1.2.0'))

dep={'family':'vendor','id':'mail-library','api':1,'min_version':'1.0.0','min_build':20261210001}
required=offer('module','mail-consumer',rec('1.0.0',20261210004),[None],requires=[dep])
pg=offer('core-full','core',NEW,[OLD],'migration','postgresql')
# Full and cumulative can describe the same target only if the resulting
# receipt is identical, not merely the build number.
same_full=offer('core-full','core',SAME,[OLD])
# For this signed catalogue, use an independent later full core target.
new_full=deepcopy(full);new_full['target']['build']=20261210005;new_full['artifact']['file']=P['artifact_path'](new_full)
new_pg=deepcopy(pg);new_pg['target']['build']=20261210005;new_pg['artifact']['file']=P['artifact_path'](new_pg)
openssl=shutil.which('openssl')
if not openssl:
    raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-unified-package-') as name:
    top=Path(name)
    def pair(label):
        key=top/(label+'.key');pub=top/(label+'.pub')
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        key.chmod(0o600)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        return key,C['read_ed25519_public'](pub,openssl)
    key,der=pair('release');other,other_der=pair('other')
    def sign(message,private=key):
        msg=top/'message';sig=top/'signature';msg.write_bytes(message)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(private),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return sig.read_bytes()
    def entry(o,private=key):
        message=raw(o)
        return {'record':message.hex(),'signature':sign(message,private).hex()}
    def catalogue(rows,generation=1):
        message=raw({'format':P['CATALOG_FORMAT'],'generation':generation,'offers':rows})
        return message,sign(message)
    rows=[entry(o) for o in (new_full,new_pg,patch,same_full,module,vendor,block,template,required)]
    message,sig=catalogue(rows)
    state,entries=P['verify_catalog'](message,sig,der,openssl)
    ck(state=={'generation':1,'sha256':hashlib.sha256(message).hexdigest()} and len(entries)==len(rows))
    ck(P['verify_catalog'](message,sig,der,openssl,state)[0]==state)
    ck(P['verify_offer'](raw(template),sign(raw(template)),der,openssl)==template)
    reject(lambda:P['verify_offer'](raw(template)+b' ',sign(raw(template)),der,openssl))
    reject(lambda:P['verify_catalog'](message,sig,other_der,openssl))
    reject(lambda:P['verify_catalog'](message+b' ',sig,der,openssl))
    older,older_sig=catalogue(rows,1)
    reject(lambda:P['verify_catalog'](older,older_sig,der,openssl,{'generation':2,'sha256':'a'*64}))
    conflict,conflict_sig=catalogue(rows[::-1],1)
    reject(lambda:P['verify_catalog'](conflict,conflict_sig,der,openssl,state))
    advance,advance_sig=catalogue(rows,2)
    ck(P['verify_catalog'](advance,advance_sig,der,openssl,state)[0]['generation']==2)
    bad,bad_sig=catalogue([entry(template,other)])
    reject(lambda:P['verify_catalog'](bad,bad_sig,der,openssl))
    for badrows in (rows+[rows[0]], [entry(full),entry(patch)]):
        bad,bad_sig=catalogue(badrows)
        reject(lambda:P['verify_catalog'](bad,bad_sig,der,openssl))
    # A files-only and native migration offer for one source/target must not
    # compete, even if both are signed.
    migration_same=offer('core-full','core',SAME,[OLD],'migration','sqlite')
    bad,bad_sig=catalogue([entry(same_full),entry(migration_same)])
    reject(lambda:P['verify_catalog'](bad,bad_sig,der,openssl))
    select=lambda family,name,installed,backend='sqlite',components={}: P['select_offer'](entries,family,name,installed,OLD,backend,components)
    ck(select('core-full','core',OLD)[0]==new_full)
    ck(select('core-full','core',OLD,'postgresql')[0]==new_pg)
    ck(select('core-cumulative','core',OLD)[0]==patch)
    reject(lambda:select('core-full','core',None))
    drift=deepcopy(OLD);drift['inventory_sha256']='e'*64
    ck(P['select_offer'](entries,'core-cumulative','core',drift,drift,'sqlite',{}) is None)
    ck(select('module','sitemap',None)[0]==module)
    ck(select('module','sitemap',None,'postgresql') is None)
    ck(select('module','sitemap',module['target']) is None)
    ck(select('template','base-minimal',None,'postgresql')[0]==template)
    ck(select('module','mail-consumer',None) is None)
    ck(select('module','mail-consumer',None,components={('vendor','mail-library'):vendor['target']})[0]==required)
    wrong=deepcopy(vendor['target']);wrong['api']=2
    ck(select('module','mail-consumer',None,components={('vendor','mail-library'):wrong}) is None)
print(f'PASS: {n} unified package metadata, exact compatibility, database effects, signatures and replay checks.')
