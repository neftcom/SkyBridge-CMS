#!/usr/bin/env python3
"""Exercise the real journal, bundle, code exchange and rollback on temporary SQLite sites.
The backend substitutes systemd/PHP with isolated services and real sqlite3 backup; never a live site.
"""
import hashlib
import io
import json
import os
from pathlib import Path
import runpy
import socket
import sqlite3
import struct
import tempfile
import threading
import time
import zipfile

ROOT=Path(__file__).resolve().parents[1]
E=runpy.run_path(str(ROOT/'system/cli/update-agent-executor.py'))
A=runpy.run_path(str(ROOT/'system/cli/update-agent.py'))
n=0


def ck(ok,label='fixture assertion'):
    global n
    assert ok,label
    n+=1


def denied(fn,label='expected rejection'):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,zipfile.BadZipFile): n+=1
    else: raise AssertionError(label)


def sha(b): return hashlib.sha256(b).hexdigest()


def pack(files):
    out=io.BytesIO()
    with zipfile.ZipFile(out,'w',zipfile.ZIP_DEFLATED) as z:
        for k,v in files.items(): z.writestr(k,v)
    return out.getvalue()


def fixture_bundle(path,build,schema,new=False,extra=None):
    version=f'0.1b.{build}-dev'
    build=2026120100+build
    files={'VERSION':f'{version}\n{build}\n'.encode(),
           'system/core/db.php':f'<?php const CMS_DB_SCHEMA={schema};'.encode(),
           'system/cli/database-update.php':b'<?php // fixture','index.php':f'build {build}'.encode(),
           '.htaccess':b'# .cms-update-fence','system/site-maintenance.php':b'<?php // .cms-update-fence',
           'system/update-agent-probe.php':b'<?php // fixture','modules/known/module.json':b'{}',
           'templates/admin/index.php':b'<?php // fixture','vid/index.php':b'<?php // fixture',
           'data/layout.json':b'{"schema":"sps.storage","version":2}', 'data/.htaccess':b'Require all denied'}
    files['system/new-dir/a.php' if new else 'system/old.php']=b'<?php // transition'
    if new:
        migration=b'ALTER TABLE sample ADD COLUMN extra TEXT DEFAULT "migrated";'
        files.update({'update/.htaccess':b'Require all denied\nOptions -Indexes\n','update/core/000041.sql':migration,
                      'update/manifest.json':json.dumps({'format':1,'files':{'core/000041.sql':sha(migration)}}).encode()})
    files.update(extra or {})
    payload=pack(files);meta={'base':40,'target':schema,'version':version,'zip':sha(payload),'files':{k:sha(v) for k,v in files.items()},'prior':{}}
    outer={'release.json':json.dumps(meta).encode(),'release.zip':payload,'.htaccess':b'fixture','folder.php':b'fixture','index.php':b'fixture','template.php':b'fixture'}
    path.write_bytes(pack(outer));return files,{'build':build,'version':version,'sha256':E['digest'](path)},outer


class Crash(BaseException): pass


