#!/usr/bin/env python3
"""Independent, read-only SQLite rehearsal data comparison.

The first candidate admits additive/preserving migrations only. A deliberate
transformation of existing values needs a separately reviewed invariant
contract; a successful integrity_check alone is not data preservation.
"""
from contextlib import contextmanager
import base64
import hashlib
import json
import os
import stat
from itertools import zip_longest
from pathlib import Path
import re
import runpy
import sqlite3
import time

CHECKPOINT = re.compile(r'[0-9]{8}-[0-9]{6}-[a-f0-9]{16}\Z')


def need(ok,message):
    if not ok:
        raise ValueError(message)


def quoted(name):
    need(type(name) is str and name and '\x00' not in name,'Invalid SQLite identifier')
    return '"' + name.replace('"','""') + '"'


def no_sidecars(path):
    for suffix in ('-wal','-shm','-journal'):
        item=Path(str(path)+suffix)
        need(not item.exists() and not item.is_symlink(),'Unsealed rehearsal database')


@contextmanager
def readonly(path,deadline):
    path=Path(path)
    need(path.is_absolute() and path.resolve(strict=True)==path and path.is_file() and
         path.stat().st_nlink==1 and not path.stat().st_mode&0o077,
         'Private rehearsal database required')
    no_sidecars(path)
    db=sqlite3.connect(path.as_uri()+'?mode=ro',uri=True)
    try:
        db.execute('PRAGMA trusted_schema=OFF')
        db.execute('PRAGMA query_only=ON')
        db.set_progress_handler(lambda: int(time.monotonic()>=deadline),1000)
        yield db
    finally:
        db.close()
        no_sidecars(path)


def tables(db):
    result={}
    for schema,name,kind,_,_,_ in db.execute('PRAGMA main.table_list'):
        if schema!='main' or name=='sqlite_schema':
            continue
        if kind=='view':
            continue
        need(kind=='table','Virtual or shadow table needs independent data review')
        if name.startswith('sqlite_') and name!='sqlite_sequence':
            continue
        cols=[r[1] for r in db.execute('PRAGMA main.table_xinfo('+quoted(name)+')')]
        need(cols and len(cols)==len(set(cols)),'Invalid table columns')
        result[name]=cols
    return result


def rows(db,table,cols,where='',args=()):
    # Type tags distinguish integer/real and text/blob, even when values
    # compare equal. Cast text to bytes so embedded NUL or malformed UTF-8
    # cannot be normalized by the Python driver. Preserve duplicates.
    names=[quoted(c) for c in cols]
    fields=','.join('typeof({0}),CASE WHEN typeof({0})=\'text\' THEN CAST({0} AS BLOB) ELSE {0} END'.format(c)
                    for c in names)
    ordering=','.join('typeof({0}) COLLATE BINARY,{0} COLLATE BINARY'.format(c) for c in names)
    return db.execute('SELECT '+fields+' FROM '+quoted(table)+where+' ORDER BY '+ordering,args)


def compare_rows(before,after,deadline):
    count=0
    sentinel=object()
    for a,b in zip_longest(before,after,fillvalue=sentinel):
        need(a==b,'Existing database records differ')
        count+=1
        if count%1024==0:
            need(time.monotonic()<deadline,'Database comparison deadline exceeded')
    return count


def independent_objects(db):
    return db.execute("SELECT type,name,tbl_name,sql FROM sqlite_schema "
                      "WHERE substr(name,1,7)<>'sqlite_' AND "
                      "(substr(name,1,5)<>'core_' OR substr(tbl_name,1,5)<>'core_') "
                      "ORDER BY type,name").fetchall()


def image_stamp(st):
    return (st.st_dev,st.st_ino,st.st_mode,st.st_uid,st.st_gid,st.st_nlink,
            st.st_size,st.st_mtime_ns,st.st_ctime_ns)


