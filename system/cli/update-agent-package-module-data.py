#!/usr/bin/env python3
"""Independent module update preservation gate.

Logical transition rules are independent of the physical database engine.
The initial reader is the existing protected SQLite snapshot reader.
PostgreSQL needs its own qualified native snapshot/restore and observation
adapter; never infer a backend from a filename or retry using SQLite.
This gate does not execute migrations or grant installation authority.
"""
import hashlib
from pathlib import Path
import re
import runpy
import time

D=runpy.run_path(str(Path(__file__).with_name('update-agent-package-data.py')))
A=runpy.run_path(str(Path(__file__).with_name('update-agent-package-module.py')))
P,C,need=A['P'],A['C'],A['need']
FORMAT='skybridge.cms.module-preservation/1'
REGISTRY={'core_module_schema','core_module_migrations','core_module_objects'}
STATE='core_records'
EVENT='core_operation_events'
SEQUENCE='sqlite_sequence'


def records_base_digest(ident,raw):
    """Independently derive the core's pinned SQLite record-table receipt.

    This mirrors only the deterministic namespace expansion in
    cms_module_record_schema_sql, not migration execution or SQL parsing.
    The input is the exact enrolled core module-store.sql, never DB metadata.
    """
    P['component_id']('module',ident)
    need(type(raw) is bytes and b'COLLATE "C"' not in raw,'SQLite record schema required')
    prefix=('mod_'+ident.replace('.','_').replace('-','_')+'__').encode('ascii')
    expanded=raw.replace(b'core_record_rows',prefix+b'record_rows').replace(b'core_records',prefix+b'records')
    expanded,count=re.subn(rb'space TEXT NOT NULL,',lambda m:m[0][:-1]+
                          b" CHECK(space='module:"+ident.encode('ascii')+b"'),",expanded)
    need(count==1,'Invalid shared record schema')
    return hashlib.sha256(expanded).hexdigest()


def base_digest(evidence,records_sql=None):
    if evidence['storage']=='sql':
        return evidence['base_sql_sha256']
    if evidence['storage']=='records':
        return records_base_digest(evidence['id'],records_sql)
    need(evidence['storage']=='none','Unsupported module storage')
    return hashlib.sha256(b'').hexdigest()


def schema_transition(evidence,base_digest):
    """Common logical contract for an admitted module schema.

    base_digest comes independently from the verified target schema bytes
    (SQL), or the existing core-generated schema contract (records/none).
    It must not be copied from the candidate database's migration ledger.
    """
    ident=evidence['id'];P['component_id']('module',ident)
    need(evidence['state']=='MODULE_NATIVE_INPUTS_PREPARED_NOT_REVIEWED' and
         evidence['apply_authorized'] is False and evidence['activation_requested'] is False,
         'Invalid module preparation evidence')
    storage=evidence['storage'];start=evidence['native_from'];target=evidence['native_target']
    base=evidence['native_base'];steps=evidence['native_chain']
    need(storage in ('none','records','sql') and P['number'](base,1,999999) and
         P['number'](target,base,999999) and type(start) is int and
         (start==0 or base<=start<=target) and P['digest'](base_digest),
         'Invalid logical module transition')
    need(type(steps) is dict and len(steps)==target-base and
         all(P['digest'](steps.get(str(v))) for v in range(base+1,target+1)),
         'Invalid logical migration chain')
    expected={base:base_digest,**{int(v):h for v,h in steps.items()}}
    if storage=='none':
        need(base_digest==hashlib.sha256(b'').hexdigest(),'Stateless receipt differs')
    if storage=='sql':
        need(base_digest==evidence['base_sql_sha256'],'Signed SQL baseline differs')
    need(storage=='sql' or base==target==1,'Unsupported module storage schema')
    need((evidence['source'] is None)==(start==0),'Module source registration differs')
    need(evidence['native_steps']==({str(v):expected[v] for v in range(start+1,target+1)}
                                  if start else {}),'Selected migration chain differs')
    return {'id':ident,'prefix':'mod_'+ident.replace('.','_').replace('-','_')+'__',
            'storage':storage,'from':start,'target':target,'base':base,
            'receipts':expected,'core_schema':evidence['core']['schema']}


