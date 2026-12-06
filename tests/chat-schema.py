#!/usr/bin/env python3
"""Exercise the actual shared chat DDL independently of PHP PDO."""
import sqlite3
from pathlib import Path
db=sqlite3.connect(":memory:")
db.execute("PRAGMA foreign_keys=ON")
db.execute("CREATE TABLE core_accounts(id INTEGER PRIMARY KEY, login TEXT NOT NULL)")
# The consolidated guest schema references the placement table, including on account deletion.
db.execute("CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY)")
db.executemany("INSERT INTO core_accounts VALUES(?,?)",[(1,"alice"),(2,"bob"),(3,"carol")])
root=Path(__file__).resolve().parents[1]
db.executescript((root/"system/core/access-schema.sql").read_text().split("CREATE TABLE core_project_permissions",1)[0])
db.executescript((root/"modules/ai-chat/schema.sql").read_text())
n=0
def ck(ok):
    global n
    assert ok
    n+=1
def reject(sql,args=()):
    try:
        db.execute(sql,args)
    except sqlite3.IntegrityError:
        ck(True)
    else:
        raise AssertionError("Invalid relation accepted: "+sql)
a,b,c="a"*32,"b"*32,"c"*32
scope="INSERT INTO core_group_records(kind,group_id,title,chat_account_id) VALUES('chat',?,'',?)"
db.executemany(scope,[(a,1),(b,None),(c,None),("d"*32,None),("e"*32,2)])
new="INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,pair_key,created_at) VALUES(?,?,?,?,1)"
db.execute(new,(a,"ai","Private",None))
db.execute(new,(b,"direct","","1:2"))
db.execute(new,(c,"mixed","Group",None))
reject(new,("d"*32,"direct","","1:2"))
reject(new,("d"*32,"ai","",None))
reject(new,("e"*32,"group","",None))
reject(new,("f"*32,"group","",None))
member="INSERT INTO core_group_memberships(kind,group_id,account_id,role,state,visible_after,read_through) VALUES('chat',?,?,?,?,?,?)"
db.execute(member,(a,1,"owner","active",0,0))
reject(member,(a,2,"member","active",0,0))
reject("UPDATE core_group_memberships SET state='left',role='member' WHERE kind='chat' AND group_id=? AND account_id=1",(a,))
reject("UPDATE core_group_records SET chat_account_id=2 WHERE kind='chat' AND group_id=?",(a,))
db.execute(member,(b,1,"owner","active",0,0))
db.execute(member,(b,2,"member","invited",0,0))
db.execute(member,(c,1,"owner","active",0,0))
reject(member,(c,2,"owner","active",0,0))
reject(member,(c,2,"member","active",4,3))
db.execute(member,(c,2,"member","active",0,0))
def msg(chat,sender,body,key,reply=None,kind="user"):
    return db.execute("INSERT INTO mod_ai_chat__messages(chat_id,sender_id,kind,body,locale,reply_to,request_key,created_at) VALUES(?,?,?,?,?,?,?,1)",(chat,sender,kind,body,"en",reply,key)).lastrowid
first=msg(a,1,"private","1"*32)
second=msg(c,2,"shared","2"*32)
third=msg(c,1,"reply","3"*32,second)
ck(third>second)
reject("INSERT INTO mod_ai_chat__messages(chat_id,sender_id,kind,body,locale,reply_to,request_key,created_at) VALUES(? ,1,'user','x','en',?, ?,1)",(c,first,"4"*32))
reject("INSERT INTO mod_ai_chat__messages(chat_id,sender_id,kind,body,locale,request_key,created_at) VALUES(?,1,'user','dup','en',?,1)",(c,"3"*32))
reject("INSERT INTO mod_ai_chat__messages(chat_id,sender_id,kind,body,locale,created_at) VALUES(?,1,'assistant','x','en',1)",(c,))
job="INSERT INTO mod_ai_chat__jobs(message_id,chat_id,actor_id,status,prompt_revision,permission_stamp,created_at) VALUES(?,?,?,'pending','p','s',1)"
reject(job,(first,c,1))
db.execute("SAVEPOINT wrong_actor")
db.execute(job,(first,a,2))
# Actor/sender identity is a deferred FK to permit deletion of accounts.
ck(bool(db.execute("PRAGMA foreign_key_check").fetchall()))
db.execute("ROLLBACK TO wrong_actor")
db.execute("RELEASE wrong_actor")
db.execute(job,(first,a,1))
reject("UPDATE mod_ai_chat__jobs SET status='complete' WHERE message_id=?",(first,))
answer=msg(a,None,"assistant",None,first,"assistant")
reject("UPDATE mod_ai_chat__messages SET blocks_json='{}' WHERE id=?",(answer,))
reject("UPDATE mod_ai_chat__messages SET blocks_json='[1]' WHERE id=?",(first,))
reject("UPDATE mod_ai_chat__messages SET blocks_json='invalid' WHERE id=?",(answer,))
reject("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(third,first))
wrong=msg(a,None,"unrelated assistant",None,None,"assistant")
reject("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(wrong,first))
db.execute("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(answer,first))
ck(db.execute("SELECT reply_id FROM mod_ai_chat__jobs").fetchone()==(answer,))
db.execute("INSERT INTO mod_ai_chat__blocks VALUES(1,2,1)")
reject("INSERT INTO mod_ai_chat__blocks VALUES(1,1,1)")
# The actual history join must not expose a quote older than the member's cutoff.
db.execute("UPDATE core_group_memberships SET visible_after=?,read_through=? WHERE kind='chat' AND group_id=? AND account_id=2",(second,second,c))
rows=db.execute("SELECT x.body,quote.body FROM mod_ai_chat__messages x LEFT JOIN mod_ai_chat__messages quote ON quote.chat_id=x.chat_id AND quote.id=x.reply_to AND quote.id>? WHERE x.chat_id=? AND x.id>? ORDER BY x.id",(second,c,second)).fetchall()
ck(rows==[("reply",None)])
# A single chat group is independently selectable via the declared root key.
ck(db.execute("SELECT count(*) FROM core_chat_members WHERE chat_id=?",(c,)).fetchone()==(2,))
ck(not db.execute("SELECT 1 FROM sqlite_schema WHERE name='mod_ai_chat__members'").fetchall())
for table,count in [("conversations",1),("messages",2),("jobs",0)]:
    ck(db.execute("SELECT count(*) FROM mod_ai_chat__"+table+" WHERE chat_id=?",(c,)).fetchone()==(count,))
db.execute("DELETE FROM core_accounts WHERE id=1")
ck(db.execute("SELECT 1 FROM mod_ai_chat__conversations WHERE chat_id=?",(a,)).fetchone() is None)
ck(db.execute("SELECT 1 FROM core_group_records WHERE kind='chat' AND group_id=?",(a,)).fetchone() is None)
ck(db.execute("SELECT sender_id FROM mod_ai_chat__messages WHERE id=?",(third,)).fetchone()==(None,))
ck(db.execute("PRAGMA foreign_key_check").fetchall()==[])
ck(db.execute("SELECT count(*) FROM mod_ai_chat__jobs").fetchone()==(0,))
print(f"PASS: {n} SQLite chat schema, isolation, quote, grouping and deletion checks.")
