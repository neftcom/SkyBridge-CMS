#!/usr/bin/env python3
"""Real filesystem exchange and SQLite with a simulated enrolled host.

No service or production directory is accessed. Inject both recoverable
exceptions and process-like interruption at durable transaction phases.
"""
from contextlib import closing
from copy import deepcopy
import fcntl
import io
import json
import os
from pathlib import Path
import runpy
import shutil
import sqlite3
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
T=runpy.run_path(str(ROOT/'system/cli/update-agent-package-transaction.py'))
A=runpy.run_path(str(ROOT/'system/cli/update-agent-package-application.py'))
V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-view.py'))
R,E,K,S,M,P,C,N=[T[n] for n in ('R','E','K','S','M','P','C','N')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
DB=R['DB']; CHECKPOINT='20261210-100000-'+'a'*16
n=0


def ck(ok):
    global n
    assert ok
    n+=1


class Interrupted(BaseException):
    pass


def reject(fn,errors=(ValueError,OSError,RuntimeError,sqlite3.Error)):
    global n
    try: fn()
    except errors:
        n+=1
    else: raise AssertionError('Invalid transaction accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


def make_database(path):
    path.parent.mkdir(parents=True,exist_ok=True)
    with closing(sqlite3.connect(path)) as db,db:
        db.executescript("""
        PRAGMA user_version=69;
        CREATE TABLE core_accounts(id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT);
        INSERT INTO core_accounts VALUES(1,'fixture');
        CREATE TABLE mod_fixture__data(v ANY) STRICT;
        INSERT INTO mod_fixture__data VALUES('preserve');
        CREATE TABLE core_schema_migrations(version INTEGER PRIMARY KEY, sha256 TEXT, checkpoint_id TEXT);
        CREATE TABLE core_database_updates(checkpoint_id TEXT PRIMARY KEY,plan_id TEXT,source_schema INTEGER,target_schema INTEGER);
        """)
    path.chmod(0o600)


def native_plan(source,target,steps):
    return {'from':source,'target':target,'core':steps or [],
            'modules':{'fixture':{'from':1,'target':1,'storage':'sql','steps':[],'objects':[]}},
            'core_blocks':{'blocks':[],'modules':[],'site_selected':[]},
            'changed':bool(steps),'id':'e'*64}


sql=b'CREATE INDEX core_fixture_idx ON core_accounts(login);'
digest=M['sha'](sql);steps={'70':digest}
schema='system/core/schema-contract.json'
old_files=dict(F['OLD_FILES'],**{schema:M['canonical']({'format':1,'base':69,'target':69,'steps':{},'objects':{}}),
                                  'templates/admin/index.php':b'admin'})
new_files=dict(F['NEW_FILES'],**{schema:old_files[schema],'templates/admin/index.php':b'admin'})
# Add and remove an entire root as well as exchanging populated directories.
old_files['error.php']=b'old error';new_files['account.php']=b'new account'
migration_files=dict(new_files,**{'system/core/db.php':b'<?php const CMS_DB_SCHEMA=70;',
                                   schema:M['canonical']({'format':1,'base':69,'target':70,'steps':steps,'objects':{}})})
old=F['receipt']('0.2a.3-dev',20261209023,old_files,69)
components={'modules/fixture/module.json':b'fixture','vendor/.htaccess':b'deny',
            'system/core/service-blocks/fixture/service.php':b'block',
            'templates/base-minimal/template.json':b'theme',
            'templates/admin/modules/fixture/panel.php':b'panel'}
privileged={'system/cli/update-agent.py':b'agent must not change',
            'system/cli/update-agent-executor.py':b'executor must not change'}
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')


def version(site):
    with closing(sqlite3.connect(site/DB)) as db:
        return db.execute('PRAGMA user_version').fetchone()[0]


def migrate(site,update):
    ck((update/'core/000070.sql').read_bytes()==sql)
    with closing(sqlite3.connect(site/DB)) as db,db:
        db.execute(sql.decode());db.execute('PRAGMA user_version=70')
        db.execute('INSERT INTO core_schema_migrations VALUES(70,?,?)',(digest,CHECKPOINT))
        db.execute('INSERT INTO core_database_updates VALUES(?,?,69,70)',(CHECKPOINT,'e'*64))
    return {'status':'UPDATED','schema':70,'checkpoint':CHECKPOINT}


def runner(dest,args,update):
    op=args[0];source=version(dest)
    target=70 if b'=70' in (dest/'system/core/db.php').read_bytes() else 69
    if op=='runtime': return {'release_ready':True}
    if op=='plan': return native_plan(source,target,steps if source!=target else {})
    if op=='check':
        return {'version':source,'full':True,'schema':True,'integrity':True,'foreign_keys':True,
                'modules':{'invalid':0,'pending':0,'unavailable':0},
                'smoke':{'checks':{k:{'state':'ok','failed':0,'skipped':0} for k in
                           ('pages','materials','navigation','placements','files','scheduler')}}}
    if op=='apply': return migrate(dest,update)
    if op=='verify': return {'id':CHECKPOINT,'plan':native_plan(69,70,steps),'database':{'schema':69}}
    raise AssertionError('Unexpected fixture command')


class Host:
    def __init__(self,site,state,mode):
        self.site=site;self.state=state;self.mode=mode;self.baseline=old
        self.running=True;self.restores=0;self.applications=0;self.admissions=0
        self.engine='postgresql' if mode=='wrong-backend' else 'sqlite'

    def inspect(self):
        ck(self.site.resolve()==self.site and self.state.resolve()==self.state)

    def admit_unified(self): return self.mode!='no-admission'

    def database_backend(self): return self.engine

    def recover_host_workspaces(self):
        return True

    def close_rehearsal(self,runner):
        ck(callable(runner))

    def revalidate_package(self,stage_id,installed,offer_sha):
        self.admissions+=1
        ck(installed==old and P['digest'](offer_sha))
        return not (self.mode=='catalogue-drift' and self.admissions==3)

    def guard(self,unit):
        return T['package_guard'](self.state,self.site,unit,'fpm.service')

    def active_units(self):
        ck(self.running)
        return ['fpm.service','writer.service']

    def stop_units(self,active):
        ck(active==['fpm.service','writer.service'] and not self.guard('writer.service'))
        self.running=False

    def idle(self,site): ck(site==self.site and not self.running)

    def current(self,site,schema):
        ck(site==self.site and version(site)==schema)
        with closing(sqlite3.connect(site/DB)) as db:
            ck(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)])

    def snapshot(self,site,dest):
        ck(site==self.site and not self.guard('writer.service'))
        with dest.open('xb') as f: f.write((site/DB).read_bytes())
        dest.chmod(0o600)
        if self.mode=='snapshot-crash':
            self.mode='ok';raise Interrupted()

    def migrate_core(self,site,work,selected,source,target,plan_id,limits):
        ck(selected==steps and source==69 and target==70 and plan_id=='e'*64)
        return self.cli(site,'apply',plan_id,'--offline',update_root=work/'update')

    def cli(self,site,*args,update_root=None):
        ck(site==self.site and not self.running)
        if args[0]=='apply':
            self.applications+=1
            r=migrate(site,update_root)
            if self.mode=='migration-crash':
                self.mode='ok';raise Interrupted()
            return r
        if args[0]=='verify':
            return {'id':CHECKPOINT,'plan':native_plan(69,70,steps),'database':{'schema':69}}
        raise AssertionError('Unexpected protected CLI operation')

    def restore(self,site,backup,sha):
        ck(site==self.site and not self.running and E['digest'](backup)==sha)
        shutil.copyfile(backup,site/DB);self.restores+=1

    def start_fpm(self): ck(self.guard('fpm.service'))

    def probe(self,site,target):
        ck(site==self.site and self.guard('fpm.service') and not self.guard('writer.service'))
        if self.mode=='probe-fail':
            raise RuntimeError('Fixture FPM probe failed')
        if self.mode in ('patch-write','migration-write'):
            with closing(sqlite3.connect(site/DB)) as db,db:
                db.execute("UPDATE mod_fixture__data SET v='unexpected'")

    def publish_core(self,receipt,journal):
        ck(journal['phase'] in ('committed','restored'))
        self.baseline=receipt
        if self.mode=='commit-crash':
            self.mode='ok';raise Interrupted()

    def start_units(self,active):
        ck(active==['fpm.service','writer.service'] and self.guard('writer.service'))
        self.running=True


