#!/usr/bin/env python3
"""Check exact site identity DDL with a minimal placement parent."""
from pathlib import Path
import sqlite3

root = Path(__file__).resolve().parents[1]
db = sqlite3.connect(":memory:")
db.execute("PRAGMA foreign_keys=ON")
db.execute("PRAGMA trusted_schema=OFF")
db.execute("CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY) STRICT")
db.executescript((root / "system/core/branding.sql").read_text(encoding="utf-8"))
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
        raise AssertionError("Invalid branding accepted")

check(db.execute("SELECT * FROM core_site_branding").fetchall()==[(1,"","",None,None,1)])
reject("INSERT INTO core_site_branding(singleton) VALUES(2)")
reject("INSERT INTO core_site_branding(singleton) VALUES(1)")
reject("UPDATE core_site_branding SET revision=0")
reject("UPDATE core_site_branding SET logo_path=NULL")
reject("UPDATE core_site_branding SET rss_block_id=999")
db.executemany("INSERT INTO core_page_blocks VALUES(?)",[(1,),(2,)])
db.execute("UPDATE core_site_branding SET logo_path=?, icon_path=?,rss_block_id=1,json_block_id=2,revision=revision+1 WHERE singleton=1 AND revision=1",("/files/logo.png","/files/icon.webp"))
check(db.execute("SELECT revision FROM core_site_branding").fetchone()==(2,))
check(db.execute("UPDATE core_site_branding SET logo_path='' WHERE revision=1").rowcount==0)
db.execute("DELETE FROM core_page_blocks WHERE id=1")
check(db.execute("SELECT rss_block_id,json_block_id FROM core_site_branding").fetchone()==(None,2))
db.execute("DELETE FROM core_page_blocks WHERE id=2")
check(db.execute("SELECT rss_block_id,json_block_id FROM core_site_branding").fetchone()==(None,None))
check(db.execute("PRAGMA foreign_key_check").fetchall()==[])
print(f"PASS: {n} isolated site identity schema checks on SQLite {sqlite3.sqlite_version}.")
