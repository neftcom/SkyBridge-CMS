#!/usr/bin/env python3
"""Exercise the actual single chat schema, guest isolation and snapshot scrub."""
import sqlite3
from pathlib import Path
root=Path(__file__).resolve().parents[1]
db=sqlite3.connect(":memory:")
db.execute("PRAGMA foreign_keys=ON")
db.executescript("CREATE TABLE core_accounts(id INTEGER PRIMARY KEY); CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY); INSERT INTO core_accounts VALUES(1),(2); INSERT INTO core_page_blocks VALUES(1),(2);")
db.executescript((root/"system/core/access-schema.sql").read_text().split("CREATE TABLE core_project_permissions",1)[0])
db.executescript((root/"modules/ai-chat/schema.sql").read_text())
n=0
def check(ok):
    global n
    assert ok
    n+=1
def reject(sql,args=()):
    try: db.execute(sql,args)
    except sqlite3.IntegrityError: check(True)
    else: raise AssertionError("Invalid relation accepted: "+sql)
a,b,c,d="a"*32,"b"*32,"c"*32,"d"*32
new="INSERT INTO mod_ai_chat__conversations(chat_id,domain,kind,block_id,block_revision,origin,mode,duty_id,title,created_at,expires_at) VALUES(?,'guest','guest',?,?,?,?,?,?,?,?)"
db.execute(new,(a,1,1,"https://example.test","ai",None,"A",1,100))
db.execute(new,(b,2,1,"https://example.test","duty",1,"B",1,100))
db.execute("INSERT INTO core_group_records(kind,group_id,title,chat_account_id) VALUES('chat',?,'',1)",(d,))
db.execute("INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,created_at) VALUES(?,'ai','Member',1)",(d,))
reject(new,(d,1,1,"https://example.test","ai",None,"Collision",1,100))
reject(new,(c,1,1,"https://example.test","duty",None,"C",1,100))
reject(new,(c,1,1,"https://example.test","ai",1,"C",1,100))
reject(new,(c,1,1,"https://example.test","ai",None,"C",100,100))
reject(new,(c,1,None,"https://example.test","ai",None,"C",1,100))
session="INSERT INTO mod_ai_chat__guest_sessions(token_hash,chat_id) VALUES(?,?)"
db.execute(session,("1"*64,a))
db.execute(session,("2"*64,b))
reject(session,("1"*64,b))
reject(session,("3"*64,a))
reject(session,("4"*64,d))
reject("INSERT INTO core_group_memberships(kind,group_id,account_id,role,state) VALUES('chat',?,1,'owner','active')",(a,))
msg="INSERT INTO mod_ai_chat__messages(chat_id,domain,kind,body,locale,request_key,reply_to,created_at) VALUES(?,'guest',?,'fixture','en',?,?,1)"
x=db.execute(msg,(a,"guest","1"*32,None)).lastrowid
job="INSERT INTO mod_ai_chat__jobs(message_id,chat_id,domain,message_kind,status,prompt_revision,permission_stamp,created_at) VALUES(?,?,'guest','guest','pending','p','s',1)"
db.execute(job,(x,a))
y=db.execute(msg,(a,"guest","2"*32,None)).lastrowid
reject(job,(y,a))
reject(msg,(a,"guest","1"*32,None))
reject(msg,(b,"duty","2"*32,x))
reject(msg,(a,"assistant","3"*32,x))
reject(msg,(d,"guest","4"*32,None))
reject("INSERT INTO mod_ai_chat__messages(chat_id,kind,body,locale,created_at) VALUES(?,'user','x','en',1)",(a,))
reply=db.execute(msg,(a,"assistant",None,x)).lastrowid
db.execute("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(reply,x))
db.execute(job,(y,a))
reject("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(reply,y))
db.execute(msg,(b,"guest","2"*32,None))
db.execute(msg,(b,"duty","3"*32,None))
q="SELECT t.chat_id FROM mod_ai_chat__conversations t JOIN mod_ai_chat__guest_sessions s USING(chat_id) WHERE t.domain='guest' AND s.token_hash=? AND t.origin=? AND t.block_id=? AND t.block_revision=? AND t.expires_at>? AND t.mode=? AND t.duty_id IS ?"
params=("1"*64,"https://example.test",1,1,50,"ai",None)
check(db.execute(q,params).fetchall()==[(a,)])
for i,v in [(0,"2"*64),(1,"https://other.test"),(2,2),(3,2),(4,100),(5,"duty"),(6,1)]:
    p=list(params);p[i]=v
    check(db.execute(q,p).fetchall()==[])
check(db.execute("SELECT chat_id FROM mod_ai_chat__conversations WHERE domain='guest' AND mode='duty' AND duty_id=1 AND origin='https://example.test'").fetchall()==[(b,)])
check(db.execute("SELECT chat_id FROM mod_ai_chat__conversations WHERE domain='guest' AND mode='duty' AND duty_id=2").fetchall()==[])
db.execute("DELETE FROM mod_ai_chat__guest_sessions")
check(db.execute(q,params).fetchall()==[])
check(db.execute("SELECT count(*) FROM mod_ai_chat__messages WHERE domain='guest'").fetchone()==(5,))
db.execute("DELETE FROM core_page_blocks WHERE id=2")
check(db.execute("SELECT count(*) FROM mod_ai_chat__conversations WHERE domain='guest'").fetchone()==(1,))
check(db.execute("SELECT count(*) FROM mod_ai_chat__messages WHERE domain='guest'").fetchone()==(3,))
db.execute("DELETE FROM core_page_blocks WHERE id=1")
check(db.execute("SELECT count(*) FROM mod_ai_chat__jobs").fetchone()==(0,))
check(db.execute("SELECT chat_id FROM mod_ai_chat__conversations").fetchall()==[(d,)])
check(db.execute("PRAGMA foreign_key_check").fetchall()==[])
check(not db.execute("SELECT 1 FROM sqlite_schema WHERE name IN ('mod_ai_chat__guest_threads','mod_ai_chat__guest_messages')").fetchall())
print(f"PASS: {n} shared chat SQL identity, guest isolation, replay and cascade checks; SQLite {sqlite3.sqlite_version}.")