def image_digest(path,deadline):
    """Measure sealed, private snapshots; do not cache between comparisons."""
    path=Path(path)
    need(path.is_absolute() and path.resolve(strict=True)==path,'Canonical comparison snapshot required')
    no_sidecars(path)
    fd=os.open(path,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
    with os.fdopen(fd,'rb') as f:
        start=os.fstat(f.fileno());stamp=image_stamp(start)
        need(stat.S_ISREG(start.st_mode) and start.st_nlink==1 and not start.st_mode&0o077,
             'Invalid comparison snapshot')
        digest=hashlib.sha256();count=0
        while block:=f.read(1024*1024):
            count+=len(block);digest.update(block)
            need(count<=start.st_size and time.monotonic()<deadline,'Database image comparison exceeded bounds')
        need(count==start.st_size and image_stamp(os.fstat(f.fileno()))==stamp and
             image_stamp(path.lstat())==stamp,'Database image changed during comparison')
    no_sidecars(path)
    return (digest.hexdigest(),stamp)


def compare_data(before,after,source,target,steps,checkpoint,plan_id,seconds):
    """Compare every existing ordinary table/column and exact new receipts.

    No raw values, table names or credentials enter the returned receipt.
    All source and target paths must be isolated single-file snapshots.
    """
    need(type(seconds) is int and seconds>0,'Invalid comparison deadline')
    deadline=time.monotonic()+seconds
    exact=None
    if not steps:
        need(source==target and checkpoint is None,'Files-only rehearsal has migration effects')
        # Bind byte equality before either SQL connection is opened. The
        # private snapshot identities must remain stable through the checks.
        left=image_digest(before,deadline);right=image_digest(after,deadline)
        if left[0]==right[0]: exact=(left,right)
    with readonly(before,deadline) as a,readonly(after,deadline) as b:
        for db,version in ((a,source),(b,target)):
            need(db.execute('PRAGMA user_version').fetchone()==(version,) and
                 db.execute('PRAGMA integrity_check').fetchall()==[('ok',)] and
                 db.execute('PRAGMA foreign_key_check').fetchone() is None,
                 'Rehearsal database integrity or version differs')
        need(independent_objects(a)==independent_objects(b),
             'Independent database objects differ')
        old,new=tables(a),tables(b)
        need(set(old)<=set(new),'Existing database table removed')
        need(all(set(cols)<=set(new[name]) for name,cols in old.items()),
             'Existing database column removed')
        if steps:
            need(type(checkpoint) is str and CHECKPOINT.fullmatch(checkpoint) and
                 'core_schema_migrations' in old and 'core_database_updates' in old,
                 'Missing native migration receipt')
            actual=b.execute('SELECT version,sha256,checkpoint_id FROM core_schema_migrations WHERE version>? ORDER BY version',(source,)).fetchall()
            expected=[(int(v),h,checkpoint) for v,h in sorted(steps.items(),key=lambda x:int(x[0]))]
            need(actual==expected,'New core migration receipts differ')
            receipt=b.execute('SELECT plan_id,source_schema,target_schema FROM core_database_updates WHERE checkpoint_id=?',(checkpoint,)).fetchall()
            need(receipt==[(plan_id,source,target)] and
                 a.execute('SELECT 1 FROM core_database_updates WHERE checkpoint_id=?',(checkpoint,)).fetchone() is None,
                 'Native database update receipt differs')
        if exact is not None:
            # Exact equality of independently measured sealed database
            # bytes proves equality of all typed rows, duplicates, sequences
            # and objects. Keep the two native integrity/FK/schema checks
            # above and the same exact row-count evidence; avoid sorting all
            # columns twice on every files-only core update. Different bytes
            # retain the full logical comparison (including type tags).
            count=sum(a.execute('SELECT COUNT(*) FROM '+quoted(name)).fetchone()[0]
                      for name in old)
            for path,measured in zip((before,after),exact):
                no_sidecars(path)
                need(image_stamp(Path(path).lstat())==measured[1],
                     'Database image changed during row counting')
            need(time.monotonic()<deadline,'Database comparison deadline exceeded')
            return {'existing_tables':len(old),'existing_rows':count,'added_tables':0,
                    'existing_data_preserved':True,'integrity':True,'foreign_keys':True}
        count=0
        for name,cols in old.items():
            where,args='',()
            if steps and name=='core_schema_migrations':
                where,args=' WHERE version<=?',(source,)
            elif steps and name=='core_database_updates':
                where,args=' WHERE checkpoint_id<>?',(checkpoint,)
            # No new sequence for an old table; a newly added table can
            # have its own sequence. Avoid an unbounded IN parameter list.
            if name=='sqlite_sequence':
                before_rows=rows(a,name,cols)
                idx=cols.index('name')*2+1
                known={n.encode('utf-8') for n in old}
                after_rows=(r for r in rows(b,name,cols) if r[idx] in known)
            else:
                before_rows=rows(a,name,cols)
                after_rows=rows(b,name,cols,where,args)
            count+=compare_rows(before_rows,after_rows,deadline)
        if 'sqlite_sequence' not in old and 'sqlite_sequence' in new:
            for (name,) in b.execute('SELECT name FROM sqlite_sequence'):
                need(name not in old,'Sequence introduced for existing table')
        need(time.monotonic()<deadline,'Database comparison deadline exceeded')
        return {'existing_tables':len(old),'existing_rows':count,'added_tables':len(set(new)-set(old)),
                'existing_data_preserved':True,'integrity':True,'foreign_keys':True}


# Backend-neutral protected undo envelope. The host chooses the database
# engine independently of the signed package. SQLite retains its old
# physical snapshot digest; PostgreSQL binds the ZIP and signed full-state
# evidence together. The envelope is not a native archive verifier or
# permission to open a database backend.
UNDO_FORMAT='skybridge.cms.update-database-checkpoint/1'
UNDO_MEMBERS={'sqlite':('before.sqlite3',),'postgresql':('before.json','before.zip')}
HEX32=re.compile(r'[a-f0-9]{32}\Z')
HEX64=re.compile(r'[a-f0-9]{64}\Z')


def digest(value):
    return type(value) is str and HEX64.fullmatch(value) is not None


def database_backend(host):
    # The original host ABI was exclusively SQLite. Keep that ABI for
    # already-enrolled SQLite hosts and old fixture adapters. New native
    # hosts must expose their independently enrolled engine explicitly.
    engine=getattr(host,'database_backend',lambda:'sqlite')()
    need(type(engine) is str and engine in UNDO_MEMBERS,'Unknown enrolled database backend')
    return engine


def checkpoint_context(engine,operation,offer_sha,schema):
    need(type(engine) is str and engine in UNDO_MEMBERS and
         type(operation) is str and HEX32.fullmatch(operation) and digest(offer_sha) and
         type(schema) is int and schema>0,'Invalid database checkpoint context')
    return {'format':UNDO_FORMAT,'backend':engine,'operation_id':operation,
            'offer_sha256':offer_sha,'schema':schema}


def checkpoint_member(root,name,opened,budget):
    # Reuse the protected package descriptor opener, including private
    # ancestry, owner/mode, hardlink and unchanged-inode checks.
    need(type(budget) is int and budget>0,'Invalid checkpoint byte budget')
    root=Path(root)
    need(root.is_absolute() and root.resolve(strict=True)==root,'Canonical checkpoint directory required')
    role={'uid':os.geteuid(),'gid':root.stat().st_gid}
    with opened(root,name,role,True) as (f,s):
        need(0<s.st_size<=budget,'Database checkpoint size differs')
        return {'path':name,'bytes':s.st_size,'sha256':hashlib.file_digest(f,'sha256').hexdigest()}


def checkpoint_record(job,engine,operation,offer_sha,schema,budget,opened):
    context=checkpoint_context(engine,operation,offer_sha,schema)
    need(type(budget) is int and budget>0,'Invalid database checkpoint byte budget')
    job=Path(job);remaining=budget;members=[]
    if engine=='sqlite': no_sidecars(job/'before.sqlite3')
    for name in UNDO_MEMBERS[engine]:
        row=checkpoint_member(job,name,opened,remaining)
        remaining-=row['bytes'];members.append(row)
    if engine=='sqlite': no_sidecars(job/'before.sqlite3')
    return dict(context,members=members)


def checkpoint_shape(record,context):
    need(type(record) is dict and set(record)==set(context)|{'members'} and
         {k:record[k] for k in context}==context and
         type(record['schema']) is int,'Database checkpoint context differs')
    members=record['members'];names=UNDO_MEMBERS[context['backend']]
    need(type(members) is list and len(members)==len(names),'Incomplete database checkpoint inventory')
    for row,name in zip(members,names):
        need(type(row) is dict and set(row)=={'path','bytes','sha256'} and row['path']==name and
             type(row['bytes']) is int and row['bytes']>0 and digest(row['sha256']),
             'Invalid database checkpoint member')
    return sum(row['bytes'] for row in members)


def checkpoint_pin(record):
    # Preserve the old SQLite backup_sha meaning. The multi-file backend
    # has a distinct canonical digest of the complete operation-bound pair.
    if record['backend']=='sqlite': return record['members'][0]['sha256']
    return hashlib.sha256(json.dumps(record,sort_keys=True,separators=(',',':'),ensure_ascii=False,
                                     allow_nan=False).encode('utf-8')).hexdigest()


def journal_schema(j):
    source=j['core'] if 'core' in j else j['source']
    return source['schema']


def verify_checkpoint(job,j,engine,opened):
    # Old durable journals have neither of these fields. They can only
    # recover through the old SQLite ABI, never as a PostgreSQL checkpoint.
    typed='database_backend' in j
    need(typed==('database_checkpoint' in j),'Incomplete database journal binding')
    need(j.get('database_backend','sqlite')==engine,'Database backend changed during update')
    pin=j['backup_sha']
    if not typed:
        need(engine=='sqlite','Legacy journal cannot select PostgreSQL')
        if pin is None:
            need(not j['mutating'],'Missing legacy recovery snapshot');return None
        need(digest(pin),'Invalid legacy recovery snapshot digest')
        path=Path(job)/'before.sqlite3';no_sidecars(path)
        # Preserve the previous unlimited legacy snapshot size contract.
        row=checkpoint_member(job,path.name,opened,path.lstat().st_size)
        no_sidecars(path);need(row['sha256']==pin,'Legacy recovery snapshot differs')
        return None
    record=j['database_checkpoint']
    if pin is None:
        need(record is None and not j['mutating'],'Incomplete database recovery checkpoint')
        return None
    context=checkpoint_context(engine,j['id'],j['offer_sha256'],journal_schema(j))
    budget=checkpoint_shape(record,context)
    need(digest(pin) and checkpoint_pin(record)==pin,'Database checkpoint pin differs')
    observed=checkpoint_record(job,engine,j['id'],j['offer_sha256'],context['schema'],budget,opened)
    need(observed==record,'Database checkpoint bytes differ')
    return record


def capture_sqlite_checkpoint(host,state,site,job,j,limits,K,S):
    need(database_backend(host)=='sqlite' and j['database_backend']=='sqlite',
         'SQLite checkpoint backend differs')
    snap=Path(state)/('snapshot-'+j['id']+'.sqlite3')
    host.snapshot(site,snap);no_sidecars(snap)
    snapshot=checkpoint_member(state,snap.name,K['opened'],limits['expanded_bytes'])
    role={'uid':os.geteuid(),'gid':Path(state).stat().st_gid}
    K['transfer'](state,snap.name,role,snapshot,private=True,dest=job/'before.sqlite3',dest_root=job)
    S['fsync_dir'](job)
    record=checkpoint_record(job,'sqlite',j['id'],j['offer_sha256'],journal_schema(j),
                             limits['expanded_bytes'],K['opened'])
    need(checkpoint_pin(record)==snapshot['sha256'],'Recovery copy differs from rehearsal snapshot')
    return snapshot,record


def same_sqlite(host,site,job,expected,E,K):
    need(database_backend(host)=='sqlite','SQLite comparison backend differs')
    path=job/'comparison.sqlite3'
    if E['node'](path) is not None:
        s=path.lstat();need(stat.S_ISREG(s.st_mode) and s.st_nlink==1 and
                              s.st_uid==os.geteuid(),'Invalid comparison snapshot')
        E['remove'](path)
    host.snapshot(site,path);no_sidecars(path)
    row=checkpoint_member(job,path.name,K['opened'],path.lstat().st_size)
    no_sidecars(path)
    return path,row['sha256']==expected


# Legacy generations and site-scoped generations use distinct signed binding domains.
PGI=runpy.run_path(str(Path(__file__).with_name('update-agent-package-pg-identity.py')))
PG_GENERATION=PGI['LEGACY']
PG_ACTIVE='cms_adapter_fixture'
PG_CANDIDATE='cms_adapter_fixture_candidate'
PG_PREVIOUS='cms_adapter_fixture_previous'
PG_OWNER='cms_fixture_owner'
PG_ADMIN='cms_fixture_admin'
PG_STATE_DOMAIN=b'SkyBridge PostgreSQL update before-state v1\n'
PG_BINDING_DOMAIN=b'SkyBridge PostgreSQL native generation binding v1\n'
PG_FORWARD_DOMAIN=b'SkyBridge PostgreSQL native forward generation binding v2\n'
PG_SITE_DOMAIN=b'SkyBridge PostgreSQL site generation binding v3\n'


def native_state(job,name,opened,budget=2*2**20,*,verify=None,domain=PG_STATE_DOMAIN):
    record=checkpoint_member(job,name,opened,budget)
    role={'uid':os.geteuid(),'gid':Path(job).stat().st_gid}
    with opened(job,name,role,True) as (f,s):
        raw=f.read(budget+1)
        need(len(raw)==record['bytes'] and hashlib.sha256(raw).hexdigest()==record['sha256'],
             'Native state evidence changed')
    envelope=json.loads(raw)
    need(type(envelope) is dict and set(envelope)=={'payload','signature'} and
         type(envelope['signature']) is str and re.fullmatch(r'[a-f0-9]{128}',envelope['signature']),
         'Invalid native signed-state envelope')
    wire=base64.b64decode(envelope['payload'],validate=True)
    if verify is not None:
        # Trust is provided by the independently enrolled test controller,
        # not by a journal, package, envelope or candidate database.
        need(callable(verify),'Invalid native evidence verifier')
        need(verify(domain+wire,bytes.fromhex(envelope['signature'])) is True,
             'Native signature verification refused')
    payload=json.loads(wire)
    need(type(payload) is dict,'Invalid native state payload')
    return record,payload


def native_json_digest(value):
    return hashlib.sha256(json.dumps(value,ensure_ascii=False,separators=(',',':'),allow_nan=False).encode()).hexdigest()


def forward_binding(j,source,candidate,prior,target,observation,contract):
    """Version-independent binding for a reviewed additive fixture migration.

    A real site needs a separately qualified native PostgreSQL executor.
    This checks independently supplied pins and signed evidence; it does not
    execute SQL or authorize a package to select its own migration policy.
    """
    need(j.get('format')=='skybridge.cms.core-transaction/1' and 'core' not in j and
         type(contract) is dict and set(contract)=={'source_schema','target_schema','logical_sha256','physical_sha256'} and
         all(type(contract[k]) is int and 0<contract[k]<2**31 for k in ('source_schema','target_schema')) and
         contract['source_schema']<contract['target_schema'] and
         (j['source']['schema'],j['target']['schema'])==(contract['source_schema'],contract['target_schema']) and
         all(digest(contract[k]) for k in ('logical_sha256','physical_sha256')),
         'Reviewed native forward contract required')
    source_schema,target_schema=contract['source_schema'],contract['target_schema']
    migration=observation.get('migration')
    need(type(migration) is dict and set(migration)=={'status','checkpoint_id','plan_id','logical_sha256',
         'physical_sha256','state_sha256'} and migration['status']=='MIGRATED_FIXTURE_NOT_ADMITTED' and
         type(migration['checkpoint_id']) is str and CHECKPOINT.fullmatch(migration['checkpoint_id']) and
         all(migration[k]==contract[k] for k in ('logical_sha256','physical_sha256')) and
         migration['state_sha256']==native_json_digest(candidate['state']),
         'Native migration receipt differs')
    expected=native_json_digest({'format':1,'source_schema':source_schema,'target_schema':target_schema,
        'operation_id':j['id'],'offer_sha256':j['offer_sha256'],'checkpoint_id':migration['checkpoint_id'],
        'source_plan_sha256':source['plan_sha256'],'target_plan_sha256':candidate['plan_sha256'],
        'before_state_sha256':prior['sha256'],'logical_sha256':contract['logical_sha256'],
        'physical_sha256':contract['physical_sha256']})
    need(migration['plan_id']==j['plan_id']==expected and
         source['plan_sha256']!=candidate['plan_sha256'] and source['schema_sha256']!=candidate['schema_sha256'],
         'Native forward plan identity differs')
    before,after=source['state'],candidate['state']
    old,new=before['tables'],after['tables']
    receipts={'core_schema_migrations','core_database_updates'}
    # The generic additive fixture permits new empty tables and changes to
    # migration receipts only. Business-data transformations need a distinct
    # reviewed native plan and must not silently pass this conservative check.
    need(set(old)<=set(new) and receipts<=set(old) and
         before['sequences']==after['sequences'] and
         all(new[name]==row for name,row in old.items() if name not in receipts) and
         all(new[name]['rows']==0 for name in set(new)-set(old)) and
         new['core_schema_migrations']['rows']==old['core_schema_migrations']['rows']+target_schema-source_schema and
         new['core_database_updates']['rows']==old['core_database_updates']['rows']+1,
         'Native forward state preservation differs')
    return migration


def generation_plan(job,j,cluster,source_oid,candidate_oid,opened,*,verify_native=None,migration_contract=None,enrolled_scope=None):
    need(j['database_backend']=='postgresql' and j['mutating'] is True and
         type(cluster) is str and re.fullmatch(r'[1-9][0-9]{0,19}',cluster) and
         all(type(v) is int and 0<v<2**32 for v in (source_oid,candidate_oid)) and source_oid!=candidate_oid,
         'Invalid PostgreSQL generation identity')
    scoped=enrolled_scope is not None
    names=PGI['scope'](enrolled_scope) if scoped else PGI['FIXTURE']
    if scoped:
        need(callable(verify_native) and names['cluster_id']==cluster,
             'Scoped generation requires independent native trust and cluster identity')
    checkpoint=verify_checkpoint(job,j,'postgresql',opened)
    need(checkpoint is not None,'Missing PostgreSQL undo evidence')
    schema=journal_schema(j)
    target_schema=j.get('target',{}).get('schema',schema) if 'core' not in j else schema
    need(type(schema) is int and type(target_schema) is int,'Invalid generation schema pair')
    forward=target_schema!=schema
    need(not forward or (not scoped and schema<target_schema and callable(verify_native)),
         'Native forward site updates require a qualified executor; fixture signatures required')
    need(forward or migration_contract is None,'Unexpected files-only migration contract')
    prior,source=native_state(job,'before.json',opened,verify=verify_native)
    target,candidate=native_state(job,'candidate.json',opened,verify=verify_native)
    need(prior==checkpoint['members'][0] and source['backend']==candidate['backend']=='postgresql' and
         source['database']==names['active'] and candidate['database']==names['candidate'] and
         source['operation_id']==candidate['operation_id']==j['id'] and
         source['offer_sha256']==candidate['offer_sha256']==j['offer_sha256'] and
         source['logical_schema']==schema and candidate['logical_schema']==target_schema and
         source['site_id']==candidate['site_id'] and type(source['site_id']) is str and HEX32.fullmatch(source['site_id']) and
         source['roles']==candidate['roles']=={'owner':names['owner'],'runtime':names['runtime']} and
         all(digest(p[k]) for p in (source,candidate) for k in ('plan_sha256','schema_sha256')),
         'Native generation context differs')
    identity,observation=native_state(job,'generation.json',opened,verify=verify_native,
        domain=PG_SITE_DOMAIN if scoped else (PG_FORWARD_DOMAIN if forward else PG_BINDING_DOMAIN))
    expected={'format':'skybridge.cms.native-generation-binding/2' if forward else 'skybridge.cms.native-generation-binding/1',
         'operation_id':j['id'],'offer_sha256':j['offer_sha256'],'source_oid':source_oid,'candidate_oid':candidate_oid,
         'before_state_sha256':prior['sha256'],'candidate_state_sha256':target['sha256']}
    plan={'format':PG_GENERATION,'backend':'postgresql','operation_id':j['id'],
            'offer_sha256':j['offer_sha256'],'backup_sha256':j['backup_sha'],
            'cluster_id':cluster,'site_id':source['site_id'],'owner':names['owner'],
            'source_oid':source_oid,'candidate_oid':candidate_oid,'candidate_state':target,'native_binding':identity}
    if scoped:
        need(source['site_id']==names['site_id'],'Native state belongs to another enrolled site')
        archive=checkpoint['members'][1]
        expected.update(format='skybridge.cms.native-generation-binding/3', scope=names,
                        cluster_id=cluster, archive_sha256=archive['sha256'], archive_bytes=archive['bytes'],
                        source_schema=schema,target_schema=target_schema)
        plan.update(format=PGI['GENERATION'],scope=names)
    if forward:
        migration=forward_binding(j,source,candidate,prior,target,observation,migration_contract)
        archive=checkpoint['members'][1]
        expected.update(cluster_id=cluster,archive_sha256=archive['sha256'],archive_bytes=archive['bytes'],
                        migration=migration)
        plan.update(source_schema=schema,target_schema=target_schema,migration=migration)
    else:
        need(source['plan_sha256']==candidate['plan_sha256'] and
             source['schema_sha256']==candidate['schema_sha256'] and source['state']==candidate['state'],
             'Native generation evidence differs from files-only plan')
    need(observation==expected,'Native generation identity binding differs')
    return plan


def generation_sql(plan,forward):
    """Fixed generation SQL, never interpolate package names or DDL.

    Execute from a trusted local maintenance connection in one PostgreSQL
    transaction. Both databases remain closed on either side. Native rename
    locks and the transaction prevent a half-published canonical name.
    """
    need(type(forward) is bool,'Invalid generation switch direction')
    identity=PGI['plan_scope'](plan)
    active,candidate,previous,owner,admin=[identity[k] for k in
        ('active','candidate','previous','owner','admin')]
    a,c,p=[PGI['sql_name'](plan,n) for n in (active,candidate,previous)]
    cluster=plan['cluster_id'];source=plan['source_oid'];target=plan['candidate_oid']
    old=f"active_oid={source} AND candidate_oid={target} AND previous_oid IS NULL"
    new=f"active_oid={target} AND previous_oid={source} AND candidate_oid IS NULL"
    before,after=(old,new) if forward else (new,old)
    commands=(f'ALTER DATABASE {a} RENAME TO {p}',
              f'ALTER DATABASE {c} RENAME TO {a}') if forward else (
              f'ALTER DATABASE {a} RENAME TO {c}',
              f'ALTER DATABASE {p} RENAME TO {a}')
    return f"""BEGIN;
SET LOCAL lock_timeout='5s'; SET LOCAL statement_timeout='30s'; SET LOCAL search_path TO pg_catalog,pg_temp;
SELECT pg_catalog.pg_advisory_xact_lock(483211,912003);
DO $cms_generation$
DECLARE active_oid bigint; candidate_oid bigint; previous_oid bigint;
BEGIN
    IF current_database()<>'postgres' OR session_user<>'{admin}' OR current_user<>session_user
        OR inet_server_addr() IS NOT NULL OR pg_is_in_recovery()
        OR (SELECT system_identifier::text FROM pg_catalog.pg_control_system())<>'{cluster}'
    THEN RAISE EXCEPTION 'Wrong PostgreSQL qualification controller'; END IF;
    PERFORM pg_catalog.pg_stat_clear_snapshot();
    IF (SELECT count(*) FROM pg_catalog.pg_database WHERE datname IN
        ('{active}','{candidate}','{previous}'))<>2 OR EXISTS (
        SELECT 1 FROM pg_catalog.pg_database d WHERE d.datname IN
        ('{active}','{candidate}','{previous}') AND
        (d.datallowconn OR d.datconnlimit<>0 OR d.datistemplate OR
         pg_catalog.pg_get_userbyid(d.datdba)<>'{owner}' OR
         EXISTS (SELECT 1 FROM pg_catalog.pg_stat_activity a WHERE a.datid=d.oid) OR
         EXISTS (SELECT 1 FROM pg_catalog.pg_prepared_xacts p WHERE p.database=d.datname)))
    THEN RAISE EXCEPTION 'PostgreSQL generations not closed and drained'; END IF;
    SELECT oid::bigint INTO active_oid FROM pg_catalog.pg_database WHERE datname='{active}';
    SELECT oid::bigint INTO candidate_oid FROM pg_catalog.pg_database WHERE datname='{candidate}';
    SELECT oid::bigint INTO previous_oid FROM pg_catalog.pg_database WHERE datname='{previous}';
    IF {after} THEN RETURN; END IF;
    IF NOT COALESCE(({before}),false) THEN
        RAISE EXCEPTION 'PostgreSQL generation identities differ'; END IF;
    EXECUTE '{commands[0]}';
    EXECUTE '{commands[1]}';
    SELECT oid::bigint INTO active_oid FROM pg_catalog.pg_database WHERE datname='{active}';
    SELECT oid::bigint INTO candidate_oid FROM pg_catalog.pg_database WHERE datname='{candidate}';
    SELECT oid::bigint INTO previous_oid FROM pg_catalog.pg_database WHERE datname='{previous}';
    IF NOT COALESCE(({after}),false) THEN
        RAISE EXCEPTION 'PostgreSQL generation switch readback differs'; END IF;
END
$cms_generation$;
COMMIT;"""


def verified_generation(job,j,opened,*,verify_native=None,migration_contract=None,enrolled_scope=None):
    """Revalidate the durable journal and native binding for every host step."""
    job=Path(job)
    need(job.name=='package-job-'+j['id'],'Unexpected generation job directory')
    role={'uid':os.geteuid(),'gid':job.parent.stat().st_gid}
    with opened(job.parent,'package-pending.json',role,True) as (f,s):
        need(0<s.st_size<=16*2**20,'Invalid generation journal size')
        persisted=json.loads(f.read(16*2**20+1))
        need(persisted==j,'Generation decision was not durably recorded')
    plan=j['database_generation']
    actual=generation_plan(job,j,plan['cluster_id'],plan['source_oid'],plan['candidate_oid'],opened,
                           verify_native=verify_native,migration_contract=migration_contract,enrolled_scope=enrolled_scope)
    need(actual==plan,'Protected generation plan differs')
    return actual


def switch_generation(job,j,forward,execute,opened,*,verify_native=None,migration_contract=None,enrolled_scope=None):
    """Replay the existing journal direction, not a second installer.

    Fixture-only maintenance executor is a trusted host callback. Do not
    reopen connections or delete the retained generation in this primitive.
    """
    need(type(forward) is bool and j['phase']==('switching' if forward else 'reverting') and callable(execute),
         'Durable generation decision required')
    plan=verified_generation(job,j,opened,verify_native=verify_native,migration_contract=migration_contract,enrolled_scope=enrolled_scope)
    execute(generation_sql(plan,forward))
