#!/usr/bin/env python3
"""Real signed module attach in an isolated systemd PHP sandbox.

Root CI only. No live service or publication authority. Reuse the existing
signed module fixture and independent data gate for fresh, forward and
files-only transitions, including a rejected destructive migration.
"""
from contextlib import closing
import os
from pathlib import Path
import pwd
import runpy
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import uuid

ROOT=Path(__file__).resolve().parents[1]
Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-module-rehearsal.py'))
F=runpy.run_path(str(ROOT/'tests/update-agent-package-module.py'))
B=runpy.run_path(str(ROOT/'tests/update-agent-package-runtime-fixture.py'))
R,K,S,M,C,I=[Q[n] for n in ('R','K','S','M','C','I')]
DB=Q['DB'];limits=dict(S['DEFAULT_BUDGET'],download_seconds=120)
n=0


def ck(ok,label):
    global n
    if not ok: raise AssertionError(label)
    n+=1


def account(name):
    u=pwd.getpwnam(name)
    return {'uid':u.pw_uid,'gid':u.pw_gid}


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)



def editor_scenarios(site,root,handoff,runtime,rows,isolated,roles,core,independent,signed,php):
    """Run the exact signed configuration handler in actual isolated PHP."""
    V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-vendor-rehearsal.py'))
    VF=runpy.run_path(str(ROOT/'tests/update-agent-package-vendor.py'))
    role=roles['code'];old=VF['editor_package']('jodit','4.21.0')
    for path,raw in old.items(): put(site,path,raw)
    independent.update(old)
    source=F['F']['receipt']('4.21.0',20261210001,old)
    php("""define('DR',$argv[1]);require DR.'/system/core/db.php';require DR.'/system/core/vendor-editor-lifecycle.php';
$db=cms_db();
cms_transaction($db,static function(PDO $db) {
    cms_store_reserve_inside($db);
    cms_store_write_inside($db,cms_vendor_editor_address(),json_encode(['enabled'=>['suneditor','jodit'],
        'fingerprints'=>['jodit'=>str_repeat('a',64)]],JSON_THROW_ON_ERROR));
});""")
    R['D']['no_sidecars'](site/DB)
    installed={('vendor','jodit'):source}
    for ident,version,previous,prior_payload,changed in (
            ('jodit','4.21.1',source,old,True),('suneditor','3.4.3',None,{},False)):
        target=VF['editor_package'](ident,version)
        pair=F['F']['pack']('vendor',ident,target,[(previous,prior_payload)],version,20261210002,
                           None,'configuration','sqlite',native_plan=V['V']['EDITOR_PLAN'])
        stage=signed.stage(pair)
        snap=root/('snapshot-'+uuid.uuid4().hex+'.sqlite3')
        shutil.copyfile(site/DB,snap);snap.chmod(0o600)
        snapshot={'path':snap.name,'bytes':snap.stat().st_size,'sha256':M['sha'](snap.read_bytes())}
        job=root/('package-job-'+uuid.uuid4().hex);job.mkdir(mode=0o700)
        original=F['files'](site)
        with V['VendorRunner'](root,site,handoff,runtime,rows,isolated,roles,limits,family='vendor') as adapter:
            work,proof=V['rehearsal'](root,stage.name,site,role,core,'sqlite',installed,
                F['F']['rows'](independent),snapshot,signed.der,signed.openssl,adapter,
                expected_offer_sha256=M['sha']((stage/'offer.json').read_bytes()),limits=limits,transaction_job=job)
        ck(proof['compatibility']['state']=='EDITOR_NATIVE_REVIEW_MATCHED' and
           proof['checks']['approval_revoked'] is changed and proof['checks']['existing_data_preserved'] and
           not proof['activation_requested'] and not proof['apply_authorized'],'Native editor receipt differs')
        result=job/'vendor-after.sqlite3'
        ck(M['sha'](result.read_bytes())==proof['trial_database_sha256'],'Editor export differs')
        ck(F['files'](site)==original and M['sha'](snap.read_bytes())==snapshot['sha256'],
           'Editor rehearsal changed installed source')
        ck(not list(handoff.iterdir()) and I['verify_runtime'](runtime,rows,limits)==runtime,'Editor handoff or runtime differs')
        with closing(sqlite3.connect(result.as_uri()+'?mode=ro',uri=True)) as db:
            import json
            data=json.loads(db.execute("SELECT payload FROM core_records WHERE space='core' AND record_key='editors.json'").fetchone()[0])
            ck(data['enabled']==['suneditor','jodit'] and
               (('jodit' in data['fingerprints']) is not changed),'Editor selection or approval differs')
        print('NATIVE_SYSTEMD_EDITOR_'+ident.upper()+'=PASS',flush=True)
    print(f'NATIVE_SYSTEMD_EDITOR_CONFIGURATION=PASS checks={n}',flush=True)


