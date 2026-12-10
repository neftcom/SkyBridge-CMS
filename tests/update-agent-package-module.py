#!/usr/bin/env python3
"""Signed module preparation and real native ZIP review/attach fixtures.

Default exercises only synthetic immutable packages, not PHP or a live DB.
--native additionally runs CMS's actual review and attach functions in a
disposable unprivileged site. No protected host apply is enabled.
"""
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import stat
import subprocess
import sys
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
A=runpy.run_path(str(ROOT/'system/cli/update-agent-package-module.py'))
K,S,M,P,C=[A[n] for n in ('K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
IDENT='update-fixture'
PREFIX='modules/'+IDENT+'/'
PANEL='templates/admin/modules/'+IDENT+'/panel.php'
DDL=b'CREATE TABLE mod_update_fixture__items(id INTEGER PRIMARY KEY, label TEXT NOT NULL) STRICT;\n'
STEP=b'CREATE INDEX mod_update_fixture__label ON mod_update_fixture__items(label);\n'
STEPS={'2':M['sha'](STEP)}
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
    else: raise AssertionError('Invalid module transition accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


def module_files(version='1.0.0',schema=1,storage='sql',ident=IDENT,**overrides):
    prefix='modules/'+ident+'/'
    panel='templates/admin/modules/'+ident+'/panel.php'
    data={'id':ident,'version':version,'api':1,'schema_version':schema,'storage':storage,
          'requires':[],'uses':['database','modules'],'title':'Signed update fixture',
          'description':'Disposable package fixture','group':'services','purpose':'library',
          'package_files':['model.php'],'template_files':[panel]}
    payload={prefix+'model.php':b'<?php throw new LogicException("Module must not execute during maintenance");',
             panel:b'<?php throw new LogicException("Template must not execute during maintenance");'}
    if storage=='sql':
        assert ident==IDENT
        data['package_files'].append('schema.sql');payload[prefix+'schema.sql']=DDL
        if schema==2:
            data['schema_steps']=STEPS
            data['package_files'].append('schema-current.sql');payload[prefix+'schema-current.sql']=DDL+STEP
    data.update(overrides)
    payload[prefix+'module.json']=M['canonical'](data)
    return payload


def make_offer(target,sources,version,schema,effect='migration',storage='sql',steps=None,requires=None,
               build=20261210001,ident=IDENT,**kw):
    if effect=='files-only':
        native=None;inputs=None;backend='any'
    else:
        native={'format':A['FORMAT'],'storage':storage,'steps':steps or {},'activate':False}
        native.update(kw.pop('native_overrides',{}))
        inputs={f'database/migrations/{int(v):06d}.sql':STEP for v in (steps or {})}
        backend='sqlite'
    inputs=kw.pop('inputs',inputs)
    raw,archive=F['pack']('module',ident,target,sources,version,build,schema if storage=='sql' else None,
                          effect,backend,native_plan=native,migrations=inputs,**kw)
    if requires is not None:
        offer=P['parse_offer'](raw);offer['requires']=requires;raw=M['canonical'](offer)
    return raw,archive


def make_site(site,core_files):
    site.mkdir(mode=0o700)
    for name,value in core_files.items(): put(site,name,value)
    for name in ('modules','templates'):
        (site/name).mkdir(exist_ok=True,mode=0o700)


class Signed:
    def __init__(self,top,root,site):
        self.top=top;self.root=root;self.site=site
        self.openssl=shutil.which('openssl')
        if not self.openssl: raise SystemExit('BLOCKED: openssl is required')
        key=top/'release.key';pub=top/'release.pub';self.key=key
        subprocess.run([self.openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        key.chmod(0o600)
        subprocess.run([self.openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        self.der=C['read_ed25519_public'](pub,self.openssl)

    def stage(self,pair):
        raw,archive=pair;msg=self.top/'message';sig=self.top/'signature';msg.write_bytes(raw)
        subprocess.run([self.openssl,'pkeyutl','-sign','-inkey',str(self.key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return S['prepare'](raw,sig.read_bytes(),self.der,self.openssl,self.root,self.site,
                            open_stream=lambda url:io.BytesIO(archive))[0]

    def prepare(self,stage,source,core,components=None,limits=None):
        role={'uid':os.geteuid(),'gid':self.site.stat().st_gid}
        return A['prepare_module'](self.root,stage.name,self.site,role,source,core,'sqlite',
                                   components or {},self.der,self.openssl,limits)


def native_observation(e):
    return {'id':e['id'],'version':e['target']['version'],'current':None if e['source'] is None else e['source']['version'],
            'api':e['target']['api'],'schema':e['native_target'],'installed':e['native_from'],'requires':[],
            'core_blocks':{name:{'state':'ready','required':pin} for name,pin in (e['block_pins'] or {}).items()},
            'files':e['archive']['files'],'roots':e['roots'],
            'migrations':{v:{'member':PREFIX+'migrations/'+f'{int(v):06d}.sql','sha256':h} for v,h in e['native_steps'].items()},
            'sha256':e['archive']['sha256']}


def verify_zip(work,e,target,inputs):
    zpath=work/'native-module.zip'
    ck(stat.S_IMODE(zpath.stat().st_mode)==0o600)
    ck(zpath.stat().st_size==e['archive']['bytes'] and M['sha'](zpath.read_bytes())==e['archive']['sha256'])
    with zipfile.ZipFile(zpath) as z:
        ck(z.namelist()==sorted([*target,*inputs]))
        ck(all(z.read(name)==raw for name,raw in {**target,**inputs}.items()))
        ck(all(stat.S_ISREG(info.external_attr>>16) for info in z.infolist()))
    ck(files(work/'target')==target)
    ck(not any('/migrations/' in p for p in files(work/'target')))
    ck(not e['activation_requested'] and not e['apply_authorized'])
    ck(A['check_native_review'](e,native_observation(e))['state']=='MODULE_NATIVE_REVIEW_MATCHED')


def contracts():
    with tempfile.TemporaryDirectory(prefix='cms-module-prepare-') as name:
        top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site'
        make_site(site,F['OLD_FILES']);core=F['OLD']
        put(site,'modules/other/module.json',b'other untouched')
        put(site,'templates/admin/modules/other/panel.php',b'other template')
        put(site,'data/private/core/site.sqlite3',b'live DB must not be opened')
        signed=Signed(top,root,site);old=module_files();source=F['receipt']('1.0.0',20261209025,old,1)
        new=module_files('1.1.0',2)
        original=files(site)
        fresh=signed.stage(make_offer(old,[(None,{})],'1.0.0',1))
        work,e=signed.prepare(fresh,None,core);verify_zip(work,e,old,{})
        ck(e['native_from']==0 and e['native_target']==1 and e['effect']=='migration')
        role={'uid':os.geteuid(),'gid':site.stat().st_gid}
        dw,de=F['dispatch'](root,fresh,site,role,core,'sqlite',{},[],signed.der,signed.openssl)
        ck(de['family']=='module' and de['source'] is None)
        verify_zip(dw,de['native'],old,{})
        prior=set(root.iterdir())
        reject(lambda:F['dispatch'](root,fresh,site,role,core,'postgresql',{},[],signed.der,signed.openssl))
        ck(set(root.iterdir())==prior and files(site)==original)
        work2,e2=signed.prepare(fresh,None,core)
        ck(e2['archive']==e['archive'] and work2!=work)
        ck(files(site)==original)
        def bad(stage,receipt=None,core_receipt=core,components=None,limits=None):
            before=set(root.iterdir());live=files(site)
            reject(lambda:signed.prepare(stage,receipt,core_receipt,components,limits))
            ck(set(root.iterdir())==before and files(site)==live)
        bad(fresh,core_receipt=dict(core,build=20261209024))
        (site/'index.php').write_bytes(b'changed core without version change');bad(fresh)
        (site/'index.php').write_bytes(F['OLD_FILES']['index.php'])
        bad(fresh,limits=dict(S['DEFAULT_BUDGET'],expanded_bytes=1))
        # An absent source means all owned code and fragment roots are absent,
        # even an empty or orphaned namespace in another installed theme.
        orphan=site/'templates/other/modules'/IDENT;orphan.mkdir(parents=True)
        bad(fresh);orphan.rmdir();put(site,'templates/other/modules/'+IDENT+'/panel.php',b'orphan')
        bad(fresh);shutil.rmtree(orphan)
        for path,raw in old.items(): put(site,path,raw)
        installed_bytes=files(site)
        bad(fresh)
        update=signed.stage(make_offer(new,[(source,old)],'1.1.0',2,steps=STEPS))
        work,e=signed.prepare(update,source,core)
        verify_zip(work,e,new,{PREFIX+'migrations/000002.sql':STEP})
        ck(e['native_from']==1 and e['native_target']==2 and e['native_steps']==STEPS)
        prior=set(root.iterdir())
        reject(lambda:F['dispatch'](root,update,site,role,core,'sqlite',{},[],signed.der,signed.openssl))
        ck(set(root.iterdir())==prior)
        dw,de=F['dispatch'](root,update,site,role,core,'sqlite',
                           {('module',IDENT):source},[],signed.der,signed.openssl)
        ck(de['source']==source)
        verify_zip(dw,de['native'],new,{PREFIX+'migrations/000002.sql':STEP})
        ck(e['old_roots']==e['roots'] and files(site)==installed_bytes)
        # Revalidate every retained signed source and target byte.
        for field,value in (('installed',0),('schema',1),('current','0.9.0'),
                            ('sha256','0'*64),('roots',['modules/other']),('requires',['other']),
                            ('migrations',{}),('files',{}),('api',2)):
            obs=native_observation(e);obs[field]=value
            reject(lambda obs=obs:A['check_native_review'](e,obs))
        (site/PREFIX/'model.php').write_bytes(b'local conflict');bad(update,source)
        (site/PREFIX/'model.php').write_bytes(old[PREFIX+'model.php'])
        (site/PREFIX/'empty').mkdir();bad(update,source);(site/PREFIX/'empty').rmdir()
        bad(update,dict(source,inventory_sha256='0'*64))
        # Same-schema attach changes registration/state. A pure byte patch
        # is prepared but must not be passed off as native attach.
        same=module_files('1.0.1')
        p=signed.stage(make_offer(same,[(source,old)],'1.0.1',1,effect='configuration'))
        w,r=signed.prepare(p,source,core);verify_zip(w,r,same,{})
        ck(r['effect']=='configuration')
        p=signed.stage(make_offer(same,[(source,old)],'1.0.1',1,effect='files-only'))
        w,r=signed.prepare(p,source,core);verify_zip(w,r,same,{})
        ck(r['effect']=='files-only')
        # Migration inputs outside the admitted chain, or claimed persistent
        # migration files, are blocked even when correctly signed.
        bad(signed.stage(make_offer(new,[(source,old)],'1.1.0',2,steps=STEPS,
                                    inputs={'database/migrations/000003.sql':STEP})),source)
        bad(signed.stage(make_offer(new,[(source,old)],'1.1.0',2,steps=STEPS,
                                    native_overrides={'activate':True})),source)
        bad(signed.stage(make_offer(new,[(source,old)],'1.1.0',2,steps=STEPS,
                                    native_overrides={'steps':{'2':'a'*64}})),source)
        bad(signed.stage(make_offer(dict(new,**{PREFIX+'migrations/000002.sql':STEP}),
                                    [(source,old)],'1.1.0',2,steps=STEPS)),source)
        # The catalogue's thematic requirements must actually pin the
        # manifest's requirements and installed receipts.
        pins={'geometry':{'api':1,'min_version':'0.1.0'}}
        themed=module_files('1.0.1',core_blocks=pins,uses=['geometry','database','modules'])
        dep={'family':'block','id':'geometry','api':1,'min_version':'0.1.0','min_build':20261209001}
        p=signed.stage(make_offer(themed,[(source,old)],'1.0.1',1,effect='configuration'))
        bad(p,source)
        p=signed.stage(make_offer(themed,[(source,old)],'1.0.1',1,effect='configuration',requires=[dep]))
        bad(p,source)
        comp={('block','geometry'):F['receipt']('0.1.2',20261209028,{'block':b'geometry'})}
        w,r=signed.prepare(p,source,core,comp);verify_zip(w,r,themed,{})
        obs=native_observation(r);obs['core_blocks']['geometry']['state']='missing'
        reject(lambda:A['check_native_review'](r,obs))
        ck(files(site)==installed_bytes)
        for path in A['roots'](IDENT,old): shutil.rmtree(site/path)
        # Fresh non-SQL storage also registers in the DB; records materialize
        # their shared physical tables, while stateless registration is configuration.
        for storage,effect in (('records','migration'),('none','configuration')):
            target=module_files(storage=storage)
            p=signed.stage(make_offer(target,[(None,{})],'1.0.0',None,effect=effect,storage=storage))
            w,r=signed.prepare(p,None,core);verify_zip(w,r,target,{})
            ck(r['native_from']==0 and r['native_target']==1 and r['storage']==storage)
            bad(signed.stage(make_offer(target,[(None,{})],'1.0.0',None,effect='files-only',storage=storage)))
        # Retained stage mutation cannot survive the shared reopen verification.
        (update/'tree/payload'/PREFIX/'model.php').write_bytes(b'changed')
        bad(update,source)
    print(f'PASS: {n} signed module source, native ZIP, ownership, schema, registration and review boundary assertions.')


def php(site,args,env=None):
    if os.geteuid()==0 or ROOT==site or ROOT in site.parents:
        raise RuntimeError('Non-root disposable native module fixture required')
    env=dict(os.environ) if env is None else env
    env.pop('SKYBRIDGE_MAINTENANCE_DIR',None)
    return subprocess.check_output(['php','-d','opcache.enable_cli=0','-d','display_errors=stderr',*map(str,args)],
                                   cwd=site,env=env,umask=0o077,timeout=180)


def native():
    R=runpy.run_path(str(ROOT/'system/cli/update-agent-package-rehearsal.py'))
    G=runpy.run_path(str(ROOT/'system/cli/update-agent-package-module-data.py'))
    Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-module-rehearsal.py'))
    with tempfile.TemporaryDirectory(prefix='cms-native-module-review-') as name:
        top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site'
        role={'uid':os.geteuid(),'gid':ROOT.stat().st_gid}
        core_files={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,role)}
        core_files['VERSION']=b'0.2a.3-dev\n20261209023\n'
        make_site(site,core_files)
        independent={p:(ROOT/p).read_bytes() for p in R['independent_paths'](ROOT,role)}
        for path,raw in independent.items(): put(site,path,raw)
        put(site,'data/layout.json',b'{"schema":"sps.storage","version":2}\n')
        (site/'data/config').mkdir(mode=0o700)
        core=F['receipt']('0.2a.3-dev',20261209023,core_files,F['schema_of'](core_files))
        seed=r"""
define('DR',$argv[1]);require DR.'/system/install-site.php';
$db=cms_db();
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry','position','astronomy'],
                         'modules'=>['payments','sitemap']]);
cms_transaction($db,static fn(PDO $db)=>sps_install_components_inside($db,$plan,'https://fixture.example.test'));
"""
        php(site,['-r',seed,site])
        signed=Signed(top,root,site)
        def isolated(stage,source,ident=IDENT):
            # Real native CLI, non-root synthetic fixture, not a production
            # isolation adapter. Only the complete disposable candidate is writable.
            snap=root/('snapshot-'+('1' if source is None else '2')*32+'.sqlite3')
            shutil.copyfile(site/Q['DB'],snap);snap.chmod(0o600)
            snapshot={'path':snap.name,'bytes':snap.stat().st_size,'sha256':M['sha'](snap.read_bytes())}
            role={'uid':os.geteuid(),'gid':site.stat().st_gid}
            component_rows=[]
            for path in sorted(R['independent_paths'](site,role)):
                raw=(site/path).read_bytes()
                component_rows.append({'path':path,'bytes':len(raw),'sha256':M['sha'](raw)})
            components={} if source is None else {('module',ident):source}
            original=files(site)
            def execute(trial,action,archive,sha):
                ck(trial.name=='module-trial' and trial.parent.parent==root and trial!=site)
                env=dict(os.environ,SKYBRIDGE_MODULE_PINS=json.dumps({ident:sha}))
                if action=='review':
                    args=[trial/'system/cli/module-package-review.php',archive]
                elif action=='pending':
                    args=[trial/'system/cli/module-package.php','pending']
                elif action=='apply':
                    args=[trial/'system/cli/module-package.php','apply',archive,sha,'--offline']
                else: raise AssertionError('Unexpected rehearsal command')
                return json.loads(php(trial,args,env))
            work,e=Q['rehearsal'](root,stage.name,site,role,core,'sqlite',components,component_rows,
                       snapshot,signed.der,signed.openssl,execute,expected_offer_sha256=M['sha']((stage/'offer.json').read_bytes()))
            ck(e['state']=='ISOLATED_MODULE_REHEARSAL_PASSED' and e['checks']['existing_data_preserved'])
            ck(not e['activation_requested'] and not e['apply_authorized'] and not (work/'module-trial').exists())
            ck(files(site)==original and M['sha'](snap.read_bytes())==snapshot['sha256'])
            snap.unlink()
            return e
        def review(work,e):
            before=files(site)
            result=json.loads(php(site,[site/'system/cli/module-package-review.php',work/'native-module.zip']))
            ck(A['check_native_review'](e,result)['state']=='MODULE_NATIVE_REVIEW_MATCHED')
            ck(files(site)==before)
            return result
        def attach(work,e):
            # Real existing native installer, only on the synthetic copy.
            # The independently derived archive hash is supplied as its pin.
            env=dict(os.environ,SKYBRIDGE_MODULE_PINS=json.dumps({e['id']:e['archive']['sha256']}))
            script=r"""
define('DR',$argv[1]);require DR.'/system/core/module-attach.php';
require DR.'/system/classes/Module.dat';
$db=cms_db();$review=cms_module_zip_review($db,$argv[2],Module::registry());
echo json_encode(cms_module_zip_attach($db,$argv[2],cms_module_zip_offer($review),true),JSON_THROW_ON_ERROR);
"""
            dbpath=site/'data/private/core/site.sqlite3'
            before=work/'fixture-before.sqlite3';after=work/'fixture-after.sqlite3'
            R['D']['no_sidecars'](dbpath)
            shutil.copyfile(dbpath,before);before.chmod(0o600)
            result=json.loads(php(site,['-r',script,site,work/'native-module.zip'],env))
            R['D']['no_sidecars'](dbpath)
            shutil.copyfile(dbpath,after);after.chmod(0o600)
            defaults=json.loads(core_files['system/core/module-defaults.json'])['@core/module-state.dat']
            base=G['base_digest'](e,core_files['system/core/module-store.sql'])
            facts=G['compare_module_data']('sqlite',before,after,e,result,base,defaults,60)
            ck(facts['existing_data_preserved'] and facts['unrelated_schema_preserved'])
            ck(result['id']==e['id'] and result['schema']==e['native_target'])
            before.unlink();after.unlink()
        def observe():
            script=r"""
define('DR',$argv[1]);require DR.'/system/core/db.php';require DR.'/system/classes/Module.dat';
$db=cms_db_open_existing();$row=cms_module_installed($db,$argv[2]);
echo json_encode(['schema'=>(int)$row['version'],'requested'=>Module::requested($argv[2]),
'rows'=>$db->query('SELECT id,label FROM mod_update_fixture__items ORDER BY id')->fetchAll(),
'integrity'=>$db->query('PRAGMA integrity_check')->fetchColumn(),
'foreign_keys'=>$db->query('PRAGMA foreign_key_check')->fetchAll()],JSON_THROW_ON_ERROR);
"""
            return json.loads(php(site,['-r',script,site,IDENT]))
        old=module_files();fresh=signed.stage(make_offer(old,[(None,{})],'1.0.0',1))
        isolated(fresh,None)
        w,e=signed.prepare(fresh,None,core);review(w,e);attach(w,e)
        ck(observe()=={'schema':1,'requested':False,'rows':[],'integrity':'ok','foreign_keys':[]})
        source=e['target']
        role={'uid':os.geteuid(),'gid':site.stat().st_gid}
        A['verify_source'](site,role,IDENT,M['inventory'](F['rows'](old),lambda p:A['module_member'](IDENT,p)))
        php(site,['-r',"define('DR',$argv[1]);require DR.'/system/core/db.php';cms_db()->exec(\"INSERT INTO mod_update_fixture__items VALUES(1,'preserved')\");",site])
        new=module_files('1.1.0',2)
        p=signed.stage(make_offer(new,[(source,old)],'1.1.0',2,steps=STEPS,build=20261210002))
        isolated(p,source)
        w,e=signed.prepare(p,source,core);review(w,e);attach(w,e)
        ck(observe()=={'schema':2,'requested':False,'rows':[{'id':1,'label':'preserved'}],
                       'integrity':'ok','foreign_keys':[]})
        A['verify_source'](site,role,IDENT,M['inventory'](F['rows'](new),lambda p:A['module_member'](IDENT,p)))
        ck(not (site/PREFIX/'migrations').exists())
        ck(all((site/p).read_bytes()==v for p,v in independent.items()))
        # Native read-only review must also reject a stale manifest/DB after
        # the update; the prior signed source can no longer be prepared.
        reject(lambda:signed.prepare(p,source,core))
        # A true code patch must retain even an explicitly enabled module.
        current=e['target']
        enable=r"""
define('DR',$argv[1]);require_once DR.'/system/core/db.php';require_once DR.'/system/core/module-store.php';
$db=cms_db();cms_transaction($db,static function(PDO $db) use($argv) {
    $address=cms_store_address(sps_data_path('config/module-state.dat'));
    $state=json_decode(cms_store_read($address,$db),true,32,JSON_THROW_ON_ERROR);
    $state[$argv[2]]=true;cms_store_write_inside($db,$address,json_encode($state,JSON_THROW_ON_ERROR));
});
"""
        php(site,['-r',enable,site,IDENT])
        patch=module_files('1.1.1',2)
        ps=signed.stage(make_offer(patch,[(current,new)],'1.1.1',2,effect='files-only',build=20261210003))
        result=isolated(ps,current)
        ck(result['checks']['database_unchanged'] and result['checks']['activation_preserved'])
        ck(observe()['requested'] is True and observe()['rows']==[{'id':1,'label':'preserved'}])
        # Fresh records and stateless registration and later same-schema
        # updates must use the same signed rehearsal and preservation gate.
        for storage,ident in (('records','update-records-fixture'),('none','update-none-fixture')):
            first=module_files(storage=storage,ident=ident)
            effect='migration' if storage=='records' else 'configuration'
            first_stage=signed.stage(make_offer(first,[(None,{})],'1.0.0',None,effect=effect,
                                          storage=storage,ident=ident,build=20261210004))
            proof=isolated(first_stage,None,ident)
            w,ev=signed.prepare(first_stage,None,core);review(w,ev);attach(w,ev)
            ck(proof['base_schema_sha256']==G['base_digest'](ev,core_files['system/core/module-store.sql']))
            if storage=='records':
                insert=r"""
define('DR',$argv[1]);require DR.'/system/core/db.php';
$db=cms_db();$db->exec("INSERT INTO mod_update_records_fixture__records(space,record_key,format,payload,updated_at)
 VALUES('module:update-records-fixture','fixture','json','{\"value\":1}',1)");
"""
                php(site,['-r',insert,site])
            second=module_files('1.1.0',storage=storage,ident=ident)
            prior=ev['target']
            second_stage=signed.stage(make_offer(second,[(prior,first)],'1.1.0',None,effect='configuration',
                                           storage=storage,ident=ident,build=20261210005))
            proof=isolated(second_stage,prior,ident)
            w,ev=signed.prepare(second_stage,prior,core);review(w,ev);attach(w,ev)
            ck(proof['checks']['existing_data_preserved'])
            if storage=='records':
                observed=php(site,['-r',"""define('DR',$argv[1]);require DR.'/system/core/db.php';
                    echo cms_db()->query("SELECT payload FROM mod_update_records_fixture__records WHERE record_key='fixture'")->fetchColumn();""",site])
                ck(json.loads(observed)=={'value':1})
    print(f'PASS: {n} real native module ZIP review, SQL/records/stateless installation, migration, files-only rehearsal and data preservation assertions.')


if __name__=='__main__':
    if sys.argv[1:]==[]: contracts()
    elif sys.argv[1:]==['--native']: native()
    else: raise SystemExit('Unexpected fixture option')
