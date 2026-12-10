#!/usr/bin/env python3
"""Real SQLite snapshot preservation tests, not a second migration executor."""
from contextlib import closing
from copy import deepcopy
import hashlib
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
G=runpy.run_path(str(ROOT/'system/cli/update-agent-package-module-data.py'))
D=G['D'];n=0
IDENT='fixture-update';PREFIX='mod_fixture_update__'
DDL='CREATE TABLE '+PREFIX+'items(id INTEGER PRIMARY KEY AUTOINCREMENT, value ANY) STRICT;'
INDEX='CREATE INDEX '+PREFIX+'value ON '+PREFIX+'items(value);'
BASE=hashlib.sha256(DDL.encode()).hexdigest();STEP=hashlib.sha256(INDEX.encode()).hexdigest()
TX='a'*32;ARCHIVE='b'*64;DEFAULT='{"other":true}'
ROOTS=['modules/'+IDENT]


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,sqlite3.Error,OSError,KeyError,TypeError):
        n+=1
    else: raise AssertionError('Unexpected module database effect accepted')


def evidence(start,target,storage='sql'):
    chain={'2':STEP} if target==2 else {}
    return {'state':'MODULE_NATIVE_INPUTS_PREPARED_NOT_REVIEWED','id':IDENT,
            'source':{'version':'1.0.0'} if start else None,'target':{'version':'1.1.0'},
            'native_base':1,'native_from':start,'native_target':target,'native_chain':chain,
            'native_steps':chain if start==1 and target==2 else {},
            'storage':storage,'base_sql_sha256':BASE if storage=='sql' else None,
            'backend':'sqlite','effect':'migration' if start<target and storage!='none' else 'configuration',
            'core':{'schema':69},'archive':{'sha256':ARCHIVE},'old_roots':ROOTS if start else [],
            'roots':ROOTS,'activation_requested':False,'apply_authorized':False}


def receipt(e):
    return {'transaction':TX,'database':True,'id':IDENT,'from_schema':e['native_from'],
            'schema':e['native_target'],'version':e['target']['version'],
            'previous':e['source']['version'] if e['source'] else None,'sha256':ARCHIVE,
            'roots':{r:{'old':r in e['old_roots'],'new':r in e['roots']} for r in e['roots']}}


def register_objects(db):
    db.execute('DELETE FROM core_module_objects WHERE module_id=?',(IDENT,))
    for name,kind,sql in db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,?)=?",
                                    (len(PREFIX),PREFIX)).fetchall():
        db.execute('INSERT INTO core_module_objects VALUES(?,?,?,?)',
                   (name,IDENT,kind,hashlib.sha256(sql.encode()).hexdigest()))


def baseline(path,start,storage='sql',has_state=True):
    with closing(sqlite3.connect(path)) as db,db:
        db.executescript("""
        PRAGMA user_version=69;
        CREATE TABLE core_accounts(id INTEGER PRIMARY KEY, login TEXT) STRICT;
        INSERT INTO core_accounts VALUES(1,'account');
        CREATE TABLE core_user_sessions(id TEXT PRIMARY KEY, account_id INTEGER) STRICT;
        INSERT INTO core_user_sessions VALUES('session',1);
        CREATE TABLE core_module_schema(module_id TEXT PRIMARY KEY,table_prefix TEXT NOT NULL UNIQUE,
          storage TEXT NOT NULL,version INTEGER NOT NULL,updated_at INTEGER NOT NULL) STRICT;
        CREATE TABLE core_module_migrations(module_id TEXT NOT NULL,version INTEGER NOT NULL,
          sha256 TEXT NOT NULL,applied_at INTEGER NOT NULL,PRIMARY KEY(module_id,version)) STRICT,WITHOUT ROWID;
        CREATE TABLE core_module_objects(name TEXT PRIMARY KEY,module_id TEXT NOT NULL,
          object_type TEXT NOT NULL,sha256 TEXT NOT NULL) STRICT;
        CREATE TABLE core_records(space TEXT NOT NULL,record_key TEXT NOT NULL,format TEXT NOT NULL,
          payload TEXT NOT NULL,revision INTEGER NOT NULL DEFAULT 1,updated_at INTEGER NOT NULL,
          PRIMARY KEY(space,record_key)) STRICT,WITHOUT ROWID;
        CREATE TABLE core_record_rows(space TEXT,record_key TEXT,item_id TEXT,position INTEGER,fields_json TEXT);
        CREATE TABLE core_operation_events(event_id INTEGER PRIMARY KEY AUTOINCREMENT,kind TEXT NOT NULL,
          actor_id INTEGER,subject TEXT NOT NULL,revision INTEGER NOT NULL,occurred_at INTEGER NOT NULL,
          detail_json TEXT NOT NULL DEFAULT '{}',domain TEXT GENERATED ALWAYS AS ('core') VIRTUAL) STRICT;
        INSERT INTO core_operation_events(kind,subject,revision,occurred_at) VALUES('fixture.old','old',1,1);
        CREATE TABLE mod_other__data(id INTEGER PRIMARY KEY AUTOINCREMENT,value ANY) STRICT;
        INSERT INTO mod_other__data VALUES(1,'other');
        INSERT INTO core_module_schema VALUES('other','mod_other__','sql',1,1);
        INSERT INTO core_records VALUES('core','config.dat','json','{}',1,1);
        """)
        if has_state:
            db.execute("INSERT INTO core_records VALUES('core','module-state.dat','json',?,1,1)",(DEFAULT,))
        if start:
            db.execute(DDL)
            db.execute('INSERT INTO '+PREFIX+'items(value) VALUES(1),(1.0),(X\'31\'),(\'1\'),(NULL),(\'duplicate\'),(\'duplicate\')')
            db.execute('INSERT INTO core_module_schema VALUES(?,?,?,?,?)',(IDENT,PREFIX,storage,1,1))
            db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)',(IDENT,1,BASE,1))
            register_objects(db)
    path.chmod(0o600)


