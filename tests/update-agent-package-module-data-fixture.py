#!/usr/bin/env python3
"""Independent synthetic native module DB fixtures; no test run on import."""
from contextlib import closing
import hashlib
import json
import shutil
import sqlite3

IDENT='fixture-update';PREFIX='mod_fixture_update__'
DDL='CREATE TABLE '+PREFIX+'items(id INTEGER PRIMARY KEY AUTOINCREMENT, value ANY) STRICT;'
INDEX='CREATE INDEX '+PREFIX+'value ON '+PREFIX+'items(value);'
BASE=hashlib.sha256(DDL.encode()).hexdigest();STEP=hashlib.sha256(INDEX.encode()).hexdigest()
TX='a'*32;ARCHIVE='b'*64;DEFAULT='{"other":true}'
ROOTS=['modules/'+IDENT]

def evidence(start,target,storage='sql'):
    chain={'2':STEP} if target==2 else {}
    return {'state':'MODULE_NATIVE_INPUTS_PREPARED_NOT_REVIEWED','id':IDENT,
            'source':{'version':'1.0.0'} if start else None,'target':{'version':'1.1.0'},
            'native_base':1,'native_from':start,'native_target':target,'native_chain':chain,
            'native_steps':chain if start==1 and target==2 else {},
            'storage':storage,'base_sql_sha256':BASE if storage=='sql' else None,
            'backend':'sqlite','effect':'migration' if start<target and storage!='none' else 'configuration',
            'core':{'schema':69},'archive':{'sha256':ARCHIVE},'old_roots':ROOTS if start else [],
            'roots':ROOTS,'activation_requested':False,'apply_authorized':False}


def receipt(e):
    return {'transaction':TX,'database':True,'id':IDENT,'from_schema':e['native_from'],
            'schema':e['native_target'],'version':e['target']['version'],
            'previous':e['source']['version'] if e['source'] else None,'sha256':ARCHIVE,
            'roots':{r:{'old':r in e['old_roots'],'new':r in e['roots']} for r in e['roots']}}


def register_objects(db):
    db.execute('DELETE FROM core_module_objects WHERE module_id=?',(IDENT,))
    for name,kind,sql in db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,?)=?",
                                    (len(PREFIX),PREFIX)).fetchall():
        db.execute('INSERT INTO core_module_objects VALUES(?,?,?,?)',
                   (name,IDENT,kind,hashlib.sha256(sql.encode()).hexdigest()))


def baseline(path,start,storage='sql',has_state=True):
    with closing(sqlite3.connect(path)) as db,db:
        db.executescript("""
        PRAGMA user_version=69;
        CREATE TABLE core_accounts(id INTEGER PRIMARY KEY, login TEXT) STRICT;
        INSERT INTO core_accounts VALUES(1,'account');
        CREATE TABLE core_user_sessions(id TEXT PRIMARY KEY, account_id INTEGER) STRICT;
        INSERT INTO core_user_sessions VALUES('session',1);
        CREATE TABLE core_module_schema(module_id TEXT PRIMARY KEY,table_prefix TEXT NOT NULL UNIQUE,
          storage TEXT NOT NULL,version INTEGER NOT NULL,updated_at INTEGER NOT NULL) STRICT;
        CREATE TABLE core_module_migrations(module_id TEXT NOT NULL,version INTEGER NOT NULL,
          sha256 TEXT NOT NULL,applied_at INTEGER NOT NULL,PRIMARY KEY(module_id,version)) STRICT,WITHOUT ROWID;
        CREATE TABLE core_module_objects(name TEXT PRIMARY KEY,module_id TEXT NOT NULL,
          object_type TEXT NOT NULL,sha256 TEXT NOT NULL) STRICT;
        CREATE TABLE core_records(space TEXT NOT NULL,record_key TEXT NOT NULL,format TEXT NOT NULL,
          payload TEXT NOT NULL,revision INTEGER NOT NULL DEFAULT 1,updated_at INTEGER NOT NULL,
          PRIMARY KEY(space,record_key)) STRICT,WITHOUT ROWID;
        CREATE TABLE core_record_rows(space TEXT,record_key TEXT,item_id TEXT,position INTEGER,fields_json TEXT);
        CREATE TABLE core_operation_events(event_id INTEGER PRIMARY KEY AUTOINCREMENT,kind TEXT NOT NULL,
          actor_id INTEGER,subject TEXT NOT NULL,revision INTEGER NOT NULL,occurred_at INTEGER NOT NULL,
          detail_json TEXT NOT NULL DEFAULT '{}',domain TEXT GENERATED ALWAYS AS ('core') VIRTUAL) STRICT;
        INSERT INTO core_operation_events(kind,subject,revision,occurred_at) VALUES('fixture.old','old',1,1);
        CREATE TABLE mod_other__data(id INTEGER PRIMARY KEY AUTOINCREMENT,value ANY) STRICT;
        INSERT INTO mod_other__data VALUES(1,'other');
        INSERT INTO core_module_schema VALUES('other','mod_other__','sql',1,1);
        INSERT INTO core_records VALUES('core','config.dat','json','{}',1,1);
        """)
        if has_state:
            db.execute("INSERT INTO core_records VALUES('core','module-state.dat','json',?,1,1)",(DEFAULT,))
        if start:
            db.execute(DDL)
            db.execute('INSERT INTO '+PREFIX+'items(value) VALUES(1),(1.0),(X\'31\'),(\'1\'),(NULL),(\'duplicate\'),(\'duplicate\')')
            db.execute('INSERT INTO core_module_schema VALUES(?,?,?,?,?)',(IDENT,PREFIX,storage,1,1))
            db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)',(IDENT,1,BASE,1))
            register_objects(db)
    path.chmod(0o600)


def native_effects(before,after,e):
    shutil.copyfile(before,after);after.chmod(0o600)
    start,target=e['native_from'],e['native_target'];storage=e['storage']
    digest=BASE if storage=='sql' else hashlib.sha256(b'').hexdigest()
    with closing(sqlite3.connect(after)) as db,db:
        if start==0:
            db.execute('INSERT INTO core_module_schema VALUES(?,?,?,?,?)',(IDENT,PREFIX,storage,1,2))
            db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)',(IDENT,1,digest,2))
            if storage=='sql': db.execute(DDL)
        if target==2:
            db.execute(INDEX)
            db.execute('INSERT INTO core_module_migrations VALUES(?,?,?,?)',(IDENT,2,STEP,2))
            db.execute('UPDATE core_module_schema SET version=2,updated_at=2 WHERE module_id=?',(IDENT,))
        register_objects(db)
        db.execute("INSERT INTO core_records VALUES('core','module-state.dat','json',?,1,2) "
                   "ON CONFLICT(space,record_key) DO UPDATE SET payload=excluded.payload,"
                   "revision=core_records.revision+1,updated_at=excluded.updated_at",
                   (json.dumps({'other':True,IDENT:False}),))
        db.execute("INSERT INTO core_operation_events(kind,subject,revision,occurred_at) "
                   "VALUES('module.package.committed',?,?,2)",(TX,target))
    return digest