class Backend:
    def __init__(self,site,profile,fault=None):
        self.site=site;self.p=profile;self.state=Path(profile['state']);self.fault=fault
        self.active={'php.service','writer.service'};self.starts=0;self.stops=0;self.migrations=0;self.restores=0
    def inspect(self): ck(self.site.resolve()==self.site)
    def active_units(self): return ['writer.service','php.service']
    def stop_units(self,active): self.active.clear();self.stops+=1
    def start_fpm(self):
        ck(E['guard'](self.state,self.site,'php.service','php.service'),'FPM start fence')
        self.starts+=1
        if self.fault=='start': self.fault=None;raise RuntimeError('start fault')
        self.active.add('php.service')
    def start_units(self,units):
        if self.fault=='finish-crash': self.fault=None;raise Crash('after opening')
        ck(E['guard'](self.state,self.site,'writer.service','php.service'))
        self.active.update(units)
    def idle(self,site):
        ck(not self.active and (site/'.cms-update-fence').is_file())
    def protected_data(self,site,files): ck(all(E['digest'](site/n)==files[n] for n in E['PROTECTED_DATA']))
    def db(self,site): return site/'data/private/core/site.sqlite3'
    def snapshot(self,site,dest):
        with sqlite3.connect(self.db(site)) as a,sqlite3.connect(dest) as b: a.backup(b)
    def restore(self,site,backup,sha256):
        self.restores+=1
        ck(E['digest'](backup)==sha256 and not self.active)
        with sqlite3.connect(backup) as a,sqlite3.connect(self.db(site)) as b: a.backup(b)
    def current(self,site,schema):
        with sqlite3.connect(self.db(site)) as db:
            ck(db.execute('PRAGMA user_version').fetchone()==(schema,))
            ck(db.execute('PRAGMA integrity_check').fetchone()==('ok',))
    def rehearse(self,stage,payload,backup,sha256,source,target,files_only=False):
        ck(not self.active and E['digest'](backup)==sha256)
        if self.fault=='rehearse': raise RuntimeError('rehearsal fault')
        path=self.db(stage);path.parent.mkdir(parents=True)
        with sqlite3.connect(backup) as a,sqlite3.connect(path) as b: a.backup(b)
        if files_only:
            ck(source==target)
            if self.fault=='patch-plan': raise RuntimeError('Database plan is not empty')
            self.current(stage,target);return None
        return self.migrate(stage,source,target,update_root=stage/'migration-work/update')
    def migrate(self,site,source,target,expected=None,update_root=None):
        self.migrations+=1
        ck(not self.active)
        with sqlite3.connect(self.db(site)) as db:
            ck(db.execute('PRAGMA user_version').fetchone()==(source,))
            ck(update_root is not None and (update_root/'manifest.json').is_file())
            db.execute((update_root/'core/000041.sql').read_text());db.execute(f'PRAGMA user_version={target}')
        if site==self.site:
            ck(expected=='plan')
            if self.fault=='migration': raise RuntimeError('migration fault after commit')
            if self.fault=='migration-crash': raise Crash('migration committed')
        return 'plan'
    def probe(self,site,target):
        ck(self.active=={'php.service'} and (site/'.cms-update-fence').is_file())
        ck(not E['guard'](self.state,self.site,'writer.service','php.service'))
        self.current(site,target['schema'])
        if self.fault=='patch-db-write':
            with sqlite3.connect(self.db(site)) as db: db.execute('INSERT INTO sample VALUES(2, "unexpected write")')
        if self.fault=='probe': raise RuntimeError('probe fault')
        if self.fault=='probe-crash': raise Crash('FPM started')
    def sync_baseline(self,site,target): ck(target['schema'] in (40,41) and not any(n.startswith('update/') for n in target['files']))


