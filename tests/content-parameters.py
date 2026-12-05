#!/usr/bin/env python3
"""Exercise the actual parameter migration and bindings on SQLite."""
from document_fixture import insert_document
import sqlite3
from pathlib import Path
root = Path(__file__).resolve().parents[1] / 'system/core'
db = sqlite3.connect(':memory:', isolation_level=None)
db.executescript('PRAGMA foreign_keys=ON; PRAGMA trusted_schema=OFF;')
for name in ('schema.sql','content-schema.sql','content-language.sql','site-sections.sql','content-pages.sql'):
    db.executescript((root/name).read_text())
for key in ('news','blog','forum','gallery'):
    db.execute('INSERT INTO core_content_types(type_key,title) VALUES(?,?)',(key,key))
for key,kind,title in [('news','text','Location'),('blog','text','Location'),('forum','number','Location')]:
    binding=db.execute("SELECT parameter_key FROM core_content_fields WHERE type_key='news' AND field_key='location'").fetchone() if key=='blog' else None
    db.execute('INSERT INTO core_content_fields(type_key,field_key,title,field_type,parameter_key) VALUES(?,?,?,?,?)',(key,'location',title,kind,binding[0] if binding else None))
insert_document(db,"INSERT INTO core_content_entries(entry_id,type_key,title,body,locale,state,publish_at,created_at,updated_at) VALUES(?,'news','Title','Text','en','published',0,1,1)",('c-'+'a'*32,))
db.execute("INSERT INTO core_content_values(type_key,entry_id,field_key,value) VALUES('news',?,'location','Amsterdam')",('c-'+'a'*32,))
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('gallery','image','Image','image')")

n=0
def check(ok,label):
    global n
    assert ok,label
    n+=1
def reject(sql,args=()):
    try:
        db.execute(sql,args)
    except sqlite3.IntegrityError:
        check(True,'constraint')
        return
    raise AssertionError(sql)
def parameter(key,field='location'):
    return db.execute('SELECT parameter_key FROM core_content_fields WHERE type_key=? AND field_key=?',(key,field)).fetchone()[0]
p=parameter('news')
check(parameter('gallery','image').startswith('p-'),'stable built-in image parameter')
check(db.execute('SELECT value FROM core_content_values').fetchone()==('Amsterdam',),'migration preserves values')
check(p==parameter('blog'),'identical existing definitions consolidated')
check(p!=parameter('forum'),'different kinds not silently merged')
check(db.execute('SELECT count(*) FROM core_content_parameters').fetchone()==(3,),'migration has one identity per matching definition')
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type,public,parameter_key) VALUES('gallery','place','Place','text',1,?)",(p,))
check(parameter('gallery','place')==p,'explicit reuse with local name')
check(db.execute("SELECT public FROM core_content_fields WHERE type_key='news'").fetchone()==(0,),'local access is independent')
reject("INSERT INTO core_content_fields(type_key,field_key,title,field_type,parameter_key) VALUES('gallery','wrong','Wrong','number',?)",(p,))
reject("INSERT INTO core_content_fields(type_key,field_key,title,field_type,parameter_key) VALUES('gallery','duplicate','Duplicate','text',?)",(p,))
reject("UPDATE core_content_fields SET parameter_key=NULL WHERE type_key='news'")
reject("UPDATE core_content_fields SET parameter_key=? WHERE type_key='news'",(parameter('forum'),))
reject("UPDATE core_content_parameters SET field_type='date' WHERE parameter_key=?",(p,))
reject("DELETE FROM core_content_parameters WHERE parameter_key=?",(p,))
db.execute("INSERT INTO core_content_fields(type_key,field_key,title,field_type) VALUES('news','event-date','Date','date')")
check(parameter('news','event-date') is not None,'new independent field registers once')
check(db.execute('SELECT count(*) FROM core_content_parameters').fetchone()==(4,),'explicit reuse does not duplicate parameter')
check(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys')
print(f'PASS: {n} parameter catalog and binding checks; SQLite {sqlite3.sqlite_version}')
