#!/usr/bin/env python3
"""Common protected checkpoint receipt, legacy journal and native pair binding."""
from copy import deepcopy
import base64
import json
import os
from pathlib import Path
import runpy
import shutil
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
D=runpy.run_path(str(ROOT/'system/cli/update-agent-package-data.py'))
K=runpy.run_path(str(ROOT/'system/cli/update-agent-package-core.py'))
G=runpy.run_path(str(ROOT/'system/cli/update-agent-package-pg-gate.py'))
OPEN=K['opened']
OP='b'*32
PIN='c'*64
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
    else: raise AssertionError('Invalid database checkpoint accepted')


def put(root,name,raw):
    p=root/name;p.write_bytes(raw);p.chmod(0o600)
    return p


def journal(engine,record,schema=69):
    return {'id':OP,'offer_sha256':PIN,'core':{'schema':schema},
            'database_backend':engine,'database_checkpoint':record,
            'backup_sha':D['checkpoint_pin'](record),'mutating':True}


def contract():
    with tempfile.TemporaryDirectory(prefix='cms-db-checkpoint-') as name:
        job=Path(name)
        for engine in ('sqlite','postgresql'):
            names=D['UNDO_MEMBERS'][engine]
            for member in names: put(job,member,member.encode())
            record=D['checkpoint_record'](job,engine,OP,PIN,69,4096,OPEN)
            j=journal(engine,record)
            ck(D['verify_checkpoint'](job,j,engine,OPEN)==record)
            ck([r['path'] for r in record['members']]==list(names))
            reject(lambda:D['verify_checkpoint'](job,j,'sqlite' if engine=='postgresql' else 'postgresql',OPEN))
            for bad in (dict(j,id='1'*32),dict(j,offer_sha256='2'*64),dict(j,core={'schema':70}),
                        dict(j,backup_sha='0'*64),dict(j,database_checkpoint=None)):
                reject(lambda:D['verify_checkpoint'](job,bad,engine,OPEN))
            for alter in ('path','size','digest','extra','missing','order'):
                bad=deepcopy(record)
                if alter=='path': bad['members'][0]['path']='../../other'
                elif alter=='size': bad['members'][0]['bytes']+=1
                elif alter=='digest': bad['members'][0]['sha256']='0'*64
                elif alter=='extra': bad['members'].append(bad['members'][0].copy())
                elif alter=='missing': bad['members'].pop()
                else: bad['members'].reverse()
                if alter=='order' and engine=='sqlite': continue
                broken=dict(j,database_checkpoint=bad)
                reject(lambda:D['verify_checkpoint'](job,broken,engine,OPEN))
            # Both independently pinned files must be present and protected.
            for member in names:
                path=job/member;original=path.read_bytes()
                path.write_bytes(b'changed')
                reject(lambda:D['verify_checkpoint'](job,j,engine,OPEN))
                path.write_bytes(original);path.chmod(0o644)
                reject(lambda:D['verify_checkpoint'](job,j,engine,OPEN))
                path.chmod(0o600)
                alias=job/'alias';os.link(path,alias)
                reject(lambda:D['verify_checkpoint'](job,j,engine,OPEN));alias.unlink()
                path.rename(alias);path.symlink_to(alias)
                reject(lambda:D['verify_checkpoint'](job,j,engine,OPEN))
                path.unlink();alias.rename(path)
                path.unlink()
                reject(lambda:D['verify_checkpoint'](job,j,engine,OPEN))
                put(job,member,original)
            legacy={k:v for k,v in j.items() if k not in ('database_backend','database_checkpoint')}
            if engine=='sqlite':
                ck(D['verify_checkpoint'](job,legacy,'sqlite',OPEN) is None)
                sidecar=put(job,'before.sqlite3-wal',b'not sealed')
                reject(lambda:D['verify_checkpoint'](job,j,engine,OPEN));sidecar.unlink()
            else:
                reject(lambda:D['verify_checkpoint'](job,legacy,engine,OPEN))
            empty=dict(j,backup_sha=None,database_checkpoint=None,mutating=False)
            ck(D['verify_checkpoint'](job,empty,engine,OPEN) is None)
            reject(lambda:D['verify_checkpoint'](job,dict(empty,mutating=True),engine,OPEN))
            reject(lambda:D['checkpoint_record'](job,engine,OP,PIN,69,1,OPEN))
            for member in names: (job/member).unlink()
        ck(D['database_backend'](object())=='sqlite')
        class Pg:
            def database_backend(self): return 'postgresql'
        ck(D['database_backend'](Pg())=='postgresql')
        class Bad:
            def database_backend(self): return 'mysql'
        reject(lambda:D['database_backend'](Bad()))
    print(f'DATABASE_CHECKPOINT_CONTRACT=PASS checks={n}',flush=True)


