#!/usr/bin/env python3
"""Exercise the actual guest migration, identity relations and snapshot scrub."""
import sqlite3
from pathlib import Path
root=Path(__file__).resolve().parents[1]
db=sqlite3.connect(":memory:")
db.execute("PRAGMA foreign_keys=ON")
db.executescript("CREATE TABLE core_accounts(id INTEGER PRIMARY KEY); CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY); INSERT INTO core_accounts VALUES(1),(2); INSERT INTO core_page_blocks VALUES(1),(2);")
db.executescript((root/"modules/ai-chat/schema.sql").read_text())
db.executescript((root/"modules/ai-chat/migrations/000002.sql").read_text())
n=0
def check(ok):
    global n
    assert ok
    n+=1
def reject(sql,args=()):
    try: db.execute(sql,args)
    except sqlite3.IntegrityError: check(True)
    else: raise AssertionError("Invalid relation accepted")
a,b,c="a"*32,"b"*32,"c"*32
new="INSERT INTO mod_ai_chat__guest_threads(chat_id,block_id,block_revision,origin,mode,duty_id,title,created_at,expires_at) VALUES(?,?,?,?,?,?,?,?,?)"
db.execute(new,(a,1,1,"https://example.test","ai",None,"A",1,100))
db.execute(new,(b,2,1,"https://example.test","duty",1,"B",1,100))
reject(new,(c,1,1,"https://example.test","duty",None,"C",1,100))
reject(new,(c,1,1,"https://example.test","ai",1,"C",1,100))
reject(new,(c,1,1,"https://example.test","ai",None,"C",100,100))
db.execute("INSERT INTO mod_ai_chat__guest_sessions VALUES(?,?)",("1"*64,a))
db.execute("INSERT INTO mod_ai_chat__guest_sessions VALUES(?,?)",("2"*64,b))
reject("INSERT INTO mod_ai_chat__guest_sessions VALUES(?,?)",("1"*64,b))
reject("INSERT INTO mod_ai_chat__guest_sessions VALUES(?,?)",("3"*64,a))
msg="INSERT INTO mod_ai_chat__guest_messages(chat_id,kind,body,locale,request_key,reply_to,status,created_at) VALUES(?,?,'fixture','en',?,?,?,1)"
x=db.execute(msg,(a,"guest","1"*32,None,"pending")).lastrowid
reject(msg,(a,"guest","2"*32,None,"pending"))
reject(msg,(a,"guest","1"*32,None,"complete"))
reject(msg,(b,"duty","2"*32,x,"complete"))
reject(msg,(a,"assistant","3"*32,x,"complete"))
db.execute("UPDATE mod_ai_chat__guest_messages SET status='complete' WHERE id=?",(x,))
db.execute(msg,(a,"assistant",None,x,"complete"))
db.execute(msg,(b,"guest","2"*32,None,"complete"))
db.execute(msg,(b,"duty","3"*32,None,"complete"))
q="SELECT t.chat_id FROM mod_ai_chat__guest_threads t JOIN mod_ai_chat__guest_sessions s USING(chat_id) WHERE s.token_hash=? AND t.origin=? AND t.block_id=? AND t.block_revision=? AND t.expires_at>? AND t.mode=? AND t.duty_id IS ?"
params=("1"*64,"https://example.test",1,1,50,"ai",None)
check(db.execute(q,params).fetchall()==[(a,)])
for i,v in [(0,"2"*64),(1,"https://other.test"),(2,2),(3,2),(4,100),(5,"duty"),(6,1)]:
    p=list(params);p[i]=v
    check(db.execute(q,p).fetchall()==[])
check(db.execute("SELECT chat_id FROM mod_ai_chat__guest_threads WHERE mode='duty' AND duty_id=1 AND origin='https://example.test'").fetchall()==[(b,)])
check(db.execute("SELECT chat_id FROM mod_ai_chat__guest_threads WHERE mode='duty' AND duty_id=2").fetchall()==[])
db.execute("DELETE FROM mod_ai_chat__guest_sessions")
check(db.execute(q,params).fetchall()==[])
check(db.execute("SELECT count(*) FROM mod_ai_chat__guest_messages").fetchone()==(4,))
db.execute("DELETE FROM core_page_blocks WHERE id=2")
check(db.execute("SELECT count(*) FROM mod_ai_chat__guest_threads").fetchone()==(1,))
check(db.execute("SELECT count(*) FROM mod_ai_chat__guest_messages").fetchone()==(2,))
check(db.execute("PRAGMA foreign_key_check").fetchall()==[])
print(f"PASS: {n} guest chat SQL isolation, identity, replay and cascade checks; SQLite {sqlite3.sqlite_version}.")
