#!/usr/bin/env python3
"""Exercise the actual core import identity and alias DDL with a minimal parent."""
from pathlib import Path
import sqlite3

root = Path(__file__).resolve().parents[1]
db = sqlite3.connect(":memory:")
db.execute("PRAGMA foreign_keys=ON")
db.execute("PRAGMA trusted_schema=OFF")
db.execute("CREATE TABLE core_content_entries(entry_id TEXT PRIMARY KEY,thread_id TEXT) STRICT")
db.executescript((root / "system/core/content-import.sql").read_text(encoding="utf-8"))
n = 0

def check(ok):
    global n
    assert ok
    n += 1

def reject(sql, args):
    global n
    try:
        db.execute(sql, args)
    except sqlite3.IntegrityError:
        n += 1
    else:
        raise AssertionError("Invalid import identity accepted")

one, two = "c-" + "a"*32, "c-" + "b"*32
first, second, alias = "1"*64, "2"*64, "a"*64
for key in (one, two):
    db.execute("INSERT INTO core_content_entries(entry_id) VALUES(?)", (key,))
receipt = "INSERT INTO core_content_import_receipts(source_key,source_identity,evidence_sha256,entry_id,created_at) VALUES(?,?,?,?,?)"
link = "INSERT INTO core_content_import_aliases(source_key,alias_hash,source_identity) VALUES(?,?,?)"
db.execute(receipt, ("digest",first,"b"*64,one,1))
db.execute(link, ("digest",alias,first))
check(db.execute("SELECT source_identity FROM core_content_import_aliases WHERE source_key='digest' AND alias_hash=?", (alias,)).fetchone()==(first,))
reject(receipt, ("digest",first,"c"*64,two,1))
reject(link, ("digest","x"*64,first))
reject(link, ("digest","c"*64,second))
db.commit()
db.execute("BEGIN")
db.execute(receipt, ("digest",second,"b"*64,two,1))
reject(link, ("digest",alias,second))
db.rollback()
check(db.execute("SELECT count(*) FROM core_content_import_receipts WHERE source_identity=?", (second,)).fetchone()[0]==0)
db.execute(receipt, ("other",second,"b"*64,two,1))
db.execute(link, ("other",alias,second))
check(db.execute("SELECT count(*) FROM core_content_import_aliases WHERE alias_hash=?", (alias,)).fetchone()[0]==2)
db.execute("DELETE FROM core_content_entries WHERE entry_id=?", (one,))
check(db.execute("SELECT entry_id FROM core_content_import_receipts WHERE source_key='digest'").fetchone()==(None,))
check(db.execute("SELECT source_identity FROM core_content_import_aliases WHERE source_key='digest'").fetchone()==(first,))
reject(receipt, ("digest",first,"c"*64,None,2))
reject(link, ("digest",alias,first))
check(db.execute("PRAGMA foreign_key_check").fetchall()==[])
print(f"PASS: {n} isolated import identity and alias checks on SQLite {sqlite3.sqlite_version}.")
