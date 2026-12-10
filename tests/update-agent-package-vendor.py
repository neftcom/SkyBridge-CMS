#!/usr/bin/env python3
"""Signed generic vendor preparation and actual native read-only review."""
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import sqlite3
import stat
import subprocess
import sys
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-vendor.py'))
K,S,M,P,C=[V[n] for n in ('K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
IDENT='phpmailer'
REGISTRY='system/core/vendor-registry.json'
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
    else: raise AssertionError('Invalid vendor package accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


def package(version='1.0.0',ident=IDENT,alter=None):
    raw={'library/LICENSE':b'fixture license','library/src.php':b'<?php throw new LogicException("library executed");',
         'library/composer.json':b'{"require":{"php":">=8.4","ext-hash":"*"}}',
         'adapter/LICENSE':b'fixture adapter license','adapter/entry.php':b'<?php throw new LogicException("adapter executed");',
         'sbom.json':b'{"component":"fixture"}'}
    m={'format':1,'id':ident,'version':version,'upstream_version':'1.0.0','upstream_url':'https://example.test/vendor.zip',
       'upstream_sha256':'a'*64,'core_api':1,'license':'MIT','license_files':['library/LICENSE'],
       'adapter_license':'MIT','adapter_license_files':['adapter/LICENSE'],'requires':[],
       'php_extensions':['hash'],'capabilities':['mail.transport'],'adapter':'adapter/entry.php',
       'resources':[],'sbom':'sbom.json','files':F['rows'](raw)}
    if alter: alter(m)
    return {'vendor/'+ident+'/'+p:r for p,r in {**raw,'vendor.json':M['canonical'](m)}.items()}


class Fixture:
    def __init__(self,top,core_files):
        self.top=top;self.root=top/'private';self.root.mkdir(mode=0o700)
        self.site=top/'site';self.site.mkdir()
        for p,b in core_files.items(): put(self.site,p,b)
        (self.site/'vendor').mkdir(exist_ok=True)
        self.core=F['receipt']('0.2a.3-dev',20261209023,core_files,F['schema_of'](core_files))
        self.role={'uid':os.geteuid(),'gid':self.site.stat().st_gid}
        self.openssl=shutil.which('openssl')
        if not self.openssl: raise SystemExit('BLOCKED: openssl is required')
        self.key=top/'key';pub=top/'public'
        subprocess.run([self.openssl,'genpkey','-algorithm','ED25519','-out',str(self.key)],check=True)
        self.key.chmod(0o600)
        subprocess.run([self.openssl,'pkey','-in',str(self.key),'-pubout','-out',str(pub)],check=True)
        self.der=C['read_ed25519_public'](pub,self.openssl)

    def stage(self,target,sources,version='1.0.0',ident=IDENT,effect='files-only',build=20261210001,
              backend='sqlite',native_plan=None,migrations=None):
        raw,archive=F['pack']('vendor',ident,target,sources,version,build,None,effect,
                              'any' if effect=='files-only' else backend,
                              native_plan=native_plan,migrations=migrations)
        msg=self.top/'message';sig=self.top/'signature';msg.write_bytes(raw)
        subprocess.run([self.openssl,'pkeyutl','-sign','-inkey',str(self.key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return S['prepare'](raw,sig.read_bytes(),self.der,self.openssl,self.root,self.site,
                            open_stream=lambda url:io.BytesIO(archive))[0]

    def prepare(self,stage,source=None,backend='sqlite',core=None,limits=None):
        return V['prepare_vendor'](self.root,stage.name,self.site,self.role,source,core or self.core,backend,
                                    {},self.der,self.openssl,limits)

    def bad(self,stage,source=None,**kw):
        before=set(self.root.iterdir());live=files(self.site)
        reject(lambda:self.prepare(stage,source,**kw))
        ck(set(self.root.iterdir())==before and files(self.site)==live)


def observations(e):
    info=e['metadata']
    report={'id':e['id'],'version':e['target']['version'],'core_api':e['target']['api'],**info,
            'roots':e['roots'],'files':e['archive']['files'],'bytes':e['archive']['bytes'],
            'sha256':e['archive']['sha256'],'status':'REVIEWED_NOT_QUALIFIED'}
    def compatible(version,upstream):
        return {'id':e['id'],'version':version,'upstream_version':upstream,
                'kind':e['kind'],'status':'COMPATIBLE_NOT_ACTIVATED'}
    return report,compatible(e['target']['version'],info['upstream_version']),(
        None if e['source'] is None else compatible(e['source']['version'],e['previous_upstream']))


def verify(work,e,target):
    archive=work/'native-vendor.zip'
    ck(stat.S_IMODE(archive.stat().st_mode)==0o600 and M['sha'](archive.read_bytes())==e['archive']['sha256'])
    ck(files(work/'target')==target)
    with zipfile.ZipFile(archive) as z:
        ck(z.namelist()==sorted(target) and all(z.read(p)==b for p,b in target.items()))
    ck(V['check_native_review'](e,*observations(e))['state']=='VENDOR_NATIVE_REVIEW_MATCHED')
    ck(not e['apply_authorized'] and not e['activation_requested'] and e['effect']=='files-only')


def contracts():
    with tempfile.TemporaryDirectory(prefix='cms-signed-vendor-') as name:
        core=dict(F['OLD_FILES'],**{REGISTRY:(ROOT/REGISTRY).read_bytes()})
        f=Fixture(Path(name),core);old=package();new=package('1.1.0')
        put(f.site,'vendor/unrelated/library/file',b'unchanged')
        put(f.site,'data/private/core/site.sqlite3',b'not a database; must not read')
        before=files(f.site)
        stage=f.stage(old,[(None,{})])
        for backend in ('sqlite','postgresql'):
            w,e=f.prepare(stage,backend=backend);verify(w,e,old)
            ck(e['backend']==backend and files(f.site)==before)
            dw,de=F['dispatch'](f.root,stage,f.site,f.role,f.core,backend,{},[],f.der,f.openssl)
            ck(de['family']=='vendor' and de['backend']==backend and de['database_effect']=='files-only')
            verify(dw,de['native'],old)
            ck(files(f.site)==before)
        f.bad(stage,backend='unknown')
        f.bad(stage,core=dict(f.core,inventory_sha256='0'*64))
        f.bad(stage,limits=dict(S['DEFAULT_BUDGET'],expanded_bytes=1))
        (f.site/'index.php').write_bytes(b'changed core');f.bad(stage)
        (f.site/'index.php').write_bytes(core['index.php'])
        root=f.site/'vendor'/IDENT;root.mkdir();f.bad(stage);root.rmdir()
        alias=f.site/'vendor'/IDENT.upper();alias.mkdir();f.bad(stage);alias.rmdir()
        bad=package(alter=lambda m:m['files'].pop());f.bad(f.stage(bad,[(None,{})]))
        bad=package(alter=lambda m:m['files'][0].update(sha256='0'*64));f.bad(f.stage(bad,[(None,{})]))
        f.bad(f.stage(package(ident='unknown'),[(None,{})],ident='unknown'))
        f.bad(f.stage(package(ident='cesiumjs'),[(None,{})],ident='cesiumjs'))
        f.bad(f.stage(package(),[(None,{})],effect='configuration'))
        for p,b in old.items(): put(f.site,p,b)
        source=F['receipt']('1.0.0',20261210001,old)
        stage=f.stage(new,[(source,old)],'1.1.0',build=20261210002)
        w,e=f.prepare(stage,source);verify(w,e,new)
        ck(e['previous_upstream']=='1.0.0')
        reports=observations(e)
        for i,key,value in ((0,'sha256','0'*64),(0,'files',{}),(0,'license','Other'),
                            (1,'status','ACTIVATED'),(1,'kind','browser'),(2,'version','0.9.0')):
            altered=[dict(x) if x is not None else x for x in reports];altered[i][key]=value
            reject(lambda altered=altered:V['check_native_review'](e,*altered))
        (root/'library/src.php').write_bytes(b'changed');f.bad(stage,source)
        (root/'library/src.php').write_bytes(old['vendor/'+IDENT+'/library/src.php'])
        (root/'empty').mkdir();f.bad(stage,source);(root/'empty').rmdir()
        f.bad(stage,dict(source,inventory_sha256='1'*64))
        f.bad(f.stage(old,[(source,old)],build=20261210003),source)
        ck((f.site/'vendor/unrelated/library/file').read_bytes()==b'unchanged')
    print(f'PASS: {n} signed vendor preparation, registry, exact core/source, native archive and backend boundary assertions.')



def editor_package(ident,version,*,modify=None):
    spec=C['decode']((ROOT/REGISTRY).read_bytes())['vendors'][ident]['editor']
    raw={'package.json':M['canonical']({'name':ident,'license':'MIT','version':version}),
         'LICENSE':b'fixture license',spec['js']:b'fixture javascript',spec['css']:b'fixture css'}
    if modify: modify(raw)
    wrapper={'format':1,'id':ident,'version':version,'core_api':1,'profile':'editor-distribution',
             'files':F['rows'](raw)}
    return {'vendor/'+ident+'/'+p:v for p,v in {**raw,'vendor.json':M['canonical'](wrapper)}.items()}


def editor_contracts():
    core=dict(F['OLD_FILES'],**{REGISTRY:(ROOT/REGISTRY).read_bytes()})
    for ident,version,next_version in (('jodit','4.21.0','4.21.1'),('suneditor','3.4.3','3.4.4')):
        for backend in ('sqlite','postgresql'):
            with tempfile.TemporaryDirectory(prefix='cms-editor-vendor-') as name:
                f=Fixture(Path(name),core)
                put(f.site,'vendor/unrelated/library/file',b'preserve')
                put(f.site,'data/private/core/site.sqlite3',b'no database access')
                plan=V['EDITOR_PLAN'];target=editor_package(ident,version);original=files(f.site)
                def stage(payload=target,source=None,old=None,version=version,**kw):
                    params={'effect':'configuration','backend':backend,'native_plan':plan}
                    params.update(kw)
                    return f.stage(payload,[(source,old or {})],version,ident=ident,**params)
                p=stage()
                w,e=f.prepare(p,backend=backend)
                ck(e['kind']=='editor' and e['effect']=='configuration' and e['native_plan']==plan)
                ck(e['backend']==backend and not e['apply_authorized'] and not e['activation_requested'])
                ck(files(w/'target')==target and files(f.site)==original)
                ck(M['sha']((w/'editor-database-plan.json').read_bytes())==e['database_plan_sha256'])
                _,common=F['dispatch'](f.root,p,f.site,f.role,f.core,backend,{},[],f.der,f.openssl)
                ck(common['database_effect']=='configuration' and common['native']['kind']=='editor')
                reject(lambda:V['check_native_review'](e,{},None,None))
                f.bad(p,backend='postgresql' if backend=='sqlite' else 'sqlite')
                for bad in (dict(plan,activate=True),dict(plan,activate=0),dict(plan,handler='execute-sql'),
                            dict(plan,sql='DROP TABLE core_accounts')):
                    f.bad(stage(native_plan=bad),backend=backend)
                f.bad(stage(effect='files-only'),backend=backend)
                f.bad(stage(effect='migration'),backend=backend)
                bad=editor_package(ident,version,modify=lambda raw:raw.pop('LICENSE'))
                f.bad(stage(bad),backend=backend)
                bad=editor_package(ident,version,modify=lambda raw:raw.update({'adapter.php':b'<?php exit;'}))
                f.bad(stage(bad),backend=backend)
                bad=editor_package(ident,version,modify=lambda raw:raw.update({'package.json':b'{"name":"other"}'}))
                f.bad(stage(bad),backend=backend)
                for path,raw in target.items(): put(f.site,path,raw)
                source=e['target'];updated=editor_package(ident,next_version);original=files(f.site)
                p=stage(updated,source,target,next_version,build=20261210002)
                w,e=f.prepare(p,source,backend)
                ck(e['source']==source and e['target']['version']==next_version and files(w/'target')==updated)
                ck(files(f.site)==original and e['effect']=='configuration')
    print(f'PASS: {n} cumulative vendor contract assertions, including both editor profiles and backend-specific plans.')



def editor_data_contracts():
    Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-vendor-rehearsal.py'))
    with tempfile.TemporaryDirectory(prefix='cms-editor-data-') as name:
        top=Path(name);before=top/'before.sqlite3';after=top/'after.sqlite3'
        initial={'enabled':['suneditor','jodit'],'fingerprints':{'suneditor':'b'*64,'jodit':'a'*64}}
        wanted={'enabled':initial['enabled'],'fingerprints':{'suneditor':'b'*64}}
        def wire(value): return json.dumps(value,separators=(',',':'))
        def mutate(path,sql,args=()):
            db=sqlite3.connect(path)
            try:
                db.execute(sql,args);db.commit()
            finally: db.close()
        db=sqlite3.connect(before)
        try:
            db.executescript('PRAGMA user_version=69; CREATE TABLE core_records (space TEXT, record_key TEXT, format TEXT, payload TEXT, revision INTEGER, updated_at INTEGER, PRIMARY KEY(space,record_key)); CREATE TABLE independent (id INTEGER PRIMARY KEY, value TEXT);')
            db.execute("INSERT INTO core_records VALUES('core','editors.json','json',?,7,10)",(wire(initial),))
            db.execute("INSERT INTO core_records VALUES('core','unrelated','json','{}',1,10)")
            db.execute("INSERT INTO independent VALUES(1,'preserved')");db.commit()
        finally: db.close()
        before.chmod(0o600)
        def observation(value,revision,approval):
            return {'id':'jodit','revision':revision,'settings_sha256':M['sha'](wire(value).encode()),
                    'approval_present':approval}
        report={'id':'jodit','handler':'revoke-approval','before':observation(initial,7,True),
                'after':observation(wanted,8,False),'changed':True,'activation_requested':False,
                'state':'CONFIGURATION_REHEARSED_NOT_ACTIVATED'}
        def valid():
            shutil.copyfile(before,after);after.chmod(0o600)
            mutate(after,"UPDATE core_records SET payload=?,revision=8,updated_at=11 WHERE record_key='editors.json'",(wire(wanted),))
        def compare(observed=report):
            return Q['compare_editor_data'](before,after,'jodit',69,observed,30)
        valid();ck(compare()['approval_revoked'])
        for sql,args in (
            ("UPDATE independent SET value='changed'",()),
            ("UPDATE core_records SET payload='tampered' WHERE record_key='unrelated'",()),
            ("CREATE TABLE extra(value TEXT)",()),
            ("UPDATE core_records SET revision=9 WHERE record_key='editors.json'",()),
            ("UPDATE core_records SET payload=? WHERE record_key='editors.json'",(wire(dict(wanted,enabled=['jodit'])),)),
            ("UPDATE core_records SET payload=? WHERE record_key='editors.json'",(wire(dict(wanted,fingerprints=[])),)),
            ("UPDATE core_records SET payload=? WHERE record_key='editors.json'",(wire(initial),))):
            valid();mutate(after,sql,args);reject(compare)
        valid();reject(lambda:compare(dict(report,activation_requested=True)))
        reject(lambda:compare(dict(report,after=dict(report['after'],revision=9))))
        mutate(before,"DELETE FROM core_records WHERE record_key='editors.json'")
        shutil.copyfile(before,after);after.chmod(0o600)
        empty={'id':'jodit','revision':0,'settings_sha256':None,'approval_present':False}
        no_op=dict(report,before=empty,after=empty,changed=False)
        ck(not compare(no_op)['approval_revoked'])
        mutate(after,"INSERT INTO core_records VALUES('core','editors.json','json','{\"enabled\":[],\"fingerprints\":[]}',1,10)")
        reject(lambda:compare(no_op))
        ck(Q['I']['native_command'](('editor-config','jodit','4.21.0','4.21.1'),True)==
           ['/site/system/cli/vendor-editor-rehearsal.php','jodit','4.21.0','4.21.1'])
        for args,has in ((('editor-config','phpmailer','-','1.0.0'),True),
                         (('editor-config','jodit','-','4.21.1'),False),
                         (('editor-config','jodit','../','4.21.1'),True),
                         (('editor-config','jodit','-','4.21.1','--activate'),True)):
            reject(lambda:Q['I']['native_command'](args,has))
    print(f'PASS: {n} cumulative vendor assertions including exact editor data gate and CLI admission.')


def native():
    if os.geteuid()==0: raise SystemExit('Non-root native fixture required')
    role={'uid':os.geteuid(),'gid':ROOT.stat().st_gid}
    core={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,role)}
    core['VERSION']=b'0.2a.3-dev\n20261209023\n'
    with tempfile.TemporaryDirectory(prefix='cms-native-vendor-') as name:
        f=Fixture(Path(name),core)
        Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-vendor-rehearsal.py'))
        unrelated={'vendor/unrelated/library/file':b'preserve'}
        for p,b in unrelated.items(): put(f.site,p,b)
        snap=f.root/('snapshot-'+'a'*32+'.sqlite3')
        db=sqlite3.connect(snap)
        try:
            db.execute('PRAGMA user_version='+str(f.core['schema']))
            db.execute('CREATE TABLE fixture(value TEXT)')
            db.execute("INSERT INTO fixture VALUES('preserve')")
            db.commit()
        finally: db.close()
        snap.chmod(0o600)
        snapshot={'path':snap.name,'bytes':snap.stat().st_size,'sha256':M['sha'](snap.read_bytes())}
        old=package();stage=f.stage(old,[(None,{})])
        def verify_native(stage,source,target):
            work,e=f.prepare(stage,source);before=files(f.site)
            def php(*args):
                return json.loads(subprocess.check_output(['php','-d','opcache.enable_cli=0',
                      str(f.site/'system/cli/vendor-package.php'),*map(str,args)],cwd=f.site,timeout=120))
            review=php('review',work/'native-vendor.zip')
            compatible=php('check-tree',work/'target',f.site,IDENT)
            previous=php('check-installed',f.site,IDENT)
            ck(V['check_native_review'](e,review,compatible,previous)['state']=='VENDOR_NATIVE_REVIEW_MATCHED')
            ck(files(f.site)==before);verify(work,e,target)
            def runner(baseline,candidate,archive,ident):
                ck(baseline!=f.site and candidate!=f.site and not (baseline/'data').exists() and
                   not (candidate/'data').exists())
                def cli(*args):
                    return json.loads(subprocess.check_output(['php','-d','opcache.enable_cli=0',
                        str(baseline/'system/cli/vendor-package.php'),*map(str,args)],
                        cwd=baseline,timeout=120))
                return {'review':cli('review',archive),
                        'compatible':cli('check-tree',candidate,baseline,ident),
                        'previous':cli('check-installed',baseline,ident),
                        'candidate':cli('check-installed',candidate,ident)}
            rows=F['rows']({**unrelated,**(old if source is not None else {})})
            selected={} if source is None else {('vendor',IDENT):source}
            trial,proof=Q['rehearsal'](f.root,stage.name,f.site,f.role,f.core,'sqlite',selected,rows,
                snapshot,f.der,f.openssl,runner,expected_offer_sha256=M['sha']((stage/'offer.json').read_bytes()))
            ck(proof['state']=='ISOLATED_VENDOR_REHEARSAL_PASSED' and
               proof['compatibility']['state']=='VENDOR_NATIVE_REVIEW_MATCHED')
            ck(proof['snapshot_sha256']==proof['trial_database_sha256']==snapshot['sha256'])
            ck(files(f.site)==before and M['sha'](snap.read_bytes())==snapshot['sha256'])
            ck(not (trial/'baseline-site').exists() and not (trial/'trial-site').exists())
            return e['target']
        source=verify_native(stage,None,old)
        for p,b in old.items(): put(f.site,p,b)
        new=package('1.1.0')
        verify_native(f.stage(new,[(source,old)],'1.1.0',build=20261210002),source,new)
    print(f'PASS: {n} actual native vendor archive, consumer compatibility, installed source and no-live-write assertions.')


if __name__=='__main__':
    if sys.argv[1:]==[]: contracts();editor_contracts();editor_data_contracts()
    elif sys.argv[1:]==['--native']: native()
    else: raise SystemExit('Unexpected fixture option')