def native_archive(job,schema):
    """The native PHP fixture already verified signature and restored the DB.

    Bind that independent native receipt to the same Python journal format
    used for SQLite. The Python byte envelope cannot replace PHP signature
    or schema admission. No real archive content is printed.
    """
    job=Path(job)
    native=json.loads((job/'native-receipt.json').read_bytes())
    ck(native['format']=='skybridge.cms.postgresql-update-archive/1')
    envelope=json.loads((job/'before.json').read_bytes())
    # PHP authenticated the signature independently. Check the exact native
    # context rather than attaching arbitrary new operation IDs to its bytes.
    payload=json.loads(base64.b64decode(envelope['payload'],validate=True))
    ck(payload['backend']=='postgresql' and payload['operation_id']==OP and
       payload['offer_sha256']==PIN and payload['logical_schema']==schema)
    budget=native['bytes']+(job/'before.json').stat().st_size
    record=D['checkpoint_record'](job,'postgresql',OP,PIN,schema,budget,OPEN)
    members={r['path']:r for r in record['members']}
    ck(members['before.zip']['bytes']==native['bytes'] and
       members['before.zip']['sha256']==native['sha256'] and
       members['before.json']['sha256']==native['state_sha256'])
    j=journal('postgresql',record,schema)
    ck(D['verify_checkpoint'](job,j,'postgresql',OPEN)==record)
    reject(lambda:D['verify_checkpoint'](job,dict(j,offer_sha256='0'*64),'postgresql',OPEN))
    reject(lambda:D['verify_checkpoint'](job,j,'sqlite',OPEN))
    path=job/'before.json';before=path.read_bytes()
    path.write_bytes(before+b'\n')
    reject(lambda:D['verify_checkpoint'](job,j,'postgresql',OPEN))
    path.write_bytes(before)
    ck(D['verify_checkpoint'](job,j,'postgresql',OPEN)==record)
    print(f'POSTGRESQL_COMMON_CHECKPOINT=PASS checks={n}',flush=True)


def generation_contract():
    """Synthetic evidence is only a journal shape test, never a native grant."""
    with tempfile.TemporaryDirectory(prefix='cms-generation-contract-') as name:
        root=Path(name);job=root/('package-job-'+OP);job.mkdir(mode=0o700)
        def signed_shape(payload):
            raw=json.dumps(payload,sort_keys=True,separators=(',',':')).encode()
            return json.dumps({'payload':base64.b64encode(raw).decode('ascii'),'signature':'0'*128},
                              separators=(',',':')).encode()
        state={'backend':'postgresql','database':D['PG_ACTIVE'],'operation_id':OP,'offer_sha256':PIN,
               'logical_schema':69,'site_id':'a'*32,'roles':{'owner':D['PG_OWNER'],'runtime':'cms_fixture_runtime'},
               'plan_sha256':'1'*64,'schema_sha256':'2'*64,'state':{'tables':{},'sequences':{}}}
        source=signed_shape(state)
        candidate=signed_shape(dict(state,database=D['PG_CANDIDATE']))
        put(job,'before.json',source);put(job,'before.zip',b'not a native archive; contract only')
        put(job,'candidate.json',candidate)
        def bind(a,b):
            return signed_shape({'format':'skybridge.cms.native-generation-binding/1','operation_id':OP,
                'offer_sha256':PIN,'source_oid':11,'candidate_oid':12,
                'before_state_sha256':D['hashlib'].sha256(a).hexdigest(),
                'candidate_state_sha256':D['hashlib'].sha256(b).hexdigest()})
        put(job,'generation.json',bind(source,candidate))
        cp=D['checkpoint_record'](job,'postgresql',OP,PIN,69,2**20,OPEN)
        j=journal('postgresql',cp);j['phase']='switching'
        plan=D['generation_plan'](job,j,'100',11,12,OPEN)
        j['database_generation']=plan
        calls=[]
        execute=lambda sql:calls.append(sql)
        reject(lambda:D['switch_generation'](job,j,True,execute,OPEN))
        put(root,'package-pending.json',json.dumps(j).encode())
        D['switch_generation'](job,j,True,execute,OPEN)
        ck(len(calls)==1 and 'BEGIN;' in calls[0] and 'COMMIT;' in calls[0] and
           'ALTER DATABASE '+D['PG_ACTIVE']+' RENAME TO '+D['PG_PREVIOUS'] in calls[0])
        reject(lambda:D['switch_generation'](job,j,False,execute,OPEN))
        reject(lambda:D['generation_plan'](job,j,'100',12,11,OPEN))
        reject(lambda:D['generation_plan'](job,j,'100',11,11,OPEN))
        bad=signed_shape(dict(state,database=D['PG_CANDIDATE'],state={'tables':{'unexpected':1},'sequences':{}}))
        put(job,'candidate.json',bad);put(job,'generation.json',bind(source,bad))
        reject(lambda:D['generation_plan'](job,j,'100',11,12,OPEN))
        ck(len(calls)==1)
        put(job,'candidate.json',candidate);put(job,'generation.json',bind(source,candidate))
        j['phase']='reverting';put(root,'package-pending.json',json.dumps(j).encode())
        D['switch_generation'](job,j,False,execute,OPEN)
        ck(len(calls)==2 and 'ALTER DATABASE '+D['PG_PREVIOUS']+' RENAME TO '+D['PG_ACTIVE'] in calls[1])
    print(f'DATABASE_GENERATION_CONTRACT=PASS checks={n}',flush=True)


