#!/usr/bin/env python3
"""Run the actual combined query against a minimal SQLite fixture."""
from pathlib import Path
import re
import sqlite3

source = (Path(__file__).resolve().parents[1] / 'system/core/content-block.php').read_text()
queries = re.findall(r"\$db->query\('(SELECT f\.type_key,f\.field_key,[^']+FROM core_content_fields f JOIN core_content_types t USING\(type_key\)[^']*)'\)", source)
assert len(queries) == 1, 'one field-options query'
db = sqlite3.connect(':memory:')
db.executescript('''
CREATE TABLE core_content_types(type_key TEXT PRIMARY KEY, enabled INTEGER);
CREATE TABLE core_content_parameters(parameter_key TEXT PRIMARY KEY,title TEXT,title_i18n TEXT);
CREATE TABLE core_content_fields(type_key TEXT,field_key TEXT,field_type TEXT,public INTEGER,title TEXT,title_i18n TEXT,archived INTEGER,position INTEGER,parameter_key TEXT);
INSERT INTO core_content_types VALUES ('a',1),('b',1),('disabled',0);
INSERT INTO core_content_parameters VALUES ('shared','Common title','{}'),('file','File','{}'),('private','Private','{}');
INSERT INTO core_content_fields VALUES
 ('a','later','file',1,'File','{}',0,2,'file'),
 ('a','private','email',0,'Private','{}',0,1,'private'),
 ('a','first','text',1,'First','{"en":"Localized"}',0,1,'shared'),
 ('a','archived','text',1,'Archived','{}',1,0,'shared'),
 ('b','first','text',1,'Second type','{}',0,0,'shared'),
 ('disabled','hidden','text',1,'Disabled','{}',0,0,'shared');
''')
rows = db.execute(queries[0]).fetchall()
assert [(r[0],r[1]) for r in rows] == [('a','first'),('a','private'),('a','later'),('b','first')]
assert rows[0][3:] == (1, 'First', '{"en":"Localized"}', 'shared', 'Common title', '{}')
assert rows[0][6:] == rows[3][6:]
assert rows[1][2:4] == ('email', 0)
assert rows[2][2:4] == ('file', 1)
print('PASS: combined SQL query, disabled/archived exclusion, public flag, type, translations and deterministic order (SQLite fixture).')
