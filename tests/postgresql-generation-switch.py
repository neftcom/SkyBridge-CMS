#!/usr/bin/env python3
"""Real native PostgreSQL generation exchange using the common undo journal.

Invoked only by the isolated matrix after independently signed PHP recovery.
The matrix owns the maintenance role and the disposable cluster.
"""
from copy import deepcopy
import json
import os
import time
from pathlib import Path
import runpy
import subprocess

ROOT=Path(__file__).resolve().parents[1]
D=runpy.run_path(str(ROOT/'system/cli/update-agent-package-data.py'))
K=runpy.run_path(str(ROOT/'system/cli/update-agent-package-core.py'))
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


def exercise(job,execute,query,connection_probe,schema):
    job=Path(job)
    native=json.loads((job/'native-receipt.json').read_bytes())
    before=D['checkpoint_record'](job,'postgresql',OP,PIN,schema,
                                  native['bytes']+(job/'before.json').stat().st_size,OPEN)
    ck(before['members'][0]['sha256']==native['state_sha256'] and
       before['members'][1]['sha256']==native['sha256'])
    j={'id':OP,'offer_sha256':PIN,'core':{'schema':schema},'database_backend':'postgresql',
       'database_checkpoint':before,'backup_sha':D['checkpoint_pin'](before),
       'mutating':True,'phase':'switching'}
    cluster=query('SELECT system_identifier::text FROM pg_catalog.pg_control_system()')
    def names():
        return json.loads(query("SELECT coalesce(json_object_agg(datname,oid::bigint),'{}'::json) "
            "FROM pg_catalog.pg_database WHERE datname IN ('"+ACTIVE+"','"+CANDIDATE+"','"+PREVIOUS+"')"))
    initial=names();ck(set(initial)=={ACTIVE,CANDIDATE})
    source,target=initial[ACTIVE],initial[CANDIDATE]
    j['database_generation']=D['generation_plan'](job,j,cluster,source,target,OPEN)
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
    reject(lambda:D['switch_generation'](job,j,True,execute,OPEN))
    def switch(forward=True,record=j,runner=execute):
        persist(record)
        return D['switch_generation'](job,record,forward,runner,OPEN)
    # Connection limit alone is insufficient; enforce ALLOW_CONNECTIONS false.
    reject(switch);ck(names()==initial)
    for name in (ACTIVE,CANDIDATE):
        execute(f'ALTER DATABASE {name} ALLOW_CONNECTIONS false')
    ck(connection_probe(ACTIVE,False) and connection_probe(CANDIDATE,False))
    for _ in range(100):
        if query("SELECT count(*) FROM pg_catalog.pg_stat_activity WHERE datid IN ("+str(source)+","+str(target)+")")=='0':
            break
        time.sleep(0.05)
    else: raise RuntimeError('Fixture generation sessions did not drain')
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
    # Verify the canonical name really selects the new native DB and the
    # old generation is still closed. Only the test controller opens it.
    execute(f'ALTER DATABASE {ACTIVE} ALLOW_CONNECTIONS true CONNECTION LIMIT -1')
    ck(connection_probe(ACTIVE,True,target))
    execute(f'ALTER DATABASE {ACTIVE} CONNECTION LIMIT 0 ALLOW_CONNECTIONS false')
    j['phase']='reverting'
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
    execute(f'ALTER DATABASE {ACTIVE} ALLOW_CONNECTIONS true CONNECTION LIMIT -1')
    ck(connection_probe(ACTIVE,True,source))
    execute(f'ALTER DATABASE {ACTIVE} CONNECTION LIMIT 0 ALLOW_CONNECTIONS false')
    ck(connection_probe(ACTIVE,False) and connection_probe(CANDIDATE,False))
    print(f'POSTGRESQL_GENERATION_SWITCH=PASS checks={n}',flush=True)
