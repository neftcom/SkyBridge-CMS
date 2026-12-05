#!/usr/bin/env python3
"""Exercise the actual private chat search query on SQLite without PDO."""
import json
import sqlite3
import subprocess
from pathlib import Path
root=Path(__file__).resolve().parents[1]
spec=json.loads(subprocess.check_output(['php',str(root/'tests/chat-search-query.php')]))
db=sqlite3.connect(':memory:')
db.execute('PRAGMA foreign_keys=ON')
db.execute('CREATE TABLE core_accounts(id INTEGER PRIMARY KEY, login TEXT NOT NULL)')
db.execute('CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY)')
db.executemany('INSERT INTO core_accounts VALUES(?,?)',[(1,'alice'),(2,'bob')])
db.executescript((root/'system/core/access-schema.sql').read_text().split('CREATE TABLE core_project_permissions',1)[0])
db.executescript((root/'modules/ai-chat/schema.sql').read_text())
a,b='a'*32,'b'*32
db.executemany("INSERT INTO core_group_records(kind,group_id,title) VALUES('chat',?,'')",[(a,),(b,)])
db.executemany("INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,created_at) VALUES(?,'group','fixture',0)",[(a,),(b,)])
def msg(chat,body):
    return db.execute("INSERT INTO mod_ai_chat__messages(chat_id,sender_id,kind,body,locale,created_at) VALUES(?,1,'user',?,'en',0)",(chat,body)).lastrowid
old=msg(a,'Привет hidden')
other=msg(b,'Привет other')
x=msg(a,'Привет %_')
y=msg(a,'Привет newest')
z=msg(a,"x' OR 1=1 --")
n=0
def check(ok):
    global n
    assert ok
    n+=1
def results(term,offset=0,size=20):
    args=(a,old,term)
    return db.execute(spec['sql']['count'],args).fetchone()[0],db.execute(spec['sql']['items'],(*args,size,offset)).fetchall()
count,rows=results('Привет')
check(count==2 and [r[0] for r in rows]==[y,x])
check(all(r[0] not in (old,other) for r in rows))
check(results('Привет',0,1)[1][0][0]==y)
check(results('Привет',1,1)[1][0][0]==x)
check(results('%_')[0]==1 and results('%_')[1][0][0]==x)
check(results('привет')[0]==0)
check(results("x' OR 1=1 --")[1][0][0]==z)
check(results('absent')==(0,[]))
check(results('Привет')[1][0][-1]=='alice')
print(f"PASS: {spec['checks']} PHP search-format checks, {n} SQLite search-query checks; SQLite {sqlite3.sqlite_version}.")