def run_case(case):
    with tempfile.TemporaryDirectory(prefix='cms-agent-fixture-') as name:
        root=Path(name);site=root/'site';site.mkdir();state=root/'state';state.mkdir()
        p={'site':str(site),'state':str(state),'roles':{'code':{'uid':os.geteuid(),'gid':os.getegid()}}}
        old,oldoffer,outer=fixture_bundle(root/'old.zip',1,40)
        target,offer,_=fixture_bundle(root/'new.zip',3 if case.startswith('intermediate') else 2,41,True,{'data/layout.json':b'changed'} if case=='layout' else None)
        if case in ('typed-db','typed-db-wrong-base'):
            offer['transition']={'kind':'database-update','schema':41,'base_schema':40 if case=='typed-db' else 41}
        prior=None
        if case.startswith('intermediate'):
            _,intermediate,outer=fixture_bundle(root/'intermediate.zip',2,40)
            work=root/'prior';work.mkdir();prior=E['verified_bundle'](root/'intermediate.zip',intermediate['sha256'],work)
        for k,v in old.items(): path=site/k;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(v)
        (site/'modules/local').mkdir();(site/'modules/local/own.php').write_bytes(b'local module')
        (site/'data/media').mkdir();(site/'data/media/own.txt').write_bytes(b'keep')
        (site/'install').mkdir()
        for k,v in outer.items(): (site/'install'/k).write_bytes(v)
        prep=root/'baseline';prep.mkdir();baseline=E['verified_bundle'](root/'old.zip',oldoffer['sha256'],prep)
        E['atomic'](state/'baseline.json',baseline)
        db=site/'data/private/core/site.sqlite3';db.parent.mkdir(parents=True)
        with sqlite3.connect(db) as con: con.executescript('CREATE TABLE sample(id INTEGER PRIMARY KEY, title TEXT);INSERT INTO sample VALUES(1,"owner data");PRAGMA user_version=40;')
        if case=='conflict': (site/'index.php').write_text('local edit')
        if case in ('paired-update','foreign-update'):
            for k,v in target.items():
                if k.startswith('update/'):
                    path=site/k;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(v)
            if case=='foreign-update': (site/'update/foreign.txt').write_text('preserve')
        if case=='install': (site/'install/foreign.php').write_text('local file')
        if case=='link': (site/'modules/local/link').symlink_to('/etc/passwd')
        if case=='hardlink': os.link(site/'modules/local/own.php',site/'modules/local/other.php')
        if case=='corrupt': (root/'new.zip').write_bytes(b'corrupt')
        backend=Backend(site,p,'migration-crash' if case=='intermediate-crash' else case);engine=E['Engine'](p,backend)
        g=E['Engine'].apply.__globals__;old_exchange=g['exchange']
        if case=='exchange-crash':
            def crash_exchange(a,b): old_exchange(a,b);raise Crash('first exchanged root')
            g['exchange']=crash_exchange
        crash=False;error=False
        try: engine.apply(root/'new.zip',offer,prior)
        except Crash: crash=True
        except (ValueError,OSError,RuntimeError,zipfile.BadZipFile): error=True
        finally: g['exchange']=old_exchange
        if case.endswith('-crash'):
            ck(crash and (state/'pending.json').is_file())
            if case=='finish-crash':
                ck(not (site/'.cms-update-fence').exists());ck(E['guard'](state,site,'php.service','php.service'))
                with sqlite3.connect(db) as con: con.execute('INSERT INTO sample(id,title) VALUES(2,"post-commit write")')
            else:
                ck((site/'.cms-update-fence').is_file())
                ck(not E['guard'](state,site,'writer.service','php.service'))
            engine=E['Engine'](p,backend);engine.recover()
        if case in ('ok','finish-crash','intermediate','paired-update','typed-db'):
            ck((site/'VERSION').read_bytes()==target['VERSION']);ck(not (site/'install').exists() and not (site/'update').exists());ck((site/'system/new-dir').stat().st_mode&0o755==0o755)
            ck(E['read'](state/'status.json')['phase']=='accepted');ck(E['read'](state/'baseline.json')['build']==offer['build'])
            with sqlite3.connect(db) as con:
                ck(con.execute('PRAGMA user_version').fetchone()==(41,));ck(con.execute('SELECT title,extra FROM sample WHERE id=1').fetchone()==('owner data','migrated'))
                if case=='finish-crash': ck(con.execute('SELECT title FROM sample WHERE id=2').fetchone()==('post-commit write',))
        else:
            ck(error or crash);ck((site/'VERSION').read_bytes()==old['VERSION']);ck((site/'install/release.zip').read_bytes()==outer['release.zip'])
            ck(E['read'](state/'baseline.json')['build']==oldoffer['build'])
            with sqlite3.connect(db) as con:
                ck(con.execute('PRAGMA user_version').fetchone()==(40,));ck(con.execute('SELECT * FROM sample').fetchall()==[(1,'owner data')])
            if case in ('conflict','install','link','hardlink','corrupt','layout','foreign-update','typed-db-wrong-base'):
                ck(backend.stops==0);ck(E['read'](state/'status.json')['phase']=='failed')
            else: ck(E['read'](state/'status.json')['phase']=='rolled_back')
        if case=='foreign-update': ck((site/'update/foreign.txt').read_text()=='preserve')
        if case in ('ok','finish-crash','intermediate','paired-update','typed-db'):
            ck(not list(site.parent.glob('.cms-update-*/migration-work')) and not list(state.glob('job-*/payload.zip')))
        ck(not (state/'pending.json').exists() and not (site/'.cms-update-fence').exists())
        ck(backend.active=={'php.service','writer.service'})
        ck((site/'data/media/own.txt').read_bytes()==b'keep' and (site/'modules/local/own.php').read_bytes()==b'local module')
        ck(E['guard'](state,site,'php.service','php.service'))
        print('PASS:',case)


