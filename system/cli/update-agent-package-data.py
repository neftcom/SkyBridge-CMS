#!/usr/bin/env python3
"""Independent, read-only SQLite rehearsal data comparison.

The first candidate admits additive/preserving migrations only. A deliberate
transformation of existing values needs a separately reviewed invariant
contract; a successful integrity_check alone is not data preservation.
"""
from contextlib import contextmanager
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
