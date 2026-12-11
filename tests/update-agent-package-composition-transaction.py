#!/usr/bin/env python3
"""Signed template/block application; common rollback and no DB effects."""
from contextlib import closing
from copy import deepcopy
import io
from pathlib import Path
import runpy
import shutil
import sqlite3
import stat
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
FIX=runpy.run_path(str(ROOT/'tests/update-agent-package-composition.py'))
F,M,P,C=[FIX[x] for x in ('F','M','P','C')]
THEME,BLOCK=FIX['THEME'],FIX['BLOCK']
Fixture,put,files,observations=[FIX[x] for x in ('Fixture','put','files','observations')]
A=runpy.run_path(str(ROOT/'system/cli/update-agent-package-application.py'))
V=runpy.run_path(str(ROOT/'system/cli/update-agent-package-view.py'))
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
    else: raise AssertionError('Invalid composition transaction accepted')


class Interrupted(BaseException):
    pass


class Host:
    def __init__(self,f,mode,family,ident,source):
        self.site=f.site;self.state=f.root;self.mode=mode;self.source=source
        self.family=family;self.ident=ident;self.component=source
        self.running=True;self.admissions=0;self.restores=0;self.published=0

    def inspect(self):
        ck(self.site.resolve()==self.site and self.state.resolve()==self.state)

    def admit_unified(self): return True

    def admit_composition(self,family):
        ck(family==self.family)
        return self.mode!='no-admission'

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

    def publish_composition(self,family,receipt,journal):
        ck(family==self.family and journal['component']==self.ident)
        ck(journal['format']==T['FORMAT_BY_FAMILY'][family] and journal['effect']=='files-only')
        ck(journal['phase'] in ('committed','restored'))
        self.component=receipt;self.published+=1
        if self.mode=='commit-crash':
            self.mode='ok';raise Interrupted()

    def start_units(self,active):
        ck(active==['fpm.service','writer.service'] and self.guard('writer.service'))
        self.running=True


