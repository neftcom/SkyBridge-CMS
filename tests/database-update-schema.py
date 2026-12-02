#!/usr/bin/env python3
"""Exercise deployed SQLite DDL and transaction boundaries independently of PDO."""
import hashlib
import sqlite3
import tempfile
from pathlib import Path
root = Path(__file__).resolve().parents[1] / "system/core"
base = ["schema.sql","module-store.sql","access-schema.sql","content-schema.sql","content-language.sql",
        "site-sections.sql","content-pages.sql","content-access.sql","content-delivery.sql","content-import.sql","branding.sql"]
# Exercise the actual deployed forward step, not a fictional index.
raw = (root/"migrations/000039.sql").read_bytes()
migration = raw.decode("utf-8")
digest = hashlib.sha256(raw).hexdigest()
n = 0
def check(ok):
    global n
    assert ok
    n += 1
def objects(db):
    return db.execute("SELECT name,type,sql FROM sqlite_schema WHERE sql IS NOT NULL AND substr(name,1,5)='core_' ORDER BY name").fetchall()
def base_db(db):
    db.execute("PRAGMA foreign_keys=ON")
    for path in base:
        db.executescript((root/path).read_text())
    db.execute("PRAGMA user_version=38")
    db.commit()
def apply(db):
    # sqlite3.executescript commits an existing transaction; use individual
    # trusted DDL statements here to exercise actual transactional DDL.
    stmt = ''
    for line in migration.splitlines(keepends=True):
        stmt += line
        if sqlite3.complete_statement(stmt):
            db.execute(stmt)
            stmt = ''
    assert not stmt.strip()
    db.execute("INSERT INTO core_schema_migrations VALUES(39,?,1,'checkpoint')",(digest,))
    db.execute("PRAGMA user_version=39")
with tempfile.TemporaryDirectory() as temp:
    path = Path(temp)/"site.sqlite3"
    db = sqlite3.connect(path)
    base_db(db)
    expected = sqlite3.connect(":memory:")
    base_db(expected)
    check(objects(db)==objects(expected))
    db.execute("INSERT INTO core_accounts(login,email,password_hash,email_checked,created_at) VALUES('fixture','fixture@example.test','hash',1,1)")
    db.execute("INSERT INTO core_user_sessions VALUES(?,?,?,?)",("a"*64,1,"https://example.test",2000000000))
    db.commit()
    db.execute("VACUUM INTO ?",(str(Path(temp)/"checkpoint.sqlite3"),))
    copy = sqlite3.connect(Path(temp)/"checkpoint.sqlite3")
    copy.execute("PRAGMA foreign_keys=ON")
    copy.execute("DELETE FROM core_account_challenges")
    copy.execute("DELETE FROM core_user_sessions")
    copy.commit()
    copy.execute("VACUUM")
    check(objects(copy)==objects(expected))
    check(copy.execute("PRAGMA user_version").fetchone()==(38,))
    check(copy.execute("SELECT count(*) FROM core_user_sessions").fetchone()==(0,))
    check(db.execute("SELECT count(*) FROM core_user_sessions").fetchone()==(1,))
    check(copy.execute("PRAGMA integrity_check").fetchall()==[("ok",)])
    db.execute("BEGIN IMMEDIATE")
    apply(db)
    db.execute("INSERT INTO core_database_updates VALUES('checkpoint',?,38,39,1)",(digest,))
    db.rollback()
    check(db.execute("PRAGMA user_version").fetchone()==(38,))
    check(objects(db)==objects(expected))
    db.execute("BEGIN IMMEDIATE")
    apply(db)
    db.execute("INSERT INTO core_database_updates VALUES('checkpoint',?,38,39,1)",(digest,))
    db.commit()
    expected.execute("BEGIN")
    apply(expected)
    expected.commit()
    check(objects(db)==objects(expected))
    check(db.execute("PRAGMA user_version").fetchone()==(39,))
    check(db.execute("SELECT sha256 FROM core_schema_migrations").fetchone()==(digest,))
    check(db.execute("SELECT login FROM core_accounts").fetchone()==("fixture",))
    check(db.execute("PRAGMA foreign_key_check").fetchall()==[])
    check(db.execute("PRAGMA integrity_check").fetchall()==[("ok",)])
    # A writer on a different connection invalidates a prepared snapshot.
    other=sqlite3.connect(path)
    epoch=db.execute("PRAGMA data_version").fetchone()[0]
    other.execute("UPDATE core_accounts SET login='changed'")
    other.commit()
    db.execute("BEGIN")
    db.execute("UPDATE core_module_schema SET updated_at=updated_at WHERE 0")
    check(db.execute("PRAGMA data_version").fetchone()[0]!=epoch)
    db.rollback()
    other.close();copy.close();db.close();expected.close()
print(f"PASS: {n} actual core DDL, rollback, snapshot and concurrent-change checks; SQLite {sqlite3.sqlite_version}.")