def native_effects(before,after,e):
    shutil.copyfile(before,after);after.chmod(0o600)
    start,target=e['native_from'],e['native_target'];storage=e['storage']
    digest=BASE if storage=='sql' else hashlib.sha256(b'').hexdigest()
    with closing(sqlite3.connect(after)) as db,db:
        if start==0:
            db.execute('INSERT INTO core_module_schema VALUES(?,?,?,?,?)',(IDENT,PREFIX,storage,1,2))
            db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)',(IDENT,1,digest,2))
            if storage=='sql': db.execute(DDL)
        if target==2:
            db.execute(INDEX)
            db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)',(IDENT,2,STEP,2))
            db.execute('UPDATE core_module_schema SET version=2,updated_at=2 WHERE module_id=?',(IDENT,))
        register_objects(db)
        db.execute("INSERT INTO core_records VALUES('core','module-state.dat','json',?,1,2) "
                   "ON CONFLICT(space,record_key) DO UPDATE SET payload=excluded.payload,"
                   "revision=core_records.revision+1,updated_at=excluded.updated_at",
                   (json.dumps({'other':True,IDENT:False}),))
        db.execute("INSERT INTO core_operation_events(kind,subject,revision,occurred_at) "
                   "VALUES('module.package.committed',?,?,2)",(TX,target))
    return digest


