#!/usr/bin/env python3
"""Signed rehearsal orchestration with real SQLite and a simulated PHP runner.

This fast contract suite is independent of the pinned PHP runtime.
The separate native fixture invokes the real CMS plan/apply/check CLI.
"""
from copy import deepcopy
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
R=runpy.run_path(str(ROOT/'system/cli/update-agent-package-rehearsal.py'))
N,D,K,S,M,P,C=[R[k] for k in ('N','D','K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
DB=R['DB']; CHECKPOINT='20261210-100000-'+'a'*16
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,sqlite3.Error,KeyError,TypeError):
        n+=1
    else: raise AssertionError('Invalid rehearsal accepted')


def put(root,name,raw):
    p=root/name;p.parent.mkdir(parents=True,exist_ok=True);p.write_bytes(raw)
    return p


def files(root):
    return {p.relative_to(root).as_posix():p.read_bytes() for p in root.rglob('*') if p.is_file()}


def make_database(path):
    with sqlite3.connect(path) as db:
        db.executescript("""
        PRAGMA user_version=69;
        CREATE TABLE core_accounts(id INTEGER PRIMARY KEY AUTOINCREMENT, login TEXT);
        INSERT INTO core_accounts VALUES(1,'fixture');
        CREATE TABLE mod_fixture__data(v ANY) STRICT;
        INSERT INTO mod_fixture__data VALUES(1),(1.0),('1'),(X'31'),(NULL),(''),(X''),('a'),('a');
        CREATE TABLE core_schema_migrations(version INTEGER PRIMARY KEY, sha256 TEXT, checkpoint_id TEXT);
        CREATE TABLE core_database_updates(checkpoint_id TEXT PRIMARY KEY,plan_id TEXT,source_schema INTEGER,target_schema INTEGER);
        """)
    path.chmod(0o600)


def native_plan(source,target,steps,modules=None):
    return {'from':source,'target':target,'core':steps or [],
            'modules':modules or {'fixture':{'from':1,'target':1,'storage':'sql','steps':[],'objects':[]}},
            'core_blocks':{'blocks':[],'modules':[],'site_selected':[]},
            'changed':bool(steps),'id':'e'*64}


sql=b'CREATE INDEX core_fixture_idx ON core_accounts(login);'
digest=M['sha'](sql);steps={'70':digest}
schema='system/core/schema-contract.json'
old_files=dict(F['OLD_FILES'],**{schema:M['canonical']({'format':1,'base':69,'target':69,'steps':{},'objects':{}}),
                                  'templates/admin/index.php':b'admin'})
new_files=dict(F['NEW_FILES'],**{schema:old_files[schema],'templates/admin/index.php':b'admin'})
migration_files=dict(new_files,**{'system/core/db.php':b'<?php const CMS_DB_SCHEMA=70;',
                                   schema:M['canonical']({'format':1,'base':69,'target':70,'steps':steps,'objects':{}})})
old=F['receipt']('0.2a.3-dev',20261209023,old_files,69)
components={'modules/fixture/module.json':b'fixture','vendor/.htaccess':b'deny',
            'system/core/service-blocks/fixture/service.php':b'block',
            'templates/base-minimal/template.json':b'theme',
            'templates/admin/modules/fixture/panel.php':b'panel'}
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
with tempfile.TemporaryDirectory(prefix='cms-rehearsal-contract-') as name:
    top=Path(name);root=top/'private';root.mkdir(mode=0o700);site=top/'site';site.mkdir()
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    for path,raw in {**old_files,**components}.items(): put(site,path,raw)
    put(site,DB,b'Live site database sentinel; never opened')
    put(site,'data/media/private.bin',b'Live media sentinel')
    snapshot=root/('snapshot-'+'1'*32+'.sqlite3');make_database(snapshot)
    snapshot_row=F['rows']({snapshot.name:snapshot.read_bytes()})[0]
    before=files(site);snap_bytes=snapshot.read_bytes()
    # Identical private images must retain exact counts and never enter the
    # typed ORDER BY loop. Physically different images must use that loop.
    fast=root/'same.sqlite3';shutil.copyfile(snapshot,fast);fast.chmod(0o600)
    comparison=D['compare_data'];scope=comparison.__globals__;original_rows=scope['rows']
    scans=[]
    def counted_rows(*args,**kwargs):
        scans.append(args[1]);return original_rows(*args,**kwargs)
    scope['rows']=counted_rows
    try:
        equal=comparison(snapshot,fast,69,69,{},None,'e'*64,30)
        ck(equal['existing_data_preserved'] and equal['existing_rows']==11 and not scans)
        # Replacing a previously measured snapshot, even with the same
        # bytes, cannot authorize the fast path against a different inode.
        original_tables=scope['tables']
        def replace_measured(db):
            if not (root/'replaced.sqlite3').exists():
                replacement=root/'replacement.sqlite3';shutil.copyfile(fast,replacement);replacement.chmod(0o600)
                fast.rename(root/'replaced.sqlite3');replacement.rename(fast)
            return original_tables(db)
        scope['tables']=replace_measured
        try: reject(lambda:comparison(snapshot,fast,69,69,{},None,'e'*64,30))
        finally:
            scope['tables']=original_tables;(root/'replaced.sqlite3').unlink()
        # Changing a nonsemantic header field changes the SHA-256 without
        # changing the schema or logical rows; compare them normally.
        with sqlite3.connect(fast) as db: db.execute('PRAGMA application_id=123')
        ck(fast.read_bytes()!=snap_bytes)
        ck(comparison(snapshot,fast,69,69,{},None,'e'*64,30)==equal and bool(scans))
        with sqlite3.connect(fast) as db: db.execute("UPDATE mod_fixture__data SET v=1 WHERE typeof(v)='real'")
        reject(lambda:comparison(snapshot,fast,69,69,{},None,'e'*64,30))
    finally:
        scope['rows']=original_rows;fast.unlink()
    key=top/'release.key';pub=top/'release.pub'
    subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
    key.chmod(0o600)
    subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(pub)],check=True)
    der=C['read_ed25519_public'](pub,openssl)
    def stage(pair):
        raw,archive=pair
        msg=top/'message';sig=top/'signature';msg.write_bytes(raw)
        subprocess.run([openssl,'pkeyutl','-sign','-inkey',str(key),'-rawin','-in',str(msg),'-out',str(sig)],check=True)
        return S['prepare'](raw,sig.read_bytes(),der,openssl,root,site,
                            open_stream=lambda url:io.BytesIO(archive))[0]
    patch=stage(F['pack']('core-cumulative','core',new_files,[(old,old_files)],'0.2a.3-dev',20261210001,69))
    migration=stage(F['pack']('core-full','core',migration_files,[(old,old_files)],'0.2a.3-dev',20261210001,
                              70,'migration','sqlite',native_plan={'format':N['FORMAT'],'steps':steps},
                              migrations={'database/migrations/000070.sql':sql}))
    calls=[]
    def runner(mode='ok'):
        def invoke(dest,args,update):
            op=args[0];calls.append((dest.name,op))
            ck(dest.name in ('baseline-site','trial-site') and dest.parent.parent==root)
            ck(not (dest/'data/media/private.bin').exists())
            ck(all((dest/p).read_bytes()==v for p,v in components.items()))
            dbfile=dest/DB
            target=70 if b'=70' in (dest/'system/core/db.php').read_bytes() else 69
            with sqlite3.connect(dbfile) as db:
                source=db.execute('PRAGMA user_version').fetchone()[0]
                todo=steps if source!=target else {}
                if op=='runtime': return {'release_ready':mode!='runtime'}
                if op=='plan':
                    if mode=='plan' and dest.name=='trial-site':
                        return native_plan(source,target,todo,{'fixture':{'from':1,'target':2,'steps':{'2':'a'*64}}})
                    return native_plan(source,target,todo)
                if op=='check':
                    return {'version':source,'full':True,'schema':True,'integrity':mode!='integrity',
                            'foreign_keys':True,'modules':{'invalid':0,'pending':0,'unavailable':0},
                            'smoke':{'checks':{k:{'state':'ok','failed':0,'skipped':0} for k in
                                      ('pages','materials','navigation','placements','files','scheduler')}}}
                if op=='apply':
                    ck(dest.name=='trial-site' and args[1:]==('e'*64,'--offline'))
                    ck((update/'core/000070.sql').read_bytes()==sql)
                    db.execute(sql.decode());db.execute('PRAGMA user_version=70')
                    db.execute('INSERT INTO core_schema_migrations VALUES(70,?,?)',(digest,CHECKPOINT))
                    db.execute('INSERT INTO core_database_updates VALUES(?,?,69,70)',(CHECKPOINT,'e'*64))
                    if mode=='rewrite': db.execute("UPDATE core_accounts SET login='changed'")
                    if mode=='remove': db.execute("DELETE FROM mod_fixture__data WHERE rowid=9")
                    if mode=='type': db.execute("UPDATE mod_fixture__data SET v=1 WHERE typeof(v)='real'")
                    if mode=='unowned': db.execute('CREATE TABLE unexpected_data(id INTEGER)')
                    if mode=='sequence': db.execute('UPDATE sqlite_sequence SET seq=9')
                    if mode=='crash': raise RuntimeError('simulated migration interruption')
                    if mode=='receipt': db.execute("UPDATE core_schema_migrations SET sha256='wrong'")
                    return {'status':'UPDATED','schema':70,'checkpoint':CHECKPOINT}
                if op=='verify':
                    return {'id':CHECKPOINT,'plan':native_plan(69,70,steps),'database':{'schema':69}}
            raise AssertionError('Unexpected rehearsal command')
        return invoke
    def rehearse(p,mode='ok',rows=None,snap=None,limits=None):
        calls.clear()
        return R['rehearsal'](root,p.name,site,role,old,'sqlite',der,openssl,
                              F['rows'](components) if rows is None else rows,
                              snapshot_row if snap is None else snap,runner(mode),limits)
    def preserved():
        ck(files(site)==before and snapshot.read_bytes()==snap_bytes)
    def bad(p,mode='ok',**kw):
        previous=set(root.iterdir());reject(lambda:rehearse(p,mode,**kw))
        ck(set(root.iterdir())==previous);preserved()
    work,e=rehearse(patch)
    ck(e['state']=='ISOLATED_NATIVE_REHEARSAL_PASSED' and not e['apply_authorized'])
    ck(not e['native_checkpoint_verified'] and e['checks']['existing_data_preserved'])
    ck(not any(op in ('apply','verify') for _,op in calls))
    ck(not (work/'trial-site').exists() and not (work/'baseline-site').exists());preserved()
    work,e=rehearse(migration)
    ck(e['native_checkpoint_verified'] and e['checks']['existing_rows']==11)
    ck(e['core_steps']==steps and e['host_qualification_required'])
    ck(('trial-site','apply') in calls and ('baseline-site','apply') not in calls)
    ck(json.loads((work/'rehearsal.json').read_bytes())==e);preserved()
    for mode in ('runtime','plan','integrity','rewrite','remove','type','sequence','unowned','crash','receipt'):
        bad(migration,mode)
    bad(patch,rows=F['rows'](dict(components,**{'modules/extra/a':b'x'})))
    bad(patch,rows=F['rows']({k:v for k,v in components.items() if not k.startswith('vendor/')}))
    bad(patch,snap=dict(snapshot_row,sha256='0'*64))
    bad(patch,snap=dict(snapshot_row,path='../site/data/private/core/site.sqlite3'))
    bad(patch,limits=dict(S['DEFAULT_BUDGET'],expanded_bytes=1))
    sidecar=Path(str(snapshot)+'-wal');sidecar.write_bytes(b'wal');bad(patch);sidecar.unlink()
    changed=site/'modules/fixture/module.json';changed.write_bytes(b'drift')
    prior=set(root.iterdir());reject(lambda:rehearse(patch));ck(set(root.iterdir())==prior)
    changed.write_bytes(components['modules/fixture/module.json']);preserved()
print(f'PASS: {n} isolated core rehearsal, row preservation, receipt, failure cleanup and no-live-write assertions (simulated native runner).')
