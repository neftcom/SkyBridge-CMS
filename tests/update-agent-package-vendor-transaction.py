#!/usr/bin/env python3
"""Signed registered vendor application, shared undo and data preservation."""
from contextlib import closing
from copy import deepcopy
import io
from pathlib import Path
import runpy
import shutil
import sqlite3
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
FIX=runpy.run_path(str(ROOT/'tests/update-agent-package-vendor.py'))
F,M,P,C= [FIX[x] for x in ('F','M','P','C')]
IDENT,REGISTRY=FIX['IDENT'],FIX['REGISTRY']
Fixture,package,put,files,observations=[FIX[x] for x in
    ('Fixture','package','put','files','observations')]
A=runpy.run_path(str(ROOT/'system/cli/update-agent-package-application.py'))
T,E=A['T'],A['E']
DB='data/private/core/site.sqlite3'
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
    else: raise AssertionError('Invalid vendor transaction accepted')


class Interrupted(BaseException):
    pass


class Host:
    def __init__(self,f,mode,source):
        self.site=f.site;self.state=f.root;self.mode=mode;self.source=source
        self.vendor=source;self.running=True;self.admissions=0;self.restores=0
        self.published=0

    def inspect(self):
        ck(self.site.resolve()==self.site and self.state.resolve()==self.state)

    def admit_unified(self): return True
    def admit_vendor(self): return self.mode!='no-admission'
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
        with closing(sqlite3.connect(site/DB)) as db:
            ck(db.execute('PRAGMA user_version').fetchone()==(schema,))
            ck(db.execute('PRAGMA integrity_check').fetchall()==[('ok',)])

    def snapshot(self,site,dest):
        ck(site==self.site and not self.guard('writer.service'))
        with dest.open('xb') as f: f.write((site/DB).read_bytes())
        dest.chmod(0o600)

    def restore(self,site,path,sha):
        ck(site==self.site and not self.running and M['sha'](path.read_bytes())==sha)
        shutil.copyfile(path,site/DB);self.restores+=1

    def start_fpm(self): ck(self.guard('fpm.service'))

    def probe(self,site,target):
        ck(site==self.site and target['schema']==69 and target['build']==20261209023)
        ck(self.guard('fpm.service') and not self.guard('writer.service'))
        if self.mode=='probe-fail': raise RuntimeError('Fixture probe failed')
        if self.mode=='db-write':
            with closing(sqlite3.connect(site/DB)) as db,db:
                db.execute("UPDATE fixture SET value='unexpected'")
        if self.mode=='switch-crash':
            self.mode='ok';raise Interrupted()

    def publish_vendor(self,receipt,journal):
        ck(journal['format']==T['FORMATS'][2] and journal['component']==IDENT)
        ck(journal['phase'] in ('committed','restored') and journal['effect']=='files-only')
        self.vendor=receipt;self.published+=1
        if self.mode=='commit-crash':
            self.mode='ok';raise Interrupted()

    def start_units(self,active):
        ck(active==['fpm.service','writer.service'] and self.guard('writer.service'))
        self.running=True