with tempfile.TemporaryDirectory(prefix='cms-module-data-') as name:
    root=Path(name)
    for start,target,storage,has_state in ((0,1,'sql',False),(0,1,'none',True),(1,1,'sql',True),(1,2,'sql',True)):
        before=root/'before.sqlite3';after=root/'after.sqlite3'
        before.unlink(missing_ok=True);after.unlink(missing_ok=True)
        baseline(before,start,storage,has_state)
        e=evidence(start,target,storage);r=receipt(e)
        digest=native_effects(before,after,e)
        original=before.read_bytes();correct=after.read_bytes()
        def verify(ev=e,rec=r,base=digest,backend='sqlite'):
            return G['compare_module_data'](backend,before,after,ev,rec,base,DEFAULT,20)
        result=verify()
        ck(result['existing_data_preserved'] and result['module_registration_verified'] and
           not result['activation_requested'] and not result['apply_authorized'])
        ck(before.read_bytes()==original and after.read_bytes()==correct)
        reject(lambda:verify(backend='postgresql'))
        pg=dict(e,backend='postgresql')
        reject(lambda:verify(ev=pg,backend='postgresql'))
        reject(lambda:verify(rec=dict(r,sha256='0'*64)))
        reject(lambda:verify(rec=dict(r,transaction='c'*32)))
        reject(lambda:verify(ev=dict(e,apply_authorized=True)))
        reject(lambda:verify(ev=dict(e,effect='files-only')))
        def mutate(sql,args=()):
            after.write_bytes(correct)
            with closing(sqlite3.connect(after)) as db,db: db.execute(sql,args)
            reject(verify)
            ck(before.read_bytes()==original)
        mutate("UPDATE core_accounts SET login='changed'")
        mutate("DELETE FROM core_user_sessions")
        mutate("UPDATE mod_other__data SET value='changed'")
        mutate("CREATE INDEX mod_other__unexpected ON mod_other__data(value)")
        mutate("CREATE TABLE unexpected_data(id INTEGER)")
        mutate("UPDATE core_module_schema SET updated_at=7 WHERE module_id='other'")
        mutate("UPDATE core_module_migrations SET sha256=? WHERE module_id=?",('0'*64,IDENT))
        mutate("UPDATE core_records SET payload=? WHERE record_key='module-state.dat'",
               (json.dumps({'other':False,IDENT:False}),))
        mutate("UPDATE core_records SET payload=? WHERE record_key='module-state.dat'",
               (json.dumps({'other':True,IDENT:True}),))
        mutate("UPDATE core_records SET payload=? WHERE record_key='module-state.dat'",
               ('{"other":true,"other":true,"'+IDENT+'":false}',))
        mutate("UPDATE core_records SET revision=revision+1 WHERE record_key='module-state.dat'")
        mutate("INSERT INTO core_operation_events(kind,subject,revision,occurred_at) VALUES('fixture.extra','unexpected',1,2)")
        mutate("UPDATE sqlite_sequence SET seq=seq+1 WHERE name='mod_other__data'")
        if storage=='sql':
            mutate("INSERT INTO "+PREFIX+"items(value) VALUES('seeded')")
            mutate("CREATE INDEX "+PREFIX+"unregistered ON "+PREFIX+"items(value)")
        if start:
            mutate("UPDATE "+PREFIX+"items SET value=1 WHERE typeof(value)='real'")
            mutate("DELETE FROM "+PREFIX+"items WHERE id=7")
            mutate("ALTER TABLE "+PREFIX+"items DROP COLUMN value") if target==1 else None
        after.write_bytes(correct)
        ck(verify()['backend']=='sqlite')
print(f'PASS: {n} independent module data, exact lifecycle receipt, storage type, ownership and backend admission assertions.')


