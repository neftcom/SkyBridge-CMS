#!/usr/bin/env python3
"""Exercise the actual delivery schema and trigger fragment in isolation."""
import sqlite3
from pathlib import Path
root = Path(__file__).resolve().parents[1]
db = sqlite3.connect(":memory:")
db.execute("PRAGMA foreign_keys=ON")
db.execute("PRAGMA trusted_schema=OFF")
db.execute("""CREATE TABLE core_content_entries(
    entry_id TEXT PRIMARY KEY, state TEXT NOT NULL, publish_at INTEGER NOT NULL,
    title TEXT NOT NULL,thread_id TEXT) STRICT""")
db.executescript((root / "system/core/content-delivery.sql").read_text())
n = 0
def check(ok):
    global n
    assert ok
    n += 1
def reject(sql, args=()):
    global n
    try:
        db.execute(sql, args)
    except sqlite3.IntegrityError:
        n += 1
    else:
        raise AssertionError("Invalid delivery accepted")
one, two = "c-" + "a"*32, "c-" + "b"*32
seq = lambda key: db.execute("SELECT seq FROM core_content_publications WHERE entry_id=?", (key,)).fetchone()
db.execute("INSERT INTO core_content_entries(entry_id,state,publish_at,title) VALUES(?,?,?,?)",(one,"draft",0,"one"))
check(seq(one) is None)
db.execute("UPDATE core_content_entries SET state='published' WHERE entry_id=?",(one,))
first = seq(one)[0]
check(first > 0)
db.execute("UPDATE core_content_entries SET title='edited' WHERE entry_id=?",(one,))
check(seq(one)[0] == first)
db.execute("UPDATE core_content_entries SET state='published', publish_at=0 WHERE entry_id=?",(one,))
check(seq(one)[0] == first)
db.execute("UPDATE core_content_entries SET publish_at=2000000000 WHERE entry_id=?",(one,))
check(seq(one)[0] > first)
db.execute("INSERT INTO core_content_entries(entry_id,state,publish_at,title) VALUES(?,?,?,?)",(two,"published",0,"two"))
check(seq(two)[0] > seq(one)[0])
db.execute("UPDATE core_content_entries SET state='archived' WHERE entry_id=?",(one,))
check(seq(one) is None)
db.execute("UPDATE core_content_entries SET state='published' WHERE entry_id=?",(one,))
check(seq(one)[0] > seq(two)[0])
sql = "INSERT INTO core_content_delivery_receipts(service,channel,entry_id,source,locale,entry_revision,proof,status,attempt,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?)"
receipt = ("telegram","-100123",one,"block-1","en",1,"a"*64,"pending","b"*32,1)
db.execute(sql, receipt)
reject(sql, receipt)
db.execute(sql,("max",)+receipt[1:])
db.execute(sql,(receipt[0],"-100456")+receipt[2:])
check(db.execute("SELECT count(*) FROM core_content_delivery_receipts").fetchone()[0]==3)
db.execute(sql,("email",)+receipt[1:])
check(db.execute("SELECT count(*) FROM core_content_delivery_receipts WHERE service='email'").fetchone()[0]==1)
for index, value in [(0,"Bad"),(0,"bad..id"),(0,"bad-"),(2,"invalid"),(4,"xx_YY"),(5,0),(6,"x"*64),(7,"unknown"),(8,"g"*32)]:
    bad=list(receipt)
    bad[1]="-100789"
    bad[index]=value
    reject(sql,bad)
db.execute("DELETE FROM core_content_entries WHERE entry_id=?",(one,))
check(seq(one) is None)
check(db.execute("SELECT count(*) FROM core_content_delivery_receipts WHERE entry_id=?",(one,)).fetchone()[0]==4)
check(db.execute("PRAGMA foreign_key_check").fetchall()==[])
print(f"PASS {n} isolated delivery schema checks on SQLite {sqlite3.sqlite_version}")