def transition(evidence,receipt,base_digest):
    t=schema_transition(evidence,base_digest)
    ident,storage,start,target=(t[k] for k in ('id','storage','from','target'))
    if start==0:
        effect='migration' if storage in ('sql','records') else 'configuration'
    else:
        effect='migration' if target>start else 'configuration'
    # A multi-source offer may carry migration SQL for older sources even
    # when this selected source is current. Do not waive registration checks.
    need(evidence['effect'] in (effect,'migration') and evidence['effect']!='files-only',
         'Native attach is not a files-only operation')
    tx=receipt.get('transaction')
    need(type(tx) is str and re.fullmatch(r'[a-f0-9]{32}',tx) and
         receipt.get('database') is True and receipt.get('id')==ident and
         receipt.get('schema')==target and receipt.get('from_schema')==start and
         receipt.get('version')==evidence['target']['version'] and
         receipt.get('previous')==(None if evidence['source'] is None else evidence['source']['version']) and
         receipt.get('sha256')==evidence['archive']['sha256'],'Native module commit receipt differs')
    old=set(evidence['old_roots']);new=set(evidence['roots'])
    need(receipt.get('roots')=={r:{'old':r in old,'new':r in new} for r in old|new},
         'Native module root receipt differs')
    return {**t,'transaction':tx}


def state_map(raw):
    need(type(raw) is str,'Invalid module state record')
    value=C['decode'](raw.encode('utf-8'))
    if value==[]: value={}
    need(type(value) is dict and all(type(k) is str and type(v) is bool for k,v in value.items()),
         'Invalid module state map')
    return value


def check_state(before,after,ident,default_state):
    """Only the selected module may become explicitly disabled."""
    need(len(before)<=1 and len(after)==1,'Module state record cardinality differs')
    previous=state_map(before[0][1] if before else default_state)
    need(previous.get(ident) is not True,'Active module cannot be implicitly disabled')
    expected=dict(previous,**{ident:False})
    fmt,payload,revision,updated=after[0]
    need(fmt=='json' and state_map(payload)==expected and
         type(revision) is int and revision==(before[0][2]+1 if before else 1) and
         type(updated) is int and updated>0,'Unexpected module activation or setting change')


def schema_rows(db,prefix):
    """Split actual physical objects by BOTH object and target ownership."""
    foreign={};owned={}
    for name,kind,table,sql in db.execute(
        "SELECT name,type,tbl_name,sql FROM main.sqlite_schema WHERE sql IS NOT NULL "
        "AND substr(name,1,7)<>'sqlite_' ORDER BY name"):
        by_name=name.startswith(prefix);by_table=table.startswith(prefix)
        need(by_name==by_table,'Module object crosses ownership boundary')
        if by_name:
            need(kind in ('table','index','trigger') and len(name)>len(prefix),
                 'Unexpected owned schema object')
            owned[name]=(kind,hashlib.sha256(sql.encode('utf-8')).hexdigest())
        else: foreign[name]=(kind,table,sql)
    return foreign,owned


def module_rows(db,table,columns,ident):
    return db.execute('SELECT '+','.join(D['quoted'](n) for n in columns)+' FROM '+D['quoted'](table)+
                      ' WHERE module_id=? ORDER BY '+D['quoted'](columns[0]),(ident,)).fetchall()