# Signed rehearsal on the complete independently enrolled code composition.
# Native effects are simulated here; --native in the module suite invokes
# the actual PHP installer on an unprivileged disposable site.
Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-module-rehearsal.py'))
K,S,M,P,C=[Q[x] for x in ('K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
R=Q['R']
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
previous=n
with tempfile.TemporaryDirectory(prefix='cms-module-rehearsal-') as name:
    top=Path(name);root=top/'private';root.mkdir(mode=0o700)
    site=top/'site';site.mkdir(mode=0o700)
    core_files=dict(F['OLD_FILES'],**{'templates/admin/index.php':b'admin',
                  'system/core/module-defaults.json':M['canonical']({'@core/module-state.dat':DEFAULT})})
    retained={'modules/other/module.json':b'other', 'templates/base-minimal/template.json':b'theme',
              'templates/admin/modules/other/panel.php':b'other panel','vendor/other/file':b'vendor'}
    panel='templates/admin/modules/'+IDENT+'/panel.php'
    prefix='modules/'+IDENT+'/'
    def payload(version,schema):
        contract={'id':IDENT,'version':version,'api':1,'storage':'sql','schema_version':schema,
                  'requires':[],'template_files':[panel]}
        result={prefix+'schema.sql':DDL.encode(),panel:version.encode()}
        if schema==2:
            contract['schema_steps']={'2':STEP};result[prefix+'schema-current.sql']=(DDL+INDEX).encode()
        result[prefix+'module.json']=M['canonical'](contract)
        return result
    old=payload('1.0.0',1);new=payload('1.1.0',2)
    for path,raw in {**core_files,**retained,**old}.items():
        p=site/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
    live=site/'data/private/core/site.sqlite3';live.parent.mkdir(parents=True)
    live.write_bytes(b'Never open the live database')
    snapshot=root/('snapshot-'+'f'*32+'.sqlite3');baseline(snapshot,1)
    snap={'path':snapshot.name,'bytes':snapshot.stat().st_size,'sha256':M['sha'](snapshot.read_bytes())}
    core=F['receipt']('0.2a.3-dev',20261209023,core_files,69)
    source=F['receipt']('1.0.0',20261209025,old,1)
    raw,archive=F['pack']('module',IDENT,new,[(source,old)],'1.1.0',20261210001,2,'migration','sqlite',
        native_plan={'format':Q['A']['FORMAT'],'storage':'sql','steps':{'2':STEP},'activate':False},
        migrations={'database/migrations/000002.sql':INDEX.encode()})
    key=top/'release.key';pub=top/'release.pub';msg=top/'message';sig=top/'signature'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl);msg.write_bytes(raw)
    subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
    stage,_=S['prepare'](raw,sig.read_bytes(),der,openssl,root,site,open_stream=lambda url:io.BytesIO(archive))
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    selected={('module',IDENT):source};rows=F['rows']({**retained,**old})
    initial={p.relative_to(site).as_posix():p.read_bytes() for p in site.rglob('*') if p.is_file()}
    def runner(mode):
        calls=[]
        def execute(trial,action,zip_path,sha):
            calls.append(action)
            ck(trial.name=='module-trial' and trial.parent.parent==root and zip_path.parent==trial.parent)
            ev=C['decode']((trial.parent/'module-review.json').read_bytes())
            ck(sha==ev['archive']['sha256'])
            if action=='pending':
                return {'pending':[IDENT] if mode=='pending' else []}
            if action=='review':
                if mode=='review-write': (trial/panel).write_bytes(b'changed')
                current=C['decode']((trial/prefix/'module.json').read_bytes())['version']
                return {'id':IDENT,'version':ev['target']['version'],'current':current,
                    'api':1,'schema':ev['native_target'],'installed':ev['native_from'],'requires':[],'core_blocks':[],
                    'files':ev['archive']['files'],'roots':ev['roots'],
                    'migrations':{v:{'member':prefix+'migrations/'+f'{int(v):06d}.sql','sha256':h}
                                  for v,h in ev['native_steps'].items()},
                    'sha256':sha if mode!='review-digest' else '0'*64}
            ck(action=='apply')
            for path,b in new.items():
                p=trial/path;p.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
                p.write_bytes(b);p.chmod(0o600)
            db=trial/Q['DB'];native_effects(snapshot,db,ev)
            if mode=='data-write':
                with closing(sqlite3.connect(db)) as conn,conn:
                    conn.execute("UPDATE mod_other__data SET value='changed'")
            if mode=='foreign-code': (trial/'modules/other/module.json').write_bytes(b'changed')
            return receipt(ev)
        return execute,calls
    def rehearse(execute,**kw):
        return Q['rehearsal'](root,kw.get('stage',stage).name,site,role,core,kw.get('backend','sqlite'),selected,
                kw.get('rows',rows),snap,der,openssl,execute,expected_offer_sha256=kw.get('digest',M['sha'](raw)))
    def patch_stage(target,build):
        message,bundle=F['pack']('module',IDENT,target,[(source,old)],'1.0.1',build,1)
        msg.write_bytes(message)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        p,_=S['prepare'](message,sig.read_bytes(),der,openssl,root,site,open_stream=lambda url:io.BytesIO(bundle))
        return p,M['sha'](message)
    # Native receipt fixture uses a fixed hash; match the admitted archive in
    # the fixture response, not in the database-derived transition rules.
    original_receipt=receipt
    def receipt(ev):
        return {**original_receipt(ev),'sha256':ev['archive']['sha256'],
                'roots':{r:{'old':r in ev['old_roots'],'new':r in ev['roots']} for r in ev['roots']}}
    execute,calls=runner('ok');work,e=rehearse(execute)
    ck(calls==['pending','review','apply','pending'] and e['state']=='ISOLATED_MODULE_REHEARSAL_PASSED')
    ck(e['checks']['existing_data_preserved'] and not e['apply_authorized'] and not (work/'module-trial').exists())
    ck(e['snapshot_sha256']==snap['sha256'] and e['candidate_inventory_sha256']==M['inventory_digest'](
        M['inventory'](F['rows']({**core_files,**retained,**new}),lambda p:p)))
    ck(C['decode']((work/'module-rehearsal.json').read_bytes())==e)
    for mode in ('pending','review-write','review-digest','data-write','foreign-code'):
        execute,calls=runner(mode);prior=set(root.iterdir());reject(lambda:rehearse(execute))
        ck(set(root.iterdir())==prior)
        ck(calls[-1] in ('pending','review','apply'))
    execute,calls=runner('ok')
    reject(lambda:rehearse(execute,backend='postgresql'))
    reject(lambda:rehearse(execute,digest='0'*64))
    reject(lambda:rehearse(execute,rows=F['rows'](old)))
    ck(not calls and snapshot.read_bytes() and M['sha'](snapshot.read_bytes())==snap['sha256'])
    patch=payload('1.0.1',1)
    ps,pin=patch_stage(patch,20261210003)
    execute,calls=runner('ok');work,e=rehearse(execute,stage=ps,digest=pin)
    ck(calls==['pending','review','review','pending'] and e['effect']=='files-only')
    ck(e['checks']['database_unchanged'] and e['checks']['activation_preserved'] and
       e['trial_database_sha256']==snap['sha256'] and not (work/'module-trial').exists())
    # SQL changes fail already at signed archive admission. Behavioral
    # manifest changes are additionally rejected before native rehearsal.
    prior=set(root.iterdir())
    reject(lambda:patch_stage(dict(patch,**{prefix+'schema.sql':DDL.encode()+b'-- changed'}),20261210004))
    ck(set(root.iterdir())==prior)
    invalid=dict(patch,**{prefix+'module.json':M['canonical'](
                 dict(C['decode'](patch[prefix+'module.json']),uses=['database']))})
    ps,pin=patch_stage(invalid,20261210005)
    execute,calls=runner('ok');prior=set(root.iterdir())
    reject(lambda:rehearse(execute,stage=ps,digest=pin));ck(not calls and set(root.iterdir())==prior)
    ck({p.relative_to(site).as_posix():p.read_bytes() for p in site.rglob('*') if p.is_file()}==initial)
print(f'PASS: {n-previous} signed isolated module rehearsal, exact composition, preservation and failure cleanup assertions (simulated native runner).')
previous=n
# The preceding fixture supplies deterministic signed payloads and native
# effects. Use new sites and jobs for each transaction; no production host.
A=runpy.run_path(str(ROOT/'system/cli/update-agent-package-application.py'))
T,E=A['T'],A['E']


class Interrupted(BaseException):
    pass


class Host:
    def __init__(self,site,state,mode,source):
        self.site=site;self.state=state;self.mode=mode;self.source=source
        self.module=source;self.running=True;self.installs=0;self.restores=0
        self.published=0;self.admissions=0

    def inspect(self):
        ck(self.site.resolve()==self.site and self.state.resolve()==self.state)

    def admit_unified(self): return True
    def admit_module(self): return self.mode!='no-admission'
    def recover_host_workspaces(self): return True
    def close_rehearsal(self,runner): ck(callable(runner))

    def guard(self,unit):
        return T['package_guard'](self.state,self.site,unit,'fpm.service')

    def active_units(self):
        ck(self.running)
        return ['fpm.service','writer.service']

    def stop_units(self,active):
        ck(active==['fpm.service','writer.service'] and not self.guard('writer.service'))
        self.running=False

    def idle(self,site): ck(site==self.site and not self.running)

    def revalidate_package(self,stage,source,pin):
        self.admissions+=1
        ck(source==self.source and P['digest'](pin))
        return not (self.mode=='catalogue-drift' and self.admissions==3)

    def current(self,site,schema):
        ck(site==self.site and schema==69)
        with closing(sqlite3.connect(site/Q['DB'])) as db:
            ck(db.execute('PRAGMA user_version').fetchone()==(schema,))
            ck(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)])

    def snapshot(self,site,dest):
        ck(site==self.site and not self.guard('writer.service'))
        with dest.open('xb') as f: f.write((site/Q['DB']).read_bytes())
        dest.chmod(0o600)

    def install_module_snapshot(self,site,path,sha):
        ck(site==self.site and not self.running and not self.guard('writer.service'))
        ck(M['sha'](path.read_bytes())==sha)
        shutil.copyfile(path,site/Q['DB']);self.installs+=1
        if self.mode=='db-crash':
            self.mode='ok';raise Interrupted()

    def restore(self,site,path,sha):
        ck(site==self.site and not self.running and M['sha'](path.read_bytes())==sha)
        shutil.copyfile(path,site/Q['DB']);self.restores+=1

    def start_fpm(self): ck(self.guard('fpm.service'))

    def probe(self,site,target):
        ck(site==self.site and target['schema']==69 and target['build']==20261209023)
        ck(self.guard('fpm.service') and not self.guard('writer.service'))
        if self.mode=='probe-fail': raise RuntimeError('Fixture probe failed')
        if self.mode=='foreign-data':
            with closing(sqlite3.connect(site/Q['DB'])) as db,db:
                db.execute("UPDATE mod_other__data SET value='unexpected'")

    def publish_module(self,receipt,journal):
        ck(journal['format']==T['FORMATS'][1] and journal['component']==IDENT)
        ck(journal['phase'] in ('committed','restored'))
        self.module=receipt;self.published+=1
        if self.mode=='commit-crash':
            self.mode='ok';raise Interrupted()

    def start_units(self,active):
        ck(active==['fpm.service','writer.service'] and self.guard('writer.service'))
        self.running=True


