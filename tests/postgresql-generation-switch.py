#!/usr/bin/env python3
"""Real native PostgreSQL generation exchange using the common undo journal.

Invoked only by the isolated matrix after independently signed PHP recovery.
The matrix owns the maintenance role and the disposable cluster.
"""
from copy import deepcopy
import json
import os
from pathlib import Path
import runpy
import subprocess

ROOT=Path(__file__).resolve().parents[1]
D=runpy.run_path(str(ROOT/'system/cli/update-agent-package-data.py'))
K=runpy.run_path(str(ROOT/'system/cli/update-agent-package-core.py'))
G=runpy.run_path(str(ROOT/'system/cli/update-agent-package-pg-gate.py'))
OPEN=K['opened'];OP='b'*32;PIN='c'*64
ACTIVE=D['PG_ACTIVE'];CANDIDATE=D['PG_CANDIDATE'];PREVIOUS=D['PG_PREVIOUS']
n=0


def ck(ok):
    global n
    assert ok
    n+=1


def reject(fn):
    global n
    try: fn()
    except (ValueError,OSError,RuntimeError,subprocess.CalledProcessError,KeyError,TypeError):
        n+=1
    else: raise AssertionError('Invalid native generation switch accepted')


def exercise(job,execute,query,connection_probe,schema,*,verify_native=None,migration_contract=None,runtime_probe=None,hold_session=None):
    options={'verify_native':verify_native,'migration_contract':migration_contract}
    forward=migration_contract is not None
    job=Path(job)
    native=json.loads((job/'native-receipt.json').read_bytes())
    before=D['checkpoint_record'](job,'postgresql',OP,PIN,schema,
                                  native['bytes']+(job/'before.json').stat().st_size,OPEN)
    ck(before['members'][0]['sha256']==native['state_sha256'] and
       before['members'][1]['sha256']==native['sha256'])
    j={'id':OP,'offer_sha256':PIN,'database_backend':'postgresql',
       'database_checkpoint':before,'backup_sha':D['checkpoint_pin'](before),
       'mutating':True,'phase':'switching'}
    if forward:
        _,binding=D['native_state'](job,'generation.json',OPEN,verify=verify_native,domain=D['PG_FORWARD_DOMAIN'])
        j.update(format='skybridge.cms.core-transaction/1',source={'schema':migration_contract['source_schema']},
                 target={'schema':migration_contract['target_schema']},
                 plan_id=binding['migration']['plan_id'])
    else:
        j['core']={'schema':schema}
    cluster=query('SELECT system_identifier::text FROM pg_catalog.pg_control_system()')
    def names():
        return json.loads(query("SELECT coalesce(json_object_agg(datname,oid::bigint),'{}'::json) "
            "FROM pg_catalog.pg_database WHERE datname IN ('"+ACTIVE+"','"+CANDIDATE+"','"+PREVIOUS+"')"))
    initial=names();ck(set(initial)=={ACTIVE,CANDIDATE})
    source,target=initial[ACTIVE],initial[CANDIDATE]
    if forward:
        reject(lambda:D['generation_plan'](job,j,cluster,source,target,OPEN))
        reject(lambda:D['generation_plan'](job,j,cluster,source,target,OPEN,
            verify_native=lambda message,signature:False,migration_contract=migration_contract))
        reject(lambda:D['generation_plan'](job,j,cluster,source,target,OPEN,verify_native=verify_native,
            migration_contract=dict(migration_contract,physical_sha256='0'*64)))
        reject(lambda:D['generation_plan'](job,dict(j,plan_id='0'*64),cluster,source,target,OPEN,**options))
    j['database_generation']=D['generation_plan'](job,j,cluster,source,target,OPEN,**options)
    def persist(record):
        # The fixture writes the same common pending filename, atomically
        # and durably. The adapter opens that exact record before switching.
        path=job.parent/'package-pending.json';tmp=path.with_suffix('.tmp')
        fd=os.open(tmp,os.O_WRONLY|os.O_CREAT|os.O_EXCL|os.O_NOFOLLOW,0o600)
        with os.fdopen(fd,'wb') as f:
            f.write(json.dumps(record,sort_keys=True,separators=(',',':')).encode());f.flush();os.fsync(f.fileno())
        os.replace(tmp,path)
        fd=os.open(path.parent,os.O_RDONLY|os.O_DIRECTORY)
        try: os.fsync(fd)
        finally: os.close(fd)
    reject(lambda:D['switch_generation'](job,j,True,execute,OPEN,**options))
    def switch(forward=True,record=j,runner=execute):
        persist(record)
        return D['switch_generation'](job,record,forward,runner,OPEN,**options)
    gate_options=dict(options,cluster=cluster)
    def close(seconds=15,runner=execute):
        persist(j)
        return G['close_and_drain'](job,j,runner,query,OPEN,seconds=seconds,**gate_options)
    def reopen(runner=execute):
        persist(j)
        return G['open_canonical'](job,j,runner,OPEN,**gate_options)
    def flags():
        return json.loads(query("SELECT coalesce(json_object_agg(datname,json_build_array(datallowconn,datconnlimit)),"
            "'{}'::json) FROM pg_catalog.pg_database WHERE datname IN ('"+ACTIVE+"','"+CANDIDATE+"','"+PREVIOUS+"')"))
    def interrupted(command,label):
        def runner(sql):
            ck(sql.count(command)==1)
            execute(sql.replace(command,command+"\nRAISE EXCEPTION '"+label+"';",1))
        return runner
    # Connection limit alone is insufficient; enforce ALLOW_CONNECTIONS false.
    reject(switch);ck(names()==initial)
    reject(reopen)
    j['phase']='starting';reject(reopen)  # target not yet canonical
    j['phase']='switching'
    original_flags=flags()
    reject(lambda:close(runner=interrupted(
        f"EXECUTE 'ALTER DATABASE {ACTIVE} CONNECTION LIMIT 0 ALLOW_CONNECTIONS false';",
        'qualification close interruption')))
    ck(flags()==original_flags and names()==initial)
    ck(close() and close())
    ck(connection_probe(ACTIVE,False) and connection_probe(CANDIDATE,False))
    bad=deepcopy(j);bad['phase']='prepared';reject(lambda:switch(record=bad))
    bad=deepcopy(j);bad['database_generation']['source_oid']=target
    reject(lambda:switch(record=bad))
    bad=deepcopy(j);bad['database_generation']['source_oid'],bad['database_generation']['candidate_oid']=target,source
    reject(lambda:switch(record=bad))
    bad=deepcopy(j);bad['database_generation']['cluster_id']='1' if cluster!='1' else '2'
    reject(lambda:switch(record=bad));ck(names()==initial)
    raw=(job/'candidate.json').read_bytes()
    (job/'candidate.json').write_bytes(raw+b'\n')
    reject(switch);(job/'candidate.json').write_bytes(raw)
    if forward:
        # The plan is not allowed to select a different signer or turn a
        # migrated target into an alleged files-only state.
        path=job/'generation.json';wire=path.read_bytes()
        bad=json.loads(wire);bad['signature']='0'*128
        path.write_text(json.dumps(bad,separators=(',',':')))
        reject(switch);path.write_bytes(wire)
        bad=deepcopy(j);bad['target']['schema']=migration_contract['source_schema'];reject(lambda:switch(record=bad))
        bad=deepcopy(j);bad['plan_id']='0'*64;reject(lambda:switch(record=bad))
        archive=job/'before.zip';original=archive.read_bytes()
        try:
            archive.write_bytes(original+b'changed')
            bad=deepcopy(j)
            bad['database_checkpoint']=D['checkpoint_record'](job,'postgresql',OP,PIN,schema,
                len(original)+7+(job/'before.json').stat().st_size,OPEN)
            bad['backup_sha']=D['checkpoint_pin'](bad['database_checkpoint'])
            # Even a coherent replacement checkpoint cannot reuse the
            # original signed native generation binding for another ZIP.
            reject(lambda:D['generation_plan'](job,bad,cluster,source,target,OPEN,**options))
        finally: archive.write_bytes(original)
        ck(names()==initial)
    # Inject a real SQL exception between the two native renames. The
    # transaction must undo the first rename, not leave a missing name.
    def interrupt(sql):
        needle=f"EXECUTE 'ALTER DATABASE {ACTIVE} RENAME TO {PREVIOUS}';"
        ck(sql.count(needle)==1)
        execute(sql.replace(needle,needle+"\nRAISE EXCEPTION 'qualification interruption';",1))
    reject(lambda:switch(runner=interrupt));ck(names()==initial)
    switch();ck(names()=={ACTIVE:target,PREVIOUS:source})
    # Replay after commit but before the host's journal advances.
    switch();ck(names()=={ACTIVE:target,PREVIOUS:source})
    ck(connection_probe(ACTIVE,False) and connection_probe(PREVIOUS,False))
    # The protected starting decision permits only the new canonical
    # generation to open. Retained old generation remains inaccessible.
    j['phase']='starting'
    closed_flags=flags()
    reject(lambda:reopen(runner=interrupted(
        f"EXECUTE 'ALTER DATABASE {ACTIVE} CONNECTION LIMIT -1 ALLOW_CONNECTIONS true';",
        'qualification open interruption')))
    ck(flags()==closed_flags and connection_probe(ACTIVE,False))
    ck(reopen() and reopen())
    ck(connection_probe(ACTIVE,True,target) and connection_probe(PREVIOUS,False))
    if runtime_probe is not None: runtime_probe(j['database_generation'],True)
    j['phase']='reverting'
    # Existing connection survives closure; new connections are refused.
    # A timeout must not reopen admission or force-kill the existing role.
    if hold_session is not None:
        with hold_session(ACTIVE) as pid:
            reject(lambda:close(seconds=1))
            ck(query(f"SELECT count(*) FROM pg_catalog.pg_stat_activity WHERE pid={pid}")=='1')
            ck(connection_probe(ACTIVE,False) and connection_probe(PREVIOUS,False))
            reject(lambda:switch(False))
    ck(close() and close())
    reject(reopen)
    # The reverse decision must also be atomic and restartable. Keep the
    # committed target active if rollback itself is interrupted.
    def interrupt_reverse(sql):
        needle=f"EXECUTE 'ALTER DATABASE {ACTIVE} RENAME TO {CANDIDATE}';"
        ck(sql.count(needle)==1)
        execute(sql.replace(needle,needle+"\nRAISE EXCEPTION 'qualification reverse interruption';",1))
    reject(lambda:switch(False,runner=interrupt_reverse))
    ck(names()=={ACTIVE:target,PREVIOUS:source})
    ck(connection_probe(ACTIVE,False) and connection_probe(PREVIOUS,False))
    switch(False);ck(names()==initial)
    switch(False);ck(names()==initial)
    j['phase']='restored';ck(reopen() and reopen())
    ck(connection_probe(ACTIVE,True,source) and connection_probe(CANDIDATE,False))
    if runtime_probe is not None: runtime_probe(j['database_generation'],False)
    # The matrix reset owns disposal. Do not reverse a terminal decision
    # or close the accepted old DB by inventing another journal phase.
    print('POSTGRESQL_PROTECTED_CONNECTION_GATE=PASS',flush=True)
    label='POSTGRESQL_FORWARD_GENERATION_SWITCH' if forward else 'POSTGRESQL_GENERATION_SWITCH'
    print(f'{label}=PASS checks={n}',flush=True)
