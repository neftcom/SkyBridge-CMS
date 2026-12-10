#!/usr/bin/env python3
"""Independent, read-only SQLite rehearsal data comparison.

The first candidate admits additive/preserving migrations only. A deliberate
transformation of existing values needs a separately reviewed invariant
contract; a successful integrity_check alone is not data preservation.
"""
from contextlib import contextmanager
import hashlib
import json
import os
import stat
from itertools import zip_longest
from pathlib import Path
import re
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


def compare_data(before,after,source,target,steps,checkpoint,plan_id,seconds):
    """Compare every existing ordinary table/column and exact new receipts.

    No raw values, table names or credentials enter the returned receipt.
    All source and target paths must be isolated single-file snapshots.
    """
    need(type(seconds) is int and seconds>0,'Invalid comparison deadline')
    deadline=time.monotonic()+seconds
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
        else:
            need(source==target and checkpoint is None,'Files-only rehearsal has migration effects')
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
