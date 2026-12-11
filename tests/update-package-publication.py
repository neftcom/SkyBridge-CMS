#!/usr/bin/env python3
"""Offline construction, immutable Git artifact signing and receiver readback."""
from copy import deepcopy
import io
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
B=runpy.run_path(str(ROOT/'docs/tools/build-update-package.py'))
Q=runpy.run_path(str(ROOT/'docs/tools/sign-package-catalog.py'))
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
MF=runpy.run_path(str(ROOT/'tests/update-agent-package-module.py'))
VF=runpy.run_path(str(ROOT/'tests/update-agent-package-vendor.py'))
M,P,S,C=[B[k] for k in ('M','P','S','C')]
openssl=str(Path(shutil.which('openssl')).resolve(strict=True))
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,KeyError,TypeError,subprocess.CalledProcessError):
        n+=1
    else: raise AssertionError('Invalid publication input accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
    return p


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


def git(repo,*args):
    return subprocess.check_output(['git','-C',str(repo),*args],stderr=subprocess.PIPE,timeout=60)


def main():
    os.umask(0o077)
    with tempfile.TemporaryDirectory(prefix='cms-offline-publication-') as name:
        top=Path(name)
        old=top/'old';target=top/'target';migration=top/'migration';inputs=top/'inputs'
        for root in (old,target,migration,inputs): root.mkdir(mode=0o700)
        core_old=dict(F['OLD_FILES'],**{'system/core/schema-contract.json':
            M['canonical']({'format':1,'base':69,'target':69,'steps':{},'objects':{}})})
        core_new=dict(F['NEW_FILES'],**{'system/core/schema-contract.json':core_old['system/core/schema-contract.json']})
        step=b'CREATE INDEX core_fixture_idx ON core_accounts(login);\n'
        steps={'70':M['sha'](step)}
        core_migration=dict(core_new,**{'VERSION':b'0.2a.3-dev\n20261210002\n',
            'system/core/db.php':b'<?php const CMS_DB_SCHEMA=70;',
            'system/core/schema-contract.json':M['canonical']({'format':1,'base':69,'target':70,'steps':steps,'objects':{}})})
        module=MF['module_files']()
        vendor=VF['package']()
        editor=VF['editor_package']('jodit','4.21.1')
        block={'system/core/service-blocks/geometry/service.php':b'<?php return [];'}
        theme=F['template_files']()
        for root,contents in ((old,core_old),(target,{**core_new,**module,**vendor,**editor,**block,**theme}),
                              (migration,core_migration)):
            for path,raw in contents.items(): put(root,path,raw)
            (root/'templates').mkdir(exist_ok=True)
            put(root,'data/private/core/site.sqlite3',b'NEVER_SHIP_PRIVATE_DB')
            put(root,'system/cli/update-agent.py',b'NEVER_SHIP_PRIVILEGED_AGENT')
        input_files={'database/migrations/000070.sql':step}
        for path,raw in input_files.items(): put(inputs,path,raw)
        before={str(root):files(root) for root in (old,target,migration,inputs)}
        absent={'root':None,'receipt':None}
        def desc(root,version,build,payload,schema=None):
            return {'root':str(root),'receipt':F['receipt'](version,build,payload,schema)}
        old_core=desc(old,'0.2a.3-dev',20261209023,core_old,69)
        new_core=desc(target,'0.2a.3-dev',20261210001,core_new,69)
        migrated=desc(migration,'0.2a.3-dev',20261210002,core_migration,70)
        bounds={'api_min':1,'api_max':1,'build_min':20261209001,'build_max':20261210099,
                'schema_min':69,'schema_max':70}
        def recipe(family,ident,to,fr,effect='files-only',backend='any',native=None,source_inputs=None):
            return {'format':B['FORMAT'],'family':family,'id':ident,'target':to,'sources':fr,
                'compatible_core':bounds,'requires':[],
                'database':{'effect':effect,'backend':backend,'native_plan':native,
                    'inputs_root':str(inputs) if source_inputs else None,'inputs':F['rows'](source_inputs or {})}}
        recipes=[
            recipe('core-full','core',new_core,[old_core]),
            recipe('core-cumulative','core',new_core,[old_core]),
            recipe('module',MF['IDENT'],desc(target,'1.0.0',20261210001,module,1),[absent],
                'migration','sqlite',{'format':'skybridge.cms.native-module/1','storage':'sql','steps':{},'activate':False}),
            recipe('vendor',VF['IDENT'],desc(target,'1.0.0',20261210001,vendor),[absent]),
            recipe('block','geometry',desc(target,'1.0.0',20261210001,block),[absent]),
            recipe('template','base-minimal',desc(target,'1.1.0',20261210001,theme),[absent]),
            recipe('vendor','jodit',desc(target,'4.21.1',20261210001,editor),[absent],
                'configuration','sqlite',VF['V']['EDITOR_PLAN']),
            recipe('core-full','core',migrated,[old_core,new_core],'migration','sqlite',
                {'format':'skybridge.cms.native-core-migrations/1','steps':steps},input_files)]
        repo=top/'repository';repo.mkdir(mode=0o700)
        git(repo,'init','-q');git(repo,'config','user.name','CMS test');git(repo,'config','user.email','fixture@example.test')
        drafts=[];offers=[]
        for i,spec in enumerate(recipes):
            output=top/f'package-{i}'
            offer=B['build'](spec,output);offers.append(offer)
            draft=output/'offer-draft.json';drafts.append(draft)
            archive=output/'downloads'/offer['artifact']['file']
            second=top/f'repeat-{i}'
            ck(B['build'](spec,second)==offer)
            ck(archive.read_bytes()==(second/'downloads'/offer['artifact']['file']).read_bytes())
            with zipfile.ZipFile(archive) as z:
                names=set(z.namelist())
                ck(not any('/data/' in p or 'update-agent.py' in p for p in names))
                manifest=C['decode'](z.read('manifest.json'))
                ck(manifest['target']==offer['target'] and manifest['database']['effect']==offer['database']['effect'])
                if offer['family']=='core-cumulative':
                    ck('payload/system/core/keep.php' not in names and
                       manifest['sources'][0]['delete']==['system/core/old.php'])
                if offer['family']=='module':
                    ck('payload/templates/admin/modules/'+MF['IDENT']+'/panel.php' in names)
            put(repo,'downloads/'+offer['artifact']['file'],archive.read_bytes())
        ck({o['family'] for o in offers}==set(P['FAMILIES']))
        ck(all(files(Path(path))==contents for path,contents in before.items()))
        bad=deepcopy(recipes[0]);bad['target']['receipt']['inventory_sha256']='0'*64
        reject(lambda:B['build'](bad,top/'bad-pin'))
        bad=deepcopy(recipes[-1]);bad['database']['native_plan']['steps']={'70':'0'*64}
        reject(lambda:B['build'](bad,top/'bad-plan'))
        extra=put(inputs,'extra.sql',b'unreviewed')
        reject(lambda:B['build'](recipes[-1],top/'extra-input'));extra.unlink()
        reject(lambda:B['build'](recipes[0],target/'inside'))
        reject(lambda:B['build'](recipes[0],top/'package-0'))
        ck(not (top/'bad-pin').exists() and not (top/'bad-plan').exists() and not (top/'extra-input').exists())
        git(repo,'add','downloads');git(repo,'commit','-qm','Reviewed unsigned artifact bytes')
        revision=git(repo,'rev-parse','HEAD').decode().strip()
        key=top/'release.key';public=top/'release.pub'
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        key.chmod(0o600)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(public)],check=True)
        def sign(selected,generation,out,*,rev=revision,previous=None):
            return Q['catalog'](repo,rev,selected,generation,key,public,top/out,previous=previous,openssl=openssl)
        reject(lambda:sign(drafts,2,'bad-generation'))
        reject(lambda:sign(drafts,1,'bad-revision',rev='0'*40))
        bad=deepcopy(offers[0]);bad['artifact']['sha256']='0'*64
        bad_draft=put(top,'tampered.json',M['canonical'](bad))
        reject(lambda:sign([bad_draft],1,'bad-digest'))
        reject(lambda:sign([drafts[0],drafts[0]],1,'ambiguous'))
        first=sign(drafts[:-1],1,'signed-one')
        prev=top/'signed-one'
        pair=[prev/'package-catalog.json',prev/'package-catalog.json.sig']
        reject(lambda:sign([drafts[-1]],1,'rollback',previous=pair))
        second=sign([drafts[-1]],2,'signed-two',previous=pair)
        ck(first['generation']==1 and second['generation']==2)
        out=top/'signed-two'
        der=C['read_ed25519_public'](public,openssl)
        receipt,entries=P['verify_catalog']((out/'package-catalog.json').read_bytes(),
            (out/'package-catalog.json.sig').read_bytes(),der,openssl,first)
        ck(receipt==second and len(entries)==len(recipes))
        # Verify the actual receiver: signed offer -> exact immutable
        # artifact -> private staging, with local transport only.
        site=top/'receiver';site.mkdir(mode=0o700)
        state=top/'state';state.mkdir(mode=0o700)
        for offer,raw,sig in entries:
            ck(offer['artifact']['revision']==revision)
            data=git(repo,'cat-file','blob',revision+':downloads/'+offer['artifact']['file'])
            result=S['prepare'](raw,sig,der,openssl,state,site,open_stream=lambda url:io.BytesIO(data))
            ck(result[0].is_dir())
        path='downloads/'+offers[0]['artifact']['file']
        put(repo,path,b'changed committed artifact')
        git(repo,'add',path);git(repo,'commit','-qm','Tampered transport')
        changed=git(repo,'rev-parse','HEAD').decode().strip()
        reject(lambda:sign([drafts[0]],1,'changed-artifact',rev=changed))
        ck(not (top/'changed-artifact').exists())
        ck(not any(p.name in ('release.key','offer-draft.json','signing-receipt.json') for p in (repo/'downloads').rglob('*')))
    print(f'UPDATE_PACKAGE_PUBLICATION=PASS checks={n} families=6 archives=8',flush=True)


if __name__=='__main__': main()
