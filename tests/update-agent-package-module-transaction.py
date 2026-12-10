#!/usr/bin/env python3
"""Shared protected module transaction tests with a simulated host."""
from contextlib import closing
from copy import deepcopy
import io
import os
from pathlib import Path
import runpy
import shutil
import sqlite3
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
FIX=runpy.run_path(str(ROOT/'tests/update-agent-package-module-data-fixture.py'))
IDENT,DDL,INDEX,STEP,DEFAULT=[FIX[x] for x in ('IDENT','DDL','INDEX','STEP','DEFAULT')]
baseline,native_effects,original_receipt=[FIX[x] for x in ('baseline','native_effects','receipt')]
Q=runpy.run_path(str(ROOT/'system/cli/update-agent-package-module-rehearsal.py'))
K,S,M,P,C=[Q[x] for x in ('K','S','M','P','C')]
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
openssl=shutil.which('openssl')
if not openssl: raise SystemExit('BLOCKED: openssl is required')
n=previous=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,sqlite3.Error,OSError,RuntimeError,KeyError,TypeError):
        n+=1
    else: raise AssertionError('Invalid module transaction accepted')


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