for case in ('ok','corrupt','conflict','install','link','hardlink','layout','rehearse','migration','start','probe','migration-crash','exchange-crash','probe-crash','finish-crash','intermediate','intermediate-crash','paired-update','foreign-update','typed-db','typed-db-wrong-base'):
    run_case(case)


# File patches must be tied to the exact baseline, must not stage or execute
# migrations, and must preserve the owner's database even on rollback.
def run_patch_case(case):
    with tempfile.TemporaryDirectory(prefix='cms-file-patch-') as name:
        root=Path(name);site=root/'site';site.mkdir();state=root/'state';state.mkdir()
        p={'site':str(site),'state':str(state),'roles':{'code':{'uid':os.geteuid(),'gid':os.getegid()}}}
        old,oldoffer,_=fixture_bundle(root/'old.zip',1,40)
        extra={
            'sql':{'modules/known/schema.sql':b'CREATE TABLE extra(id INTEGER);'},
            'module-schema':{'modules/known/module.json':b'{"schema_version":2}'},
            'new-module':{'modules/added/module.json':b'{}'},
            'data':{'data/example.txt':b'new data'},
            'db-code':{'system/cli/database-update.php':b'<?php // changed'},
            'module-code':{'modules/known/module.json':b'{"version":"2.0"}'},
        }.get(case)
        target,offer,_=fixture_bundle(root/'new.zip',2,40,new=case=='migration-files',extra=extra)
        offer['transition']={'kind':'file-patch','schema':40,'base_build':oldoffer['build'],'base_sha256':oldoffer['sha256']}
        if case=='wrong-sha': offer['transition']['base_sha256']='a'*64
        if case=='wrong-build': offer['transition']['base_build']=2026113001
        if case=='wrong-schema': offer['transition']['schema']=41
        for k,v in old.items():
            path=site/k;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(v)
        prep=root/'baseline';prep.mkdir()
        E['atomic'](state/'baseline.json',E['verified_bundle'](root/'old.zip',oldoffer['sha256'],prep))
        db=site/'data/private/core/site.sqlite3';db.parent.mkdir(parents=True)
        with sqlite3.connect(db) as con:
            con.executescript('CREATE TABLE sample(id INTEGER PRIMARY KEY, title TEXT);INSERT INTO sample VALUES(1,"owner data");PRAGMA user_version=40;')
        backend=Backend(site,p,case);engine=E['Engine'](p,backend)
        ok=case in ('ok','module-code');rejected=False
        try: engine.apply(root/'new.zip',offer)
        except Crash:
            ck(case=='probe-crash' and engine.pending.exists())
            engine.recover();rejected=True
        except (ValueError,OSError,RuntimeError,zipfile.BadZipFile):
            rejected=True
        ck(rejected!=ok,case)
        ck(backend.migrations==0,'File patch invoked migration')
        ck(backend.restores==(1 if case=='patch-db-write' else 0),'Unexpected database restore')
        with sqlite3.connect(db) as con:
            ck(con.execute('PRAGMA user_version').fetchone()==(40,))
            ck(con.execute('SELECT * FROM sample').fetchall()==[(1,'owner data')])
        ck((site/'VERSION').read_bytes()==(target if ok else old)['VERSION'])
        ck(E['read'](state/'baseline.json')['build']==(offer if ok else oldoffer)['build'])
        ck(not engine.pending.exists() and not engine.fence.exists())
        ck(backend.active=={'php.service','writer.service'})
        ck(not list(site.parent.glob('.cms-update-*/migration-work')))
        if case in ('sql','module-schema','new-module','data','db-code','migration-files','wrong-sha','wrong-build','wrong-schema'):
            ck(backend.stops==0)
        print('PASS: file-patch',case)


