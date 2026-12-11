#!/usr/bin/env python3
"""Real native DB and filesystem exchanges with a simulated service host.

The native PHP fixture signs the exact prepared state. Synthetic code
inventories and service callbacks are independently pinned here; this is
not an enrolled systemd/FPM PostgreSQL host or a public update package.
"""
from pathlib import Path
import json
import os
import runpy

ROOT=Path(__file__).resolve().parents[1]
T=runpy.run_path(str(ROOT/'system/cli/update-agent-package-transaction.py'))
H=runpy.run_path(str(ROOT/'system/cli/update-agent-package-pg-transaction.py'))
F=runpy.run_path(str(ROOT/'tests/update-agent-package-fixture.py'))
E,K,M,S,D=[T[k] for k in ('E','K','M','S','D')]
OP='b'*32;PIN='c'*64
ACTIVE=D['PG_ACTIVE'];CANDIDATE=D['PG_CANDIDATE'];PREVIOUS=D['PG_PREVIOUS']


class Interrupted(BaseException):
    pass


def exercise(job,controller,query,connection_probe,schema,verify_native,mode):
    job=Path(job);state=job.parent;top=state.parent
    assert mode in ('host-rollback','host-commit') and top.name==mode
    site=top/'site';site.mkdir(mode=0o755)
    role={'uid':os.geteuid(),'gid':site.stat().st_gid}
    old=dict(F['OLD_FILES']);new=dict(F['NEW_FILES'])
    for files in (old,new):
        files['system/core/db.php']=f'<?php const CMS_DB_SCHEMA={schema};'.encode()
        files['templates/admin/index.php']=b'fixture admin'
    source=F['receipt']('0.2a.3-dev',20261209023,old,schema)
    target=F['receipt']('0.2a.3-dev',20261210001,new,schema)
    roots=sorted({n.split('/')[0] for n in set(old)|set(new)})
    rows=lambda files:{r['path']:r for r in F['rows'](files)}
    def write(folder,files):
        for name,raw in files.items():
            dest=folder/name;dest.parent.mkdir(parents=True,exist_ok=True)
            dest.write_bytes(raw);dest.chmod(0o644)
    write(site,old)
    (site/'data').mkdir();(site/'data/sentinel').write_bytes(b'unchanged')
    cluster=query('SELECT system_identifier::text FROM pg_catalog.pg_control_system()')
    def names():
        return json.loads(query("SELECT coalesce(json_object_agg(datname,oid::bigint),'{}'::json) FROM pg_catalog.pg_database WHERE datname IN ('"+ACTIVE+"','"+CANDIDATE+"','"+PREVIOUS+"')"))
    initial=names();assert set(initial)=={ACTIVE,CANDIDATE}
    old_oid,new_oid=initial[ACTIVE],initial[CANDIDATE]
    native=json.loads((job/'native-receipt.json').read_bytes())
    cp=D['checkpoint_record'](job,'postgresql',OP,PIN,schema,native['bytes']+(job/'before.json').stat().st_size,K['opened'])
    assert cp['members'][0]['sha256']==native['state_sha256'] and cp['members'][1]['sha256']==native['sha256']
    profile={'site':str(site),'state':str(state),'roles':{'code':role}}

    class Host:
        def __init__(self):
            self.running=True;self.fpm=False;self.interrupted=False;self.baseline=source
            self.admission=True;self.published=[]
        def inspect(self):
            assert site.resolve()==site and state.resolve()==state
        def database_backend(self): return 'postgresql'
        def admit_unified(self): return True
        def admit_postgresql_generation(self,j):
            return self.admission and j['id']==OP and j['offer_sha256']==PIN and j['source']==source and j['target']==target
        def postgresql_generation_context(self,j):
            execute,observe=controller.callbacks(j['database_generation'])
            return {'cluster':cluster,'verify_native':verify_native,'migration_contract':None,
                    'execute':execute,'query':observe}
        def guard(self,unit):
            return T['package_guard'](state,site,unit,'fpm.service',postgresql=lambda j,u,f:H['guard'](tx,j,u,f))
        def stop_units(self,active):
            assert active==['fpm.service','writer.service'] and not self.guard('writer.service')
            self.running=False;self.fpm=False
        def idle(self,where):
            assert where==site and not self.running and not self.fpm
        def revalidate_postgresql_prepared(self,j):
            assert not self.running and not self.fpm and names()==initial
            return j['before']==rows(old) and j['after']==rows(new)
        def start_fpm(self):
            assert self.guard('fpm.service') and not self.guard('writer.service')
            self.fpm=True
        def probe_postgresql_generation(self,where,j,forward):
            assert where==site and self.fpm and not self.running and self.guard('fpm.service') and not self.guard('writer.service')
            assert connection_probe(ACTIVE,True,new_oid if forward else old_oid)
            assert connection_probe(PREVIOUS if forward else CANDIDATE,False)
            assert (site/'VERSION').read_bytes()==(new if forward else old)['VERSION']
            if mode=='host-rollback' and forward and not self.interrupted:
                self.interrupted=True
                raise Interrupted()
            return True
        def publish_core(self,receipt,j):
            assert j['phase'] in ('committed','restored')
            self.baseline=receipt;self.published.append(receipt)
            if mode=='host-commit' and not self.interrupted:
                self.interrupted=True
                raise Interrupted()
        def start_units(self,active):
            assert self.guard('fpm.service') and self.guard('writer.service') and active==['fpm.service','writer.service']
            self.running=True

    host=Host();tx=T['Transaction'](profile,host)
    _,stage=tx.paths({'id':OP});stage.mkdir(mode=0o700)
    write(stage,new)
    E['sync_tree'](site);E['sync_tree'](stage)
    j={'format':T['FORMATS'][0],'id':OP,'offer_sha256':PIN,'source':source,'target':target,
       'site_id':E['node'](site),'parent_id':E['node'](site.parent),'job_id':E['node'](job),
       'stage_id':E['node'](stage),'database_backend':'postgresql','database_checkpoint':cp,
       'backup_sha':D['checkpoint_pin'](cp),'mutating':True,'phase':'prepared','roots':roots,
       'before':rows(old),'after':rows(new),'components':{},'privileged':{},
       'entries':[[r,E['node'](site/r),E['node'](stage/r)] for r in roots],
       'services':['fpm.service','writer.service']}
    j['database_generation']=D['generation_plan'](job,j,cluster,old_oid,new_oid,K['opened'],verify_native=verify_native)
    runpy.run_path(str(ROOT/'tests/postgresql-maintenance-controller.py'))['bound'](
        controller,j['database_generation'])
    E['atomic'](tx.pending,j)
    assert not T['package_guard'](state,site,'fpm.service','fpm.service')
    host.admission=False
    try: tx.apply_postgresql_prepared()
    except ValueError: pass
    else: raise AssertionError('Unadmitted PostgreSQL transaction accepted')
    assert names()==initial and (site/'VERSION').read_bytes()==old['VERSION']
    host.admission=True
    # A tampered protected projection is rejected before the host may
    # close the database or exchange any files.
    bad=dict(j,after=dict(j['after']))
    bad['after']['VERSION']=dict(bad['after']['VERSION'],sha256='0'*64)
    E['atomic'](tx.pending,bad)
    try: tx.apply_postgresql_prepared()
    except ValueError: pass
    else: raise AssertionError('Changed prepared code projection accepted')
    assert names()==initial and (site/'VERSION').read_bytes()==old['VERSION']
    E['atomic'](tx.pending,j)
    try: tx.apply_postgresql_prepared()
    except Interrupted: pass
    else: raise AssertionError('Expected interrupted native transaction')
    pending=T['protected_record'](tx.pending)
    commit=mode=='host-commit'
    assert pending['phase']==('committed' if commit else 'starting') and tx.fence.exists()
    assert not host.guard('writer.service') and not host.running
    assert names()=={ACTIVE:new_oid,PREVIOUS:old_oid}
    # A new coordinator object reads the existing common pending decision;
    # neither migration nor application is dispatched again.
    tx=T['Transaction'](profile,host)
    tx.recover()
    assert not tx.pending.exists() and not tx.fence.exists() and host.running
    expected=new if commit else old
    assert names()==({ACTIVE:new_oid,PREVIOUS:old_oid} if commit else initial)
    assert connection_probe(ACTIVE,True,new_oid if commit else old_oid)
    assert connection_probe(PREVIOUS if commit else CANDIDATE,False)
    assert (site/'data/sentinel').read_bytes()==b'unchanged'
    K['verify_enrolled_core'](site,role,target if commit else source,S['DEFAULT_BUDGET'])
    assert (site/'VERSION').read_bytes()==expected['VERSION']
    receipt=T['protected_record'](job/'receipt.json')
    assert receipt['state']==('accepted' if commit else 'rolled_back') and receipt['database_generation']==j['database_generation']
    assert host.baseline==(target if commit else source)
    tx.recover()
    assert T['protected_record'](job/'receipt.json')==receipt
    print('POSTGRESQL_COMMON_HOST_'+('COMMIT' if commit else 'ROLLBACK')+'=PASS native DB + code exchange; protected local maintenance; simulated services',flush=True)
