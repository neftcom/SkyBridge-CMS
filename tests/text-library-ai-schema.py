#!/usr/bin/env python3
"""Isolated SQLite verification of migration 4 (not full application acceptance)."""
import hashlib
import json
import sqlite3
from pathlib import Path
root = Path(__file__).resolve().parents[1]
sql = (root / "update/modules/text-library/000004.sql").read_bytes()
manifest = json.loads((root / "modules/text-library/module.json").read_text())
assert hashlib.sha256(sql).hexdigest() == manifest["schema_steps"]["4"]
c = sqlite3.connect(":memory:")
c.execute("PRAGMA foreign_keys=ON")
c.executescript("CREATE TABLE core_accounts(id INTEGER PRIMARY KEY);CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY);CREATE TABLE mod_text_library__editions(id INTEGER PRIMARY KEY);CREATE TABLE mod_text_library__sections(id INTEGER PRIMARY KEY);")
c.executescript(sql.decode())
c.executescript("INSERT INTO core_accounts VALUES (1),(2);INSERT INTO core_page_blocks VALUES (1);INSERT INTO mod_text_library__editions VALUES (1);INSERT INTO mod_text_library__sections VALUES (1);")
assert c.execute("SELECT count(*) FROM mod_text_library__ai_grants").fetchone()[0] == 0
c.execute("INSERT INTO mod_text_library__ai_grants VALUES(1,1,?,1)", ("a"*32,))
c.execute("DELETE FROM mod_text_library__ai_grants WHERE edition_id=1")
assert c.execute("SELECT count(*) FROM mod_text_library__ai_grants").fetchone()[0] == 0
q = "INSERT INTO mod_text_library__ai_requests(account_id,block_id,section_id,request_key,context_sha256,selection_json,text_page,comparison_page,question,created_at) VALUES(?,?,?,?,?,?,?,?,?,?) ON CONFLICT(account_id,request_key) DO NOTHING"
v = (1,1,1,"a"*32,"b"*64,"[1]",1,1,"Question",1)
assert c.execute(q,v).rowcount == 1 and c.execute(q,v).rowcount == 0
assert c.execute("SELECT count(*) FROM mod_text_library__ai_requests WHERE id=1 AND account_id=2").fetchone()[0] == 0
assert c.execute(q,(2,*v[1:])).rowcount == 1
c.execute("DELETE FROM core_accounts WHERE id=1")
assert c.execute("SELECT account_id FROM mod_text_library__ai_requests").fetchall() == [(2,)]
c.execute("DELETE FROM core_page_blocks WHERE id=1")
assert c.execute("SELECT count(*) FROM mod_text_library__ai_requests").fetchone()[0] == 0
assert not c.execute("PRAGMA foreign_key_check").fetchall()
print("PASS: schema 4 DDL, default deny, nonce uniqueness, account scope, cascades and foreign keys (isolated SQLite).")
