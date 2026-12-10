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
FIX=runpy.run_path(str(ROOT/'tests/update-agent-package-module-data-fixture.py'))
IDENT,PREFIX,DDL,INDEX,BASE,STEP,TX,ARCHIVE,DEFAULT,ROOTS=[FIX[x] for x in
    ('IDENT','PREFIX','DDL','INDEX','BASE','STEP','TX','ARCHIVE','DEFAULT','ROOTS')]
evidence,receipt,baseline,native_effects=[FIX[x] for x in ('evidence','receipt','baseline','native_effects')]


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