def scenario(mode,migration=False,coordinated=False):
    with tempfile.TemporaryDirectory(prefix='cms-protected-transaction-') as name:
        top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
        role={'uid':os.geteuid(),'gid':site.stat().st_gid}
        for path,raw in {**old_files,**components,**privileged}.items(): put(site,path,raw)
        put(site,'data/media/private.bin',b'live media sentinel')
        make_database(site/DB);before=files(site);db_bytes=(site/DB).read_bytes()
        key=top/'release.key';pub=top/'release.pub'
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        key.chmod(0o600)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        der=C['read_ed25519_public'](pub,openssl)
        if migration:
            target=migration_files
            raw,archive=F['pack']('core-full','core',target,[(old,old_files)],'0.2a.3-dev',20261210001,
                                  70,'migration','sqlite',native_plan={'format':N['FORMAT'],'steps':steps},
                                  migrations={'database/migrations/000070.sql':sql})
        else:
            target=new_files
            raw,archive=F['pack']('core-cumulative','core',target,[(old,old_files)],'0.2a.3-dev',20261210001,69)
        def sign(message):
            msg=top/'message';sig=top/'signature';msg.write_bytes(message)
            subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
            return sig.read_bytes()
        def catalogue(generation,*messages):
            record=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
                'offers':[{'record':message.hex(),'signature':sign(message).hex()} for message in messages]})
            return record,sign(record)
        host=Host(site,root,mode);profile={'site':str(site),'state':str(root),'roles':{'code':role}}
        if coordinated:
            app=A['CoreApplication'](profile,host);tx=app.tx;cat=catalogue(1,raw)
            prepared,_=app.preparation.prepare(*cat,der,openssl,old,'sqlite',{},F['rows'](components),
                'core-full' if migration else 'core-cumulative','core',M['sha'](raw),
                open_stream=lambda url:io.BytesIO(archive))
            operation=prepared['id']
            ck(app.status(operation)['state']=='not_started' and files(site)==before)
            p=root/prepared['stage']
        else:
            p=S['prepare'](raw,sign(raw),der,openssl,root,site,open_stream=lambda url:io.BytesIO(archive))[0]
            tx=T['Transaction'](profile,host)
        def apply(rows=None,source=old,current=None):
            if coordinated:
                return app.apply(operation,*(cat if current is None else current),der,openssl,source,'sqlite',{},
                    F['rows'](components),F['rows'](privileged) if rows is None else rows,runner)
            return tx.apply(p.name,old,der,openssl,F['rows'](components),
                            F['rows'](privileged) if rows is None else rows,runner)
        if coordinated and mode=='selection-drift':
            newer=deepcopy(P['parse_offer'](raw));newer['target']['build']=20261210002
            newer['artifact']['file']=P['artifact_path'](newer)
            reject(lambda:apply(current=catalogue(2,raw,M['canonical'](newer))))
            reject(apply) # The accepted generation cannot be rolled back.
            ck(app.status(operation)['state']=='not_started' and not tx.pending.exists() and files(site)==before)
            return
        if coordinated and mode=='preparation-tamper':
            path=root/prepared['work']/'native-inputs.json'
            native=C['decode'](path.read_bytes());native['core_steps']={'70':'a'*64}
            E['atomic'](path,native)
            reject(apply)
            ck(app.status(operation)['state']=='not_started' and not tx.pending.exists() and files(site)==before)
            return
        if coordinated:
            reject(lambda:apply(source=dict(old,build=20261209024)))
            ck(files(site)==before and app.status(operation)['state']=='not_started')
        if mode=='locked':
            fd=os.open(root/'agent.lock',os.O_CREAT|os.O_RDWR,0o600)
            try:
                fcntl.flock(fd,fcntl.LOCK_EX|fcntl.LOCK_NB);reject(apply)
            finally: os.close(fd)
            ck(files(site)==before and not tx.pending.exists());return
        if mode=='legacy-pending':
            E['atomic'](root/'pending.json',{'phase':'switching'});reject(apply)
            ck(files(site)==before and not tx.pending.exists());return
        if mode=='privileged-missing':
            reject(lambda:apply([]));ck(files(site)==before and not tx.pending.exists());return
        if mode=='unknown-root-member':
            put(site,'system/cli/nested/update-agent.py',b'unknown')
            reject(apply);ck(not tx.pending.exists() and host.running);return
        if mode=='foreign-fence':
            E['atomic'](tx.fence,{'job':'f'*32},0o644);reject(apply)
            ck(tx.fence.exists() and not tx.pending.exists());return
        if mode=='bad-guard':
            E['atomic'](tx.pending,{'format':'bad','phase':'committed'})
            ck(not host.guard('writer.service') and not host.guard('fpm.service'));return
        if mode=='wrong-backend':
            reject(apply);ck(files(site)==before and host.running and not tx.pending.exists());return
        if mode in ('switch-crash','legacy-checkpoint'):
            switch=E['switch']
            def interrupted(a,b,entries,forward):
                ck(forward);switch(a,b,entries[:1],True);raise Interrupted()
            E['switch']=interrupted
            try: reject(apply,(Interrupted,))
            finally: E['switch']=switch
        elif mode in ('snapshot-crash','migration-crash','commit-crash'):
            reject(apply,(Interrupted,))
        elif mode=='ok':
            result=apply();ck(result['status']=='ACCEPTED')
        else:
            reject(apply)
        if mode in ('switch-crash','legacy-checkpoint','snapshot-crash','migration-crash','commit-crash'):
            j=T['protected_record'](tx.pending)
            ck(j is not None)
            if mode!='commit-crash': ck(not host.guard('writer.service'))
            if mode=='switch-crash':
                job,_=tx.paths(j);checkpoint=j['database_checkpoint']
                ck(checkpoint['backend']=='sqlite' and checkpoint['operation_id']==j['id'] and
                   checkpoint['offer_sha256']==j['offer_sha256'] and
                   checkpoint['members'][0]['sha256']==j['backup_sha'])
                interrupted_files=files(site);backup=job/'before.sqlite3';original=backup.read_bytes()
                backup.write_bytes(b'changed')
                reject(tx.recover)
                ck(tx.pending.exists() and tx.fence.exists() and files(site)==interrupted_files and not host.running)
                backup.write_bytes(original)
                host.engine='postgresql'
                reject(tx.recover)
                ck(tx.pending.exists() and tx.fence.exists() and files(site)==interrupted_files)
                host.engine='sqlite'
            if mode=='legacy-checkpoint':
                # Recovery of an actual interrupted old-format transaction.
                j.pop('database_backend');j.pop('database_checkpoint')
                E['atomic'](tx.pending,j)
            if coordinated:
                ck(app.status(operation)['state']=='recovery_required')
                app.recover();app.recover()
            else:
                tx.recover();tx.recover() # Recovery must be idempotent.
        ck(not tx.pending.exists() and not tx.fence.exists() and host.running)
        accepted=mode in ('ok','commit-crash')
        if accepted:
            ck(host.baseline==P['parse_offer'](raw)['target'])
            actual=files(site)
            ck({k:v for k,v in actual.items() if not k.startswith('data/')}=={**target,**components,**privileged})
            ck(version(site)==(70 if migration else 69))
            ck(host.restores==0 and host.applications==int(migration))
            if not migration: ck((site/DB).read_bytes()==db_bytes)
        else:
            ck(host.baseline==old and files(site)==before)
            ck(host.restores==int(mode in ('migration-crash','patch-write','migration-write') or
                                  (mode=='probe-fail' and migration)))
        for job in root.glob('package-job-*'):
            receipt=json.loads((job/'receipt.json').read_bytes())
            ck(receipt['state']==('accepted' if accepted else 'rolled_back'))
            ck(not (job/'comparison.sqlite3').exists())
            if receipt['backup_sha256'] is not None:
                ck((job/'before.sqlite3').read_bytes()==db_bytes)
                if mode!='legacy-checkpoint':
                    cp=receipt['database_checkpoint'];ck(cp['backend']==receipt['database_backend']=='sqlite' and
                       cp['members'][0]['sha256']==receipt['backup_sha256'])
        ck(not list(root.glob('snapshot-*.sqlite3')))
        if coordinated:
            outcome=app.status(operation)
            ck(outcome['state']==('accepted' if accepted else 'rolled_back'))
            overview=V['overview'](profile,host.baseline,'sqlite',{})
            ck(overview['state']=='ready' and overview['history']['rows'][0]['operation']==operation and
               overview['history']['rows'][0]['state']==outcome['state'] and not overview['apply_authorized'])
            receipt=json.loads((root/('package-job-'+operation)/'receipt.json').read_bytes())
            ck(receipt['preparation_evidence_sha256']==prepared['evidence_sha256'] and receipt['offer_sha256']==M['sha'](raw))
            after=files(site);reject(apply);ck(files(site)==after and app.status(operation)==outcome)



if __name__=='__main__':
    for mode in ('ok','locked','legacy-pending','privileged-missing','unknown-root-member','foreign-fence','bad-guard',
                 'no-admission','catalogue-drift','probe-fail','patch-write','snapshot-crash','switch-crash','commit-crash',
                 'wrong-backend','legacy-checkpoint'):
        scenario(mode)
    for mode in ('ok','probe-fail','migration-write','migration-crash','commit-crash'):
        scenario(mode,True)
    print(f'PASS: {n} protected transaction, actual root exchange, shared lock, rollback, snapshot and crash replay assertions (simulated host).')
    previous=n
    for mode in ('ok','selection-drift','preparation-tamper','catalogue-drift','probe-fail','snapshot-crash','commit-crash'):
        scenario(mode,coordinated=True)
    for mode in ('ok','probe-fail','migration-crash','commit-crash'):
        scenario(mode,True,True)
    print(f'PASS: {n-previous} coordinated signed core application, stale admission, linked result and recovery assertions (simulated host).')