def scenario(mode,fresh=False):
    with tempfile.TemporaryDirectory(prefix='cms-vendor-transaction-') as name:
        core_files=dict(F['OLD_FILES'],**{REGISTRY:(ROOT/REGISTRY).read_bytes(),
                                        'templates/admin/index.php':b'core admin'})
        f=Fixture(Path(name),core_files)
        retained={'vendor/.htaccess':b'deny','vendor/unrelated/library/file':b'vendor',
                  'modules/other/module.json':b'other module','templates/base-minimal/template.json':b'theme',
                  'templates/admin/modules/other/panel.php':b'other panel',
                  'system/core/service-blocks/fixture/service.php':b'block'}
        old={} if fresh else package()
        source=None if fresh else F['receipt']('1.0.0',20261210001,old)
        new=package('1.1.0')
        for p,b in {**retained,**old}.items(): put(f.site,p,b)
        live=f.site/DB;live.parent.mkdir(parents=True)
        with closing(sqlite3.connect(live)) as db,db:
            db.execute('PRAGMA user_version=69')
            db.execute('CREATE TABLE fixture(value TEXT)')
            db.execute("INSERT INTO fixture VALUES('preserve')")
        live.chmod(0o600)
        initial=files(f.site)
        selected={} if fresh else {('vendor',IDENT):source}
        rows=F['rows']({**retained,**old})
        raw,bundle=F['pack']('vendor',IDENT,new,[(source,old)],'1.1.0',20261210002)
        def sign(message):
            msg=f.top/'message';sig=f.top/'signature';msg.write_bytes(message)
            subprocess.run([f.openssl,'pkeyutl','-sign','-inkey',str(f.key),'-rawin','-in',str(msg),
                            '-out',str(sig)],check=True)
            return sig.read_bytes()
        def catalogue(generation,*offers):
            message=M['canonical']({'format':P['CATALOG_FORMAT'],'generation':generation,
                'offers':[{'record':x.hex(),'signature':sign(x).hex()} for x in offers]})
            return message,sign(message)
        cat=catalogue(1,raw)
        host=Host(f,mode,source)
        app=A['VendorApplication']({'site':str(f.site),'state':str(f.root),'roles':{'code':f.role}},host)
        prepared,_=app.preparation.prepare(*cat,f.der,f.openssl,f.core,'sqlite',selected,rows,'vendor',IDENT,
                              M['sha'](raw),open_stream=lambda url:io.BytesIO(bundle))
        op=prepared['id']
        ck(app.status(op)['state']=='not_started' and files(f.site)==initial)
        calls=[]
        def runner(baseline,candidate,archive,ident):
            calls.append(ident)
            ck(ident==IDENT and baseline.parent==candidate.parent==archive.parent and
               baseline.parent.parent==f.root and baseline!=f.site and candidate!=f.site)
            ck(not host.running and not host.guard('writer.service'))
            ck(files(baseline)=={**core_files,**retained,**old})
            ck(files(candidate)=={**core_files,**retained,**new})
            ck(not (baseline/'data').exists() and not (candidate/'data').exists())
            e=C['decode']((archive.parent/'vendor-review.json').read_bytes())
            review,compatible,previous=observations(e)
            report={'review':review,'compatible':compatible,'previous':previous,'candidate':dict(compatible)}
            if mode=='bad-consumer': report['compatible']['kind']='browser'
            if mode=='bad-installed': report['candidate']['status']='ACTIVATED'
            if mode=='runner-write': (candidate/'vendor/unrelated/library/file').write_bytes(b'changed')
            return report
        def apply(current=cat,backend='sqlite'):
            return app.apply(op,*current,f.der,f.openssl,f.core,backend,selected,rows,[],runner)
        if mode=='no-admission':
            reject(apply);ck(not calls and files(f.site)==initial and app.status(op)['state']=='not_started');return
        if mode=='selection-drift':
            newer=deepcopy(P['parse_offer'](raw));newer['target']['build']=20261210003
            newer['artifact']['file']=P['artifact_path'](newer)
            reject(lambda:apply(catalogue(2,raw,M['canonical'](newer))));reject(apply)
            ck(not calls and files(f.site)==initial and app.status(op)['state']=='not_started');return
        if mode=='tamper':
            path=f.root/prepared['work']/'vendor-review.json'
            ev=C['decode'](path.read_bytes());ev['archive']['sha256']='0'*64;E['atomic'](path,ev)
            reject(apply);ck(not calls and files(f.site)==initial);return
        if mode=='postgresql':
            reject(lambda:apply(backend='postgresql'));ck(not calls and files(f.site)==initial);return
        if mode in ('switch-crash','commit-crash'):
            try: apply()
            except Interrupted: interrupted=True
            else: interrupted=False
            ck(interrupted and app.status(op)['state']=='recovery_required')
            app.recover();app.recover()
        elif mode=='ok':
            ck(apply()['status']=='ACCEPTED')
        else:
            reject(apply)
        accepted=mode in ('ok','commit-crash')
        ck(app.status(op)['state']==('accepted' if accepted else 'rolled_back'))
        ck(host.running and not app.tx.pending.exists() and not app.tx.fence.exists())
        job=f.root/('package-job-'+op)
        ck(not (job/'comparison.sqlite3').exists() and not (job/'module-after.sqlite3').exists())
        ck((job/'before.sqlite3').read_bytes()==initial[DB])
        ck(live.read_bytes()==initial[DB])
        if accepted:
            ck(host.vendor==P['parse_offer'](raw)['target'])
            ck({p:b for p,b in files(f.site).items() if p!=DB}=={**core_files,**retained,**new})
        else:
            ck(host.vendor==source and files(f.site)==initial)
        ck(host.restores==int(mode=='db-write'))
        final=files(f.site);reject(apply);ck(files(f.site)==final)


for mode,fresh in [('ok',True),('ok',False),('probe-fail',False),('db-write',False),
                  ('switch-crash',False),('commit-crash',False),('catalogue-drift',False),
                  ('bad-consumer',False),('bad-installed',False),('runner-write',False),
                  ('selection-drift',False),('tamper',False),('no-admission',False),
                  ('postgresql',False)]:
    scenario(mode,fresh)
print(f'PASS: {n} registered vendor application, exact composition, native compatibility, byte-identical database and rollback assertions (simulated host).')