def transaction_case(mode,kind):
    with tempfile.TemporaryDirectory(prefix='cms-module-transaction-') as name:
        top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
        panel='templates/admin/modules/'+IDENT+'/panel.php';prefix='modules/'+IDENT+'/'
        core_files=dict(F['OLD_FILES'],**{'templates/admin/index.php':b'admin',
            'system/core/module-defaults.json':M['canonical']({'@core/module-state.dat':DEFAULT})})
        retained={'modules/other/module.json':b'other','templates/base-minimal/template.json':b'theme',
                  'templates/admin/modules/other/panel.php':b'other panel','vendor/other/file':b'vendor'}
        def payload(version,schema):
            meta={'id':IDENT,'version':version,'api':1,'storage':'sql','schema_version':schema,
                  'requires':[],'template_files':[panel]}
            out={prefix+'schema.sql':DDL.encode(),panel:version.encode()}
            if schema==2:
                meta['schema_steps']={'2':STEP};out[prefix+'schema-current.sql']=(DDL+INDEX).encode()
            out[prefix+'module.json']=M['canonical'](meta)
            return out
        old={} if kind=='fresh' else payload('1.0.0',1)
        source=None if not old else F['receipt']('1.0.0',20261209025,old,1)
        schema=2 if kind=='migration' else 1
        new=payload('1.1.0',schema)
        for path,raw in {**core_files,**retained,**old}.items():
            p=site/path;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
        live=site/Q['DB'];live.parent.mkdir(parents=True)
        baseline(live,int(source is not None))
        def files():
            return {p.relative_to(site).as_posix():p.read_bytes() for p in site.rglob('*') if p.is_file()}
        initial=files()
        role={'uid':os.geteuid(),'gid':site.stat().st_gid}
        core=F['receipt']('0.2a.3-dev',20261209023,core_files,69)
        selected={} if source is None else {('module',IDENT):source}
        rows=F['rows']({**retained,**old})
        effect='files-only' if kind=='patch' else 'migration'
        steps={'2':STEP} if kind=='migration' else {}
        args={} if effect=='files-only' else {'native_plan':{'format':Q['A']['FORMAT'],'storage':'sql',
            'steps':steps,'activate':False},'migrations':{'database/migrations/000002.sql':INDEX.encode()} if steps else {}}
        raw,bundle=F['pack']('module',IDENT,new,[(source,old)],'1.1.0',20261210001,schema,effect,
                             'any' if effect=='files-only' else 'sqlite',**args)
        key=top/'release.key';pub=top/'release.pub';msg=top/'message';sig=top/'signature'
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
        der=C['read_ed25519_public'](pub,openssl)
        def sign(message):
            msg.write_bytes(message)
            subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
            return sig.read_bytes()
        def catalogue(generation,*offers):
            message=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
                'offers':[{'record':x.hex(),'signature':sign(x).hex()} for x in offers]})
            return message,sign(message)
        cat=catalogue(1,raw)
        host=Host(site,root,mode,source)
        app=A['ModuleApplication']({'site':str(site),'state':str(root),'roles':{'code':role}},host)
        prepared,_=app.preparation.prepare(*cat,der,openssl,core,'sqlite',selected,rows,'module',IDENT,
                             M['sha'](raw),open_stream=lambda url:io.BytesIO(bundle))
        op=prepared['id']
        ck(app.status(op)['state']=='not_started' and files()==initial)
        calls=[]
        def runner(trial,action,archive,sha):
            calls.append(action)
            ck(trial.name=='module-trial' and trial.parent.parent==root and trial!=site)
            ck(not host.running and not host.guard('writer.service'))
            ev=C['decode']((trial.parent/'module-review.json').read_bytes())
            if action=='pending': return {'pending':[]}
            if action=='review':
                path=trial/prefix/'module.json'
                current=C['decode'](path.read_bytes())['version'] if path.exists() else None
                return {'id':IDENT,'version':ev['target']['version'],'current':current,
                    'api':1,'schema':ev['native_target'],'installed':ev['native_from'],'requires':[],'core_blocks':[],
                    'files':ev['archive']['files'],'roots':ev['roots'],
                    'migrations':{v:{'member':prefix+'migrations/'+f'{int(v):06d}.sql','sha256':h}
                                  for v,h in ev['native_steps'].items()},'sha256':sha}
            ck(action=='apply' and kind!='patch')
            for path,b in new.items():
                p=trial/path;p.parent.mkdir(parents=True,exist_ok=True,mode=0o700)
                p.write_bytes(b);p.chmod(0o600)
            db=trial/Q['DB'];native_effects(root/('snapshot-'+op+'.sqlite3'),db,ev)
            return {**original_receipt(ev),'sha256':ev['archive']['sha256'],
                    'roots':{r:{'old':r in ev['old_roots'],'new':r in ev['roots']} for r in ev['roots']}}
        def apply(current=cat):
            return app.apply(op,*current,der,openssl,core,'sqlite',selected,rows,[],runner)
        if mode=='no-admission':
            reject(apply);ck(not calls and files()==initial and app.status(op)['state']=='not_started');return
        if mode=='selection-drift':
            newer=deepcopy(P['parse_offer'](raw));newer['target']['build']=20261210002
            newer['artifact']['file']=P['artifact_path'](newer)
            reject(lambda:apply(catalogue(2,raw,M['canonical'](newer))));reject(apply)
            ck(not calls and files()==initial and app.status(op)['state']=='not_started');return
        if mode=='tamper':
            path=root/prepared['work']/'module-review.json'
            ev=C['decode'](path.read_bytes());ev['archive']['sha256']='0'*64;E['atomic'](path,ev)
            reject(apply);ck(not calls and files()==initial);return
        if mode in ('db-crash','commit-crash'):
            try: apply()
            except Interrupted: n_check=True
            else: n_check=False
            ck(n_check and app.status(op)['state']=='recovery_required')
            app.recover();app.recover()
        elif mode=='ok':
            ck(apply()['status']=='ACCEPTED')
        else:
            reject(apply)
        accepted=mode in ('ok','commit-crash')
        ck(app.status(op)['state']==('accepted' if accepted else 'rolled_back'))
        ck(host.running and not app.tx.pending.exists() and not app.tx.fence.exists())
        job=root/('package-job-'+op)
        ck(not (job/'module-after.sqlite3').exists() and not (job/'comparison.sqlite3').exists())
        ck((job/'before.sqlite3').read_bytes()==initial[Q['DB']])
        if accepted:
            ck(host.module==P['parse_offer'](raw)['target'])
            ck({p:b for p,b in files().items() if p!=Q['DB']}=={**core_files,**retained,**new})
            if kind=='patch':
                ck(host.installs==0 and live.read_bytes()==initial[Q['DB']])
            else:
                ck(host.installs==1 and live.read_bytes()!=initial[Q['DB']])
                with closing(sqlite3.connect(live)) as db:
                    ck(db.execute('SELECT version FROM core_module_schema WHERE module_id=?',(IDENT,)).fetchone()==(schema,))
        else:
            ck(host.module==source and files()==initial)
        final=files();reject(apply);ck(files()==final)


for mode,kind in [('ok','fresh'),('ok','migration'),('ok','patch'),('probe-fail','migration'),
                  ('foreign-data','migration'),('foreign-data','patch'),('db-crash','migration'),
                  ('commit-crash','migration'),('catalogue-drift','migration'),('selection-drift','migration'),
                  ('tamper','migration'),('no-admission','migration')]:
    transaction_case(mode,kind)
print(f'PASS: {n-previous} shared signed module application, root exchange, native image publication, rollback and crash recovery assertions (simulated host).')