def check_registry(a,b,t,owned_a,owned_b):
    ident=t['id'];start=t['from'];target=t['target'];expected=t['receipts']
    cols=('module_id','table_prefix','storage','version','updated_at')
    before=module_rows(a,'core_module_schema',cols,ident)
    after=module_rows(b,'core_module_schema',cols,ident)
    wanted=(ident,t['prefix'],t['storage'])
    need((not before if start==0 else len(before)==1 and before[0][:4]==(*wanted,start)) and
         len(after)==1 and after[0][:4]==(*wanted,target) and type(after[0][4]) is int and
         after[0][4]>0,'Module registration differs')
    if start==target:
        need(before==after,'Same-schema attach changed registration')
    cols=('version','sha256','applied_at')
    old=module_rows(a,'core_module_migrations',cols,ident)
    new=module_rows(b,'core_module_migrations',cols,ident)
    need(all(type(v) is int and P['digest'](h) and type(at) is int and at>0 for v,h,at in old+new),
         'Invalid module migration receipt')
    need(not old if start==0 else
         [v for v,_,_ in old if v>=t['base']]==list(range(t['base'],start+1)) and
         all(expected.get(v)==h for v,h,_ in old if v>=t['base']),
         'Installed module receipt history differs')
    added=[(v,h) for v,h,_ in new if v>start]
    need([r for r in new if r[0]<=start]==old and
         added==[(v,expected[v]) for v in range(max(start+1,t['base']),target+1)],
         'Module migration ledger differs')
    cols=('name','object_type','sha256')
    for db,owned in ((a,owned_a),(b,owned_b)):
        registered={name:(kind,digest) for name,kind,digest in module_rows(db,'core_module_objects',cols,ident)}
        need(registered==owned,'Module object registration differs from physical schema')
    if start==target:
        need(owned_a==owned_b,'Same-schema attach changed physical objects')
    if t['storage']=='none':
        need(not owned_b,'Stateless module owns schema objects')
    elif t['storage']=='records':
        need({n for n,(kind,_) in owned_b.items() if kind=='table'}==
             {t['prefix']+'records',t['prefix']+'record_rows'},'Record storage relations differ')
    else:
        need(any(kind=='table' for kind,_ in owned_b.values()),'SQL module has no owned table')


def compare_sqlite(before,after,t,default_state,seconds):
    deadline=time.monotonic()+seconds
    with D['readonly'](before,deadline) as a,D['readonly'](after,deadline) as b:
        for db in (a,b):
            need(db.execute('PRAGMA user_version').fetchone()==(t['core_schema'],) and
                 db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and
                 db.execute('PRAGMA foreign_key_check').fetchone() is None,
                 'Module rehearsal integrity or core schema differs')
        fa,oa=schema_rows(a,t['prefix']);fb,ob=schema_rows(b,t['prefix'])
        need(fa==fb,'Unrelated physical schema changed')
        check_registry(a,b,t,oa,ob)
        old,new=D['tables'](a),D['tables'](b)
        need(set(old)<=set(new) and all(set(cols)<=set(new[name]) for name,cols in old.items()),
             'Existing table or column removed')
        added=set(new)-set(old)
        need(all(n==SEQUENCE or n.startswith(t['prefix']) for n in added),'Unexpected new table')
        for n in added-{SEQUENCE}:
            need(b.execute('SELECT 1 FROM '+D['quoted'](n)+' LIMIT 1').fetchone() is None,
                 'Unexpected seeded module data')
        state_where=" WHERE space='core' AND record_key='module-state.dat'"
        state_select='SELECT format,payload,revision,updated_at FROM core_records'+state_where
        check_state(a.execute(state_select).fetchall(),b.execute(state_select).fetchall(),t['id'],default_state)
        last=a.execute('SELECT coalesce(max(event_id),0) FROM core_operation_events').fetchone()[0]
        seq=a.execute("SELECT seq FROM sqlite_sequence WHERE name='core_operation_events'").fetchall() if SEQUENCE in old else []
        need(len(seq)<=1 and (not seq or seq[0][0]>=last),'Invalid old event sequence')
        event_id=max(last,seq[0][0] if seq else 0)+1
        events=b.execute('SELECT event_id,kind,actor_id,subject,revision,occurred_at,detail_json,domain '
                         'FROM core_operation_events WHERE event_id>?',(last,)).fetchall()
        need(len(events)==1 and events[0][:5]==(event_id,'module.package.committed',None,t['transaction'],t['target'])
             and type(events[0][5]) is int and events[0][5]>=0 and events[0][6:]==('{}','core'),
             'Unexpected native operation event')
        need(b.execute("SELECT seq FROM sqlite_sequence WHERE name='core_operation_events'").fetchall()==[(event_id,)],
             'Unexpected event sequence allocation')
        count=0
        for name,cols in old.items():
            where,args='',()
            if name in REGISTRY:
                where,args=' WHERE module_id<>?',(t['id'],)
            elif name==STATE:
                where=" WHERE NOT(space='core' AND record_key='module-state.dat')"
            elif name==EVENT:
                count+=D['compare_rows'](D['rows'](a,name,cols),D['rows'](b,name,cols,' WHERE event_id<=?',(last,)),deadline)
                continue
            elif name==SEQUENCE:
                where=" WHERE name<>'core_operation_events'"
            count+=D['compare_rows'](D['rows'](a,name,cols,where,args),D['rows'](b,name,cols,where,args),deadline)
        if SEQUENCE not in old:
            need(b.execute("SELECT name FROM sqlite_sequence WHERE name<>'core_operation_events'").fetchone() is None,
                 'Unexpected sequence introduced')
        need(time.monotonic()<deadline,'Database comparison deadline exceeded')
        return {'format':FORMAT,'backend':'sqlite','existing_data_preserved':True,
                'unrelated_schema_preserved':True,'module_registration_verified':True,
                'activation_requested':False,'integrity':True,'foreign_keys':True,
                'existing_rows_checked':count,'added_tables':len(added),'apply_authorized':False}