for case in ('ok','module-code','wrong-sha','wrong-build','wrong-schema','sql','module-schema','new-module','data','db-code','migration-files','patch-plan','probe','probe-crash','patch-db-write'):
    run_patch_case(case)

# Real FastCGI framing, using a local socket fixture rather than a live FPM.
def fcgi_case(mode):
    with tempfile.TemporaryDirectory() as name:
        path=Path(name)/'socket';errors=[]
        with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as server:
            server.bind(str(path));server.listen(1)
            def service():
                try:
                    conn,_=server.accept()
                    with conn:
                        if mode=='peer': return
                        while True:
                            v,t,r,length,pad,_=struct.unpack('!BBHHBB',A['exact'](conn,8));A['exact'](conn,length+pad)
                            if t==5 and length==0:break
                        body=b'Content-Type: application/json\r\n\r\n'+b'{"ready":true,"build":2,"schema":40}'
                        if mode=='status': body=b'Status: 503 Service Unavailable\r\n'+body
                        if mode=='stderr': conn.sendall(A['record'](7,b'error'))
                        if mode=='truncated': conn.sendall(A['record'](6,body)[:-4]);return
                        conn.sendall(A['record'](6,body)+A['record'](3,struct.pack('!IB3x',0,0)))
                except Exception as e: errors.append(e)
            t=threading.Thread(target=service,daemon=True);t.start()
            fn=lambda:A['fcgi_probe'](path,Path('/var/www/test'),lambda peer:mode!='peer')
            if mode=='ok': ck(fn()['schema']==40)
            else: denied(fn)
            t.join(5);ck(not t.is_alive() and not errors)
for mode in ('ok','peer','status','stderr','truncated'): fcgi_case(mode)

# Reproduce Type=simple startup: missing pathname, then bound but not
# listening, then a real ready Unix listener. No sleep after systemctl is
# used as a readiness assertion; the connected peer is checked once.
with tempfile.TemporaryDirectory() as name:
    path=Path(name)/'socket';errors=[];checked=[]
    def delayed():
        try:
            time.sleep(.15)
            with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as srv:
                srv.bind(str(path));time.sleep(.15);srv.listen(1)
                srv.settimeout(3)
                conn,_=srv.accept()
                with conn: pass
        except Exception as e: errors.append(e)
    thread=threading.Thread(target=delayed);thread.start()
    with A['connect_fpm'](path,lambda p:checked.append(p) or p[0]==os.getpid(),2) as conn:
        ck(conn.family==socket.AF_UNIX)
    thread.join(4);ck(not thread.is_alive() and not errors and len(checked)==1)
    # Path remains but the listener has disappeared: bounded refusal.
    start=time.monotonic();denied(lambda:A['connect_fpm'](path,lambda _:True,.2));ck(time.monotonic()-start<2)
    path.unlink()
    start=time.monotonic();denied(lambda:A['connect_fpm'](path,lambda _:True,.2));ck(time.monotonic()-start<2)
    path.write_text('not a socket');start=time.monotonic();denied(lambda:A['connect_fpm'](path,lambda _:True,2));ck(time.monotonic()-start<1)
    path.unlink();path.symlink_to(Path(name)/'elsewhere')
    start=time.monotonic();denied(lambda:A['connect_fpm'](path,lambda _:True,2));ck(time.monotonic()-start<1)
# Explicit frame and peer protocol limits: one JSON line, no additional commands.
for raw,good in ((b'{"operation":"status"}\n',True),(b'{}\n{}\n',False),(b'x'*4097,False),(b'{}',False)):
    a,b=socket.socketpair()
    with a,b:
        a.sendall(raw);a.shutdown(socket.SHUT_WR)
        if good: ck(A['line'](b)==raw[:-1])
        else: denied(lambda:A['line'](b))
print(f'PASS: {n} transaction, recovery, storage and FastCGI protocol assertions; SQLite {sqlite3.sqlite_version}.')