def scenario(family,mode,fresh=False):
    with tempfile.TemporaryDirectory(prefix='cms-composition-transaction-') as name:
        theme_catalog={'base-minimal':'Minimal','other':'Other'}
        spec={'api':1,'version':'1.0.0','operations':{'angle':{'version':1}},'dependencies':{},
              'sources':['extra.php'],'assets':['data.json']}
        block_catalog={'format':2,'selected':['geometry'],'blocks':{'geometry':spec}}
        if fresh and family=='block':
            block_catalog={'format':2,'selected':[],'blocks':{}}
        core_files=dict(F['OLD_FILES'],**{'templates/themes.json':M['canonical'](theme_catalog),
            'templates/admin/index.php':b'core admin','system/core/service-blocks.json':M['canonical'](block_catalog)})
        theme={THEME+'template.json':M['canonical']({'schema':'sps.theme','version':'1.0.0','files':{}}),
               THEME+'style.css':b'old',THEME+'obsolete.js':b'old'}
        target_theme={THEME+'template.json':M['canonical']({'schema':'sps.theme','version':'1.1.0','files':{},
                'setup':{'format':2,'modules':{'fixture':{'activate':True}}}}),THEME+'style.css':b'new'}
        block={BLOCK+x:b'<?php /* fixture */' if x.endswith('.php') else b'{}'
               for x in ('service.php','api.php','extra.php','data.json')}
        target_block=dict(block,**{BLOCK+'extra.php':b'<?php /* repaired */'})
        retained={'modules/fixture/module.json':b'fixture','vendor/fixture/library/file':b'vendor',
                  'templates/other/template.json':b'other','templates/admin/modules/fixture/panel.php':b'admin fragment',
                  'system/core/service-blocks/other/service.php':b'other block'}
        if family=='template':
            ident='base-minimal';old={} if fresh else theme;new=target_theme;version='1.1.0'
            retained.update(block)
            if not fresh: retained[THEME+'modules/fixture/block.php']=b'owned module fragment'
        else:
            ident='geometry';old={} if fresh else block;new=target_block;version='1.0.0'
            if fresh:
                new={**new,BLOCK+'block.json':M['canonical'](dict(spec,format=1,id=ident))}
            retained.update(theme);retained[THEME+'modules/fixture/block.php']=b'owned module fragment'
        source=None if fresh else F['receipt']('1.0.0',20261209023,old)
        f=Fixture(Path(name),core_files,{**retained,**old})
        privileged={'system/cli/update-agent.py':b'private source copy',
                    'system/cli/update-agent-executor.py':b'unchanged source copy'}
        for p,b in privileged.items():
            put(f.site,p,b);(f.site/p).chmod(0o600)
        modes={'system/core/keep.php':0o600,**{p:0o600 for p in privileged}}
        for p in retained:
            if '/modules/' in p and p.startswith('templates/'): modes[p]=0o600
        for p,m in modes.items(): (f.site/p).chmod(m)
        live=f.site/DB;live.parent.mkdir(parents=True)
        with closing(sqlite3.connect(live)) as db,db:
            db.execute('PRAGMA user_version=69')
            db.execute('CREATE TABLE fixture(value TEXT)')
            db.execute("INSERT INTO fixture VALUES('preserve')")
        live.chmod(0o600)
        initial=files(f.site)
        selected={} if fresh else {(family,ident):source}
        rows=F['rows']({**retained,**old})
        raw,bundle=F['pack'](family,ident,new,[(source,old)],version,20261210001)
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
        host=Host(f,mode,family,ident,source)
        profile={'site':str(f.site),'state':str(f.root),'roles':{'code':f.role}}
        app=A['CompositionApplication'](profile,host)
        prepared,_=app.preparation.prepare(*cat,f.der,f.openssl,f.core,'sqlite',selected,rows,family,ident,
                              M['sha'](raw),open_stream=lambda url:io.BytesIO(bundle))
        op=prepared['id']
        ck(app.status(op)['state']=='not_started' and files(f.site)==initial)
        calls=[]
        def runner(candidate,kind,name):
            calls.append((kind,name))
            ck((kind,name)==(family,ident) and candidate.parent.parent==f.root and candidate!=f.site)
            ck(not host.running and not host.guard('writer.service'))
            ck(files(candidate)=={**core_files,**retained,**new})
            ck(not (candidate/'data').exists() and all(not (candidate/p).exists() for p in privileged))
            e=C['decode']((candidate.parent/'composition-review.json').read_bytes())
            report=observations(e)
            if mode=='bad-contract': report['version']='0.0.1'
            if mode=='bad-setup': report['setup_declared']=not report['setup_declared']
            if mode=='runner-write': (candidate/'system/core/keep.php').write_bytes(b'changed')
            return report
        def apply(current=cat,backend='sqlite',priv=F['rows'](privileged)):
            return app.apply(op,*current,f.der,f.openssl,f.core,backend,selected,rows,priv,runner)
        if mode in ('no-admission','postgresql','missing-privileged','selection-drift','tamper'):
            if mode=='no-admission': reject(apply)
            elif mode=='postgresql': reject(lambda:apply(backend='postgresql'))
            elif mode=='missing-privileged': reject(lambda:apply(priv=[]))
            elif mode=='selection-drift':
                newer=deepcopy(P['parse_offer'](raw));newer['target']['build']=20261210002
                newer['artifact']['file']=P['artifact_path'](newer)
                reject(lambda:apply(catalogue(2,raw,M['canonical'](newer))));reject(apply)
            else:
                path=f.root/prepared['work']/'composition-review.json'
                ev=C['decode'](path.read_bytes());ev['setup_applied']=True;E['atomic'](path,ev)
                reject(apply)
            ck(not calls and files(f.site)==initial and app.status(op)['state']=='not_started')
            return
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
        overview=V['overview'](profile,f.core,'sqlite',{});
        ck(overview['history']['rows'][0]['operation']==op and
           overview['history']['rows'][0]['state']==('accepted' if accepted else 'rolled_back'))
        ck(host.running and not app.tx.pending.exists() and not app.tx.fence.exists())
        job=f.root/('package-job-'+op)
        ck(not (job/'comparison.sqlite3').exists() and not (job/'module-after.sqlite3').exists())
        ck((job/'before.sqlite3').read_bytes()==initial[DB] and live.read_bytes()==initial[DB])
        if accepted:
            ck(host.component==P['parse_offer'](raw)['target'])
            ck({p:b for p,b in files(f.site).items() if p!=DB}=={**core_files,**retained,**new,**privileged})
            ck(all(stat.S_IMODE((f.site/p).stat().st_mode)==m for p,m in modes.items()))
        else:
            ck(host.component==source and files(f.site)==initial)
        ck(host.restores==int(mode=='db-write'))
        final=files(f.site);reject(apply);ck(files(f.site)==final)


for family in ('template','block'):
    for mode,fresh in [('ok',True),('ok',False),('probe-fail',False),('db-write',False),
                       ('switch-crash',False),('commit-crash',False),('catalogue-drift',False),
                       ('bad-contract',False),('bad-setup',False),('runner-write',False),
                       ('selection-drift',False),('tamper',False),('no-admission',False),
                       ('postgresql',False)]:
        scenario(family,mode,fresh)
scenario('block','missing-privileged')
print(f'PASS: {n} shared template/block application, setup isolation, exact composition and permission retention, byte-identical database and rollback assertions (simulated host).')