def compare_module_data(backend,before,after,evidence,receipt,base_digest,default_state,seconds):
    """Common admission boundary; dispatch to a qualified physical reader."""
    need(backend==evidence['backend'] and backend in P['BACKENDS'],'Database backend identity differs')
    need(type(seconds) is int and seconds>0,'Invalid comparison deadline')
    t=transition(evidence,receipt,base_digest)
    if backend=='sqlite':
        return compare_sqlite(before,after,t,default_state,seconds)
    raise ValueError('PostgreSQL native module snapshot and update preservation not qualified')


def verify_files_only(backend,snapshot,evidence,base_digest,seconds):
    """Prove an existing registration against unchanged signed schema inputs.

    The caller separately verifies byte-for-byte equality of the database
    before and after the code-only rehearsal. Do not call native attach:
    it writes registration/state/event records even at the same schema.
    """
    need(backend==evidence['backend']=='sqlite' and type(seconds) is int and seconds>0,
         'Qualified SQLite module snapshot required')
    t=schema_transition(evidence,base_digest)
    need(evidence['effect']=='files-only' and t['from']==t['target'] and
         t['from']>0 and not evidence['native_steps'],'Registered files-only module required')
    deadline=time.monotonic()+seconds
    with D['readonly'](snapshot,deadline) as db:
        need(db.execute('PRAGMA user_version').fetchone()==(t['core_schema'],) and
             db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and
             db.execute('PRAGMA foreign_key_check').fetchone() is None,
             'Files-only module snapshot integrity or core schema differs')
        _,owned=schema_rows(db,t['prefix'])
        check_registry(db,db,t,owned,owned)
        need(time.monotonic()<deadline,'Database comparison deadline exceeded')
    return {'format':FORMAT,'backend':'sqlite','existing_data_preserved':True,
            'unrelated_schema_preserved':True,'module_registration_verified':True,
            'activation_requested':False,'activation_preserved':True,
            'integrity':True,'foreign_keys':True,'apply_authorized':False}


def equivalent_snapshot(expected,observed,schema,seconds):
    """SQLite backup/restore may change file headers; compare logical bytes.

    Compare all schema declarations, typed rows, sequences, integrity and
    foreign keys. Used only for a DB-changing admitted module image;
    files-only transactions still require identical snapshot SHA-256.
    """
    need(P['number'](schema) and type(seconds) is int and seconds>0,
         'Invalid module snapshot comparison')
    deadline=time.monotonic()+seconds
    with D['readonly'](expected,deadline) as a,D['readonly'](observed,deadline) as b:
        for db in (a,b):
            need(db.execute('PRAGMA user_version').fetchone()==(schema,) and
                 db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and
                 db.execute('PRAGMA foreign_key_check').fetchone() is None,
                 'Module snapshot integrity differs')
        query="SELECT type,name,tbl_name,sql FROM main.sqlite_schema ORDER BY type,name"
        need(a.execute(query).fetchall()==b.execute(query).fetchall(),'Published module schema differs')
        tables=D['tables'](a)
        need(tables==D['tables'](b),'Published module tables differ')
        count=0
        for name,cols in tables.items():
            count+=D['compare_rows'](D['rows'](a,name,cols),D['rows'](b,name,cols),deadline)
        need(time.monotonic()<deadline,'Module snapshot comparison deadline exceeded')
    return count