def main(prefix,prepared,editors=False):
    ck(os.geteuid()==0,'Disposable root CI required')
    os.umask(0o022)
    builder={'uid':prefix.stat().st_uid,'gid':prefix.stat().st_gid}
    ck(builder['uid']!=0 and builder['gid']!=0,'Unprivileged runtime builder required')
    web=account('www-data');isolated=account('nobody')
    role={'uid':0,'gid':0};roles={'code':role,'database':web,'data':web,'web':web}
    with tempfile.TemporaryDirectory(prefix='cms-module-sandbox-',dir='/run') as name:
        top=Path(name);top.chmod(0o755)
        site=top/'site';site.mkdir(mode=0o755)
        root=top/'private';root.mkdir(mode=0o700)
        handoff=top/'handoff';handoff.mkdir(mode=0o711);handoff.chmod(0o711)
        runtime=top/'runtime';rows=B['import_image'](prepared,runtime,builder,limits)
        ini=top/'php.ini';ini.write_text((runtime/'etc/php.ini').read_text().replace(
            '/usr/lib/skybridge-extensions',str(runtime/'usr/lib/skybridge-extensions')))
        env={'PATH':'/usr/bin:/bin','LANG':'C.UTF-8','PHP_INI_SCAN_DIR':'',
             'LD_LIBRARY_PATH':str(runtime/'usr/lib/skybridge-runtime')}
        def php(script,*args):
            return subprocess.check_output([str(runtime/'usr/bin/php'),'-c',str(ini),
                '-d','opcache.enable_cli=0','-r',script,str(site),*map(str,args)],
                cwd=site,env=env,user=web['uid'],group=web['gid'],extra_groups=[],
                umask=0o077,timeout=120)
        source_role={'uid':ROOT.stat().st_uid,'gid':ROOT.stat().st_gid}
        core_files={p:(ROOT/p).read_bytes() for p in K['core_paths'](ROOT,source_role)}
        core_files['VERSION']=b'0.2a.3-dev\n20261209023\n'
        independent={p:(ROOT/p).read_bytes() for p in R['independent_paths'](ROOT,source_role)}
        for path,raw in {**core_files,**independent}.items(): put(site,path,raw)
        data=site/'data';data.mkdir(mode=0o700)
        put(site,'data/layout.json',b'{"schema":"sps.storage","version":2}\n')
        (data/'config').mkdir(mode=0o700)
        for p in [data,*data.rglob('*')]:
            os.chown(p,web['uid'],web['gid']);p.chmod(0o700 if p.is_dir() else 0o600)
        seed=r"""
define('DR',$argv[1]);require DR.'/system/install-site.php';
$db=cms_db();
$plan=sps_install_choice(['mode'=>'manual','blocks'=>['geometry','position','astronomy'],
                         'modules'=>['payments','sitemap']]);
cms_transaction($db,static function(PDO $db) use($plan) {
    cms_owner_create_inside($db,'fixture-owner@example.test','fixture-password-only');
    sps_install_components_inside($db,$plan,'https://fixture.example.test');
});
cms_query($db,'INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES(?,?,?,?,?)',
          ['rehearsal-fixture','rehearsal@example.test','fixture-hash',1,1]);
"""
        php(seed);R['D']['no_sidecars'](site/DB)
        core=F['F']['receipt']('0.2a.3-dev',20261209023,core_files,F['F']['schema_of'](core_files))
        signed=F['Signed'](top,root,site)
        if editors:
            editor_scenarios(site,root,handoff,runtime,rows,isolated,roles,core,independent,signed,php)
            return
        installed={};payloads={};actions=[]
        def execute(stage,ident,source,*,failed=False):
            actions.clear()
            snap=root/('snapshot-'+uuid.uuid4().hex+'.sqlite3')
            shutil.copyfile(site/DB,snap);snap.chmod(0o600)
            snapshot={'path':snap.name,'bytes':snap.stat().st_size,'sha256':M['sha'](snap.read_bytes())}
            job=root/('package-job-'+uuid.uuid4().hex);job.mkdir(mode=0o700)
            original=F['files'](site)
            try:
                with Q['ModuleRunner'](root,site,handoff,runtime,rows,isolated,roles,limits) as adapter:
                    def invoke(trial,action,archive,pin):
                        actions.append(action)
                        return adapter(trial,action,archive,pin)
                    try:
                        work,proof=Q['rehearsal'](root,stage.name,site,role,core,'sqlite',installed,
                            F['F']['rows'](independent),snapshot,signed.der,signed.openssl,invoke,
                            expected_offer_sha256=M['sha']((stage/'offer.json').read_bytes()),
                            limits=limits,transaction_job=job)
                    except (ValueError,OSError,RuntimeError) as error:
                        if not failed: raise
                        ck('apply' in actions,'Failed migration did not reach isolated apply')
                        ck(not (job/'module-after.sqlite3').exists(),'Failed migration exported a DB')
                        print('NATIVE_MODULE_REJECTED='+type(error).__name__,flush=True)
                        return None,None
                ck(not failed,'Destructive migration unexpectedly accepted')
                ck(proof['checks']['existing_data_preserved'] and not proof['activation_requested']
                   and not proof['apply_authorized'],'Module preservation evidence differs')
                ck((job/'module-after.sqlite3').is_file()==(proof['effect']!='files-only'),
                   'Unexpected module database export')
                ck(not (work/'module-trial').exists(),'Disposable protected trial remained')
                return proof,job
            finally:
                ck(F['files'](site)==original and M['sha'](snap.read_bytes())==snapshot['sha256'],
                   'Isolated module runner changed installed source or recovery snapshot')
                ck(not list(handoff.iterdir()),'Module sandbox workspace remained')
                ck(I['verify_runtime'](runtime,rows,limits)==runtime,'Enrolled runtime changed')
        def publish_fixture(ident,target,proof,job):
            # ONLY for constructing the next synthetic baseline. This is
            # not the protected transaction publisher or a service update.
            for path in set(payloads.get(ident,{}))-set(target): (site/path).unlink()
            for path,raw in target.items(): put(site,path,raw)
            image=job/'module-after.sqlite3'
            if image.exists():
                ck(M['sha'](image.read_bytes())==proof['trial_database_sha256'],'Exported image digest differs')
                shutil.copyfile(image,site/DB)
            installed[('module',ident)]=proof['target']
            independent.update(target);payloads[ident]=target
        def row():
            with closing(sqlite3.connect((site/DB).as_uri()+'?mode=ro',uri=True)) as db:
                ck(db.execute("SELECT login FROM core_accounts WHERE login='rehearsal-fixture'").fetchone()
                   ==('rehearsal-fixture',),'Unrelated account lost')
                return db.execute('SELECT id,label FROM mod_update_fixture__items ORDER BY id').fetchall()
        def step(ident,target,version,schema,effect='migration',storage='sql',steps=None,build=20261210001):
            source=installed.get(('module',ident));old=payloads.get(ident,{})
            stage=signed.stage(F['make_offer'](target,[(source,old)],version,schema,effect=effect,
                       storage=storage,steps=steps,ident=ident,build=build))
            proof,job=execute(stage,ident,source)
            publish_fixture(ident,target,proof,job)
            return proof
        ident=F['IDENT'];old=F['module_files']()
        step(ident,old,'1.0.0',1);ck(row()==[],'Fresh SQL module rows differ')
        php("define('DR',$argv[1]);require DR.'/system/core/db.php';cms_db()->exec(\"INSERT INTO mod_update_fixture__items VALUES(1,'preserved')\");")
        # A correctly signed migration must not rewrite existing user rows.
        bad_sql=F['STEP']+b"UPDATE mod_update_fixture__items SET label='tampered';\n"
        bad_steps={'2':M['sha'](bad_sql)}
        bad=F['module_files']('1.1.0',2,schema_steps=bad_steps)
        stage=signed.stage(F['make_offer'](bad,[(installed[('module',ident)],old)],'1.1.0',2,
                    steps=bad_steps,build=20261210002,inputs={'database/migrations/000002.sql':bad_sql}))
        execute(stage,ident,installed[('module',ident)],failed=True)
        ck(row()==[(1,'preserved')],'Failed migration changed source data')
        new=F['module_files']('1.1.0',2)
        step(ident,new,'1.1.0',2,steps=F['STEPS'],build=20261210002)
        ck(row()==[(1,'preserved')],'Forward SQL migration changed existing rows')
        patch=F['module_files']('1.1.1',2)
        proof=step(ident,patch,'1.1.1',2,effect='files-only',build=20261210003)
        ck(proof['checks']['database_unchanged'] and proof['checks']['activation_preserved'],
           'Files-only module patch changed DB state')
        for storage,ident in (('records','update-records-fixture'),('none','update-none-fixture')):
            effect='migration' if storage=='records' else 'configuration'
            first=F['module_files'](storage=storage,ident=ident)
            step(ident,first,'1.0.0',None,effect=effect,storage=storage,build=20261210004)
        ck(row()==[(1,'preserved')],'Independent module registration changed prior data')
        print(f'NATIVE_SYSTEMD_MODULES=PASS checks={n}',flush=True)


if __name__=='__main__':
    args=sys.argv[1:];editors=args[:1]==['--editors']
    if editors: args=args[1:]
    if len(args)!=2: raise SystemExit('Specify pinned runtime prefix and prepared image')
    main(*(Path(arg).resolve(strict=True) for arg in args),editors=editors)