def signed_forward_contract():
    """Fast signed contract test; actual native rows are tested separately."""
    C=runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))
    openssl=str(Path(shutil.which('openssl')).resolve(strict=True))
    with tempfile.TemporaryDirectory(prefix='cms-forward-binding-') as name:
        root=Path(name);job=root/('package-job-'+OP);job.mkdir(mode=0o700)
        key=root/'fixture.key';public=root/'fixture.pub'
        subprocess.run([openssl,'genpkey','-algorithm','ED25519','-out',str(key)],check=True)
        subprocess.run([openssl,'pkey','-in',str(key),'-pubout','-out',str(public)],check=True)
        der=C['read_ed25519_public'](public,openssl)
        def verify(message,signature):
            C['verify_ed25519'](message,signature,der,openssl)
            return True
        def encode(value):
            return json.dumps(value,ensure_ascii=False,separators=(',',':')).encode()
        def seal(payload,domain):
            raw=encode(payload)
            put(root,'message',domain+raw)
            signature=subprocess.check_output([openssl,'pkeyutl','-sign','-inkey',str(key),
                         '-rawin','-in',str(root/'message')])
            return encode({'payload':base64.b64encode(raw).decode('ascii'),'signature':signature.hex()})
        def row(n,digit):
            return {'rows':n,'bytes':n*10,'sha256':digit*64}
        tables={'core_accounts':row(1,'1'),'core_paid_entitlements':row(2,'2'),
                'core_paid_uses':row(1,'3'),'core_schema_migrations':row(0,'4'),
                'core_database_updates':row(0,'5')}
        before={'tables':tables,'sequences':{'account_seq':{'last_value':3,'is_called':True}}}
        after=deepcopy(before)
        after['tables'].update(core_schema_migrations=row(1,'8'),core_database_updates=row(1,'9'),
                               core_fixture_future=row(0,'a'))
        state={'backend':'postgresql','database':D['PG_ACTIVE'],'operation_id':OP,'offer_sha256':PIN,
               'logical_schema':70,'site_id':'a'*32,'roles':{'owner':D['PG_OWNER'],'runtime':'cms_fixture_runtime'},
               'plan_sha256':'1'*64,'schema_sha256':'2'*64,'state':before}
        source=seal(state,D['PG_STATE_DOMAIN'])
        candidate=dict(state,database=D['PG_CANDIDATE'],logical_schema=71,plan_sha256='3'*64,
                       schema_sha256='4'*64,state=after)
        put(job,'before.json',source)
        archive=put(job,'before.zip',b'contract archive only')
        cp=D['checkpoint_record'](job,'postgresql',OP,PIN,70,2**20,OPEN)
        pins={'logical_sha256':'5'*64,'physical_sha256':'6'*64}
        contract={'source_schema':70,'target_schema':71,**pins}
        checkpoint='20261210-000000-'+'b'*16
        plan_id=D['native_json_digest']({'format':1,'source_schema':70,'target_schema':71,
            'operation_id':OP,'offer_sha256':PIN,'checkpoint_id':checkpoint,
            'source_plan_sha256':state['plan_sha256'],'target_plan_sha256':candidate['plan_sha256'],
            'before_state_sha256':cp['members'][0]['sha256'],**pins})
        j={'format':'skybridge.cms.core-transaction/1','source':{'schema':70},'target':{'schema':71},
           'id':OP,'offer_sha256':PIN,'database_backend':'postgresql','database_checkpoint':cp,
           'backup_sha':D['checkpoint_pin'](cp),'plan_id':plan_id,'mutating':True,'phase':'switching'}
        def write_target(value):
            raw=seal(value,D['PG_STATE_DOMAIN']);put(job,'candidate.json',raw)
            binding={'format':'skybridge.cms.native-generation-binding/2','operation_id':OP,
                'offer_sha256':PIN,'source_oid':11,'candidate_oid':12,
                'before_state_sha256':cp['members'][0]['sha256'],
                'candidate_state_sha256':D['hashlib'].sha256(raw).hexdigest(),
                'cluster_id':'100','archive_sha256':cp['members'][1]['sha256'],
                'archive_bytes':cp['members'][1]['bytes'],'migration':{
                    'status':'MIGRATED_FIXTURE_NOT_ADMITTED','checkpoint_id':checkpoint,
                    'plan_id':plan_id,**pins,'state_sha256':D['native_json_digest'](value['state'])}}
            put(job,'generation.json',seal(binding,D['PG_FORWARD_DOMAIN']))
        write_target(candidate)
        def plan(record=j,**kw):
            return D['generation_plan'](job,record,'100',11,12,OPEN,**kw)
        options={'verify_native':verify,'migration_contract':contract}
        reject(lambda:plan())
        reject(lambda:plan(verify_native=lambda *args:False,migration_contract=contract))
        reject(lambda:plan(verify_native=verify,migration_contract=dict(contract,target_schema=72)))
        j['database_generation']=plan(**options)
        ck(j['database_generation']['target_schema']==71)
        for table in ('core_accounts','core_paid_uses','core_fixture_future','core_schema_migrations'):
            bad=deepcopy(candidate);bad['state']['tables'][table]['rows']+=1
            write_target(bad)
            reject(lambda:plan(**options))
        bad=deepcopy(candidate);bad['state']['sequences']['account_seq']['last_value']+=1
        write_target(bad);reject(lambda:plan(**options))
        write_target(candidate)
        calls=[]
        execute=lambda sql:calls.append(sql)
        reject(lambda:D['switch_generation'](job,j,True,execute,OPEN,**options))
        put(root,'package-pending.json',encode(j))
        D['switch_generation'](job,j,True,execute,OPEN,**options)
        ck(len(calls)==1)
        raw=archive.read_bytes()
        archive.write_bytes(raw+b'tamper')
        other=D['checkpoint_record'](job,'postgresql',OP,PIN,70,2**20,OPEN)
        reject(lambda:plan(dict(j,database_checkpoint=other,backup_sha=D['checkpoint_pin'](other)),**options))
        archive.write_bytes(raw)
        j['phase']='reverting';put(root,'package-pending.json',encode(j))
        D['switch_generation'](job,j,False,execute,OPEN,**options)
        ck(len(calls)==2)
        # Admission uses the same durable journal and independently
        # verified native evidence. Mock transport only in this fast test.
        gates=[]
        gate_options=dict(options,cluster='100')
        emit=lambda sql:gates.append(sql)
        j['phase']='switching';put(root,'package-pending.json',encode(j))
        reject(lambda:G['open_canonical'](job,j,emit,OPEN,**gate_options))
        reject(lambda:G['close_and_drain'](job,j,emit,lambda sql:'0',OPEN,
            **dict(gate_options,cluster='101')))
        ck(not gates)
        ck(G['close_and_drain'](job,j,emit,lambda sql:'0',OPEN,**gate_options))
        ck('ALLOW_CONNECTIONS false' in gates[-1] and 'pg_terminate_backend' not in gates[-1])
        reject(lambda:G['close_and_drain'](job,j,emit,lambda sql:'prepared',OPEN,**gate_options))
        for phase in ('starting','committed','restored'):
            j['phase']=phase;put(root,'package-pending.json',encode(j))
            ck(G['open_canonical'](job,j,emit,OPEN,**gate_options))
            ck('ALLOW_CONNECTIONS true' in gates[-1] and 'pg_prepared_xacts' in gates[-1])
        reject(lambda:G['close_and_drain'](job,j,emit,lambda sql:'0',OPEN,**gate_options))
        j['phase']='starting'  # not persisted
        reject(lambda:G['open_canonical'](job,j,emit,OPEN,**gate_options))
    print(f'SIGNED_FORWARD_BINDING_CONTRACT=PASS checks={n}',flush=True)


if __name__=='__main__':
    contract()
    generation_contract()
    signed_forward_contract()
