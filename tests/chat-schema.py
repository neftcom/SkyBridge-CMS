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
db.executescript((Path(__file__).resolve().parents[1]/"modules/ai-chat/schema.sql").read_text())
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
new="INSERT INTO mod_ai_chat__conversations(chat_id,kind,title,private_account,pair_key,created_at) VALUES(?,?,?,?,?,1)"
db.execute(new,(a,"ai","Private",1,None))
db.execute(new,(b,"direct","",None,"1:2"))
db.execute(new,(c,"mixed","Group",None,None))
reject(new,("d"*32,"direct","",None,"1:2"))
reject(new,("d"*32,"ai","",None,None))
reject(new,("d"*32,"group","",1,None))
member="INSERT INTO mod_ai_chat__members(chat_id,account_id,role,state,visible_after,read_through) VALUES(?,?,?,?,?,?)"
db.execute(member,(a,1,"owner","active",0,0))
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
reject("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(third,first))
wrong=msg(a,None,"unrelated assistant",None,None,"assistant")
reject("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(wrong,first))
db.execute("UPDATE mod_ai_chat__jobs SET status='complete',reply_id=? WHERE message_id=?",(answer,first))
ck(db.execute("SELECT reply_id FROM mod_ai_chat__jobs").fetchone()==(answer,))
db.execute("INSERT INTO mod_ai_chat__blocks VALUES(1,2,1)")
reject("INSERT INTO mod_ai_chat__blocks VALUES(1,1,1)")
# The actual history join must not expose a quote older than the member's cutoff.
db.execute("UPDATE mod_ai_chat__members SET visible_after=?,read_through=? WHERE chat_id=? AND account_id=2",(second,second,c))
rows=db.execute("SELECT x.body,quote.body FROM mod_ai_chat__messages x LEFT JOIN mod_ai_chat__messages quote ON quote.chat_id=x.chat_id AND quote.id=x.reply_to AND quote.id>? WHERE x.chat_id=? AND x.id>? ORDER BY x.id",(second,c,second)).fetchall()
ck(rows==[("reply",None)])
# A single chat group is independently selectable via the declared root key.
for table,count in [("conversations",1),("members",2),("messages",2),("jobs",0)]:
    ck(db.execute("SELECT count(*) FROM mod_ai_chat__"+table+" WHERE chat_id=?",(c,)).fetchone()==(count,))
db.execute("DELETE FROM core_accounts WHERE id=1")
ck(db.execute("SELECT 1 FROM mod_ai_chat__conversations WHERE chat_id=?",(a,)).fetchone() is None)
ck(db.execute("SELECT sender_id FROM mod_ai_chat__messages WHERE id=?",(third,)).fetchone()==(None,))
ck(db.execute("PRAGMA foreign_key_check").fetchall()==[])
ck(db.execute("SELECT count(*) FROM mod_ai_chat__jobs").fetchone()==(0,))
print(f"PASS: {n} SQLite chat schema, isolation, quote, grouping and deletion checks.")
