#!/usr/bin/env python3
"""Compare the exact set-based backup SQL with a scalar reference on overlaps."""
import json
from pathlib import Path
import random
import re
import sqlite3

root = Path(__file__).resolve().parents[1]
raw = (root / 'system/core/backup-scope-batch.php').read_text(encoding='utf-8')
expand = raw.split("<<<'SQL'\n", 1)[1].split('\nSQL);', 1)[0]
refs = re.search(r'\$sql="(SELECT block_id,field,target FROM backup_block_refs.*?ORDER BY block_id,field,target)";', raw, re.S)[1]
db = sqlite3.connect(':memory:')
db.executescript('''
CREATE TABLE core_content_sets(set_key TEXT PRIMARY KEY,parent_key TEXT);
CREATE INDEX set_parent ON core_content_sets(parent_key);
CREATE TABLE core_content_entries(entry_id TEXT PRIMARY KEY,type_key TEXT,thread_id TEXT);
CREATE INDEX entry_type ON core_content_entries(type_key,thread_id);
CREATE TABLE core_content_members(set_key TEXT,entry_id TEXT,PRIMARY KEY(set_key,entry_id));
CREATE TABLE core_page_blocks(id INTEGER PRIMARY KEY,page_uid TEXT,module_id TEXT,config_json TEXT);
CREATE INDEX block_page ON core_page_blocks(page_uid);
''')
rng = random.Random(20261205)
types = ['type-a','type-b','type-c']
sets = [f'g{i:02}' for i in range(24)]
parents = {s: None if i % 6 == 0 else sets[rng.randrange(i)] for i,s in enumerate(sets)}
entries = [(f'entry{i}',rng.choice(types),None if i%7 else 'entry1') for i in range(800)]
members = {(s,e) for e,_,_ in entries for s in rng.sample(sets,rng.randrange(4))}
pages = [f'page{i}' for i in range(150)]
blocks = [(i,rng.choice(pages),'@content' if i%4 else 'fixture',json.dumps({'type':rng.choice(types+['']), 'set':rng.choice(sets+[''])})) for i in range(1,601)]
db.executemany('INSERT INTO core_content_sets VALUES(?,?)',parents.items())
db.executemany('INSERT INTO core_content_entries VALUES(?,?,?)',entries)
db.executemany('INSERT INTO core_content_members VALUES(?,?)',members)
db.executemany('INSERT INTO core_page_blocks VALUES(?,?,?,?)',blocks)
outputs = {'backup_pages':'uid TEXT PRIMARY KEY','backup_page_media':'uid TEXT PRIMARY KEY','backup_page_history':'uid TEXT PRIMARY KEY','backup_blocks':'id INTEGER PRIMARY KEY','backup_types':'type_key TEXT PRIMARY KEY,mask INTEGER','backup_sets':'set_key TEXT PRIMARY KEY','backup_entries':'entry_id TEXT PRIMARY KEY,mask INTEGER'}
setup = ';'.join(f'CREATE TEMP TABLE {t}({cols})' for t,cols in outputs.items())+';'

def descendants(s):
    out={s}
    while True:
        next_set=out|{k for k,p in parents.items() if p in out}
        if next_set==out: return out
        out=next_set

def reference(page_choices,choices):
    p=set(page_choices);media={x for x,m in page_choices.items() if m&2};hist={x for x,m in page_choices.items() if m&4}
    bs={i for i,uid,_,_ in blocks if page_choices.get(uid,0)&1};ts={};es={};ss=set()
    for (t,s),m in choices.items():
        if t!='*': ts[t]=ts.get(t,0)|m
        group=None if s=='*' else descendants(s)
        if group is not None: ss|=group
        if m&1:
            for e,kind,thread in entries:
                if thread is None and (t=='*' or t==kind) and (group is None or any((g,e) in members for g in group)):
                    es[e]=es.get(e,0)|m
        if m&16:
            for i,_,kind,config in blocks:
                cfg=json.loads(config)
                if kind=='@content' and (t=='*' or t==cfg['type']) and (group is None or cfg['set'] in group): bs.add(i)
    return [set((x,) for x in p),set((x,) for x in media),set((x,) for x in hist),set((x,) for x in bs),set(ts.items()),set((x,) for x in ss),set(es.items())]

checks=0
for n in range(100):
    page_choices={p:rng.randrange(8) for p in rng.sample(pages,rng.randrange(len(pages)+1))}
    choices={}
    for _ in range(rng.randrange(35)):
        t=rng.choice(types+['*']);s=rng.choice(sets+(['*'] if t!='*' else []))
        mask=rng.choice([0,1,3,5,9,16,32,65,127])
        if s!='*': mask&=~32
        choices[t,s]=choices.get((t,s),0)|mask
    db.executescript(setup+'''CREATE TEMP TABLE backup_page_choices(uid TEXT PRIMARY KEY,mask INTEGER NOT NULL) WITHOUT ROWID;
CREATE TEMP TABLE backup_content_choices(type_key TEXT NOT NULL,set_key TEXT NOT NULL,mask INTEGER NOT NULL,PRIMARY KEY(type_key,set_key)) WITHOUT ROWID;
CREATE TEMP TABLE backup_group_sets(root_key TEXT NOT NULL,set_key TEXT NOT NULL,PRIMARY KEY(root_key,set_key)) WITHOUT ROWID;''')
    db.executemany('INSERT INTO backup_page_choices VALUES(?,?)',page_choices.items())
    db.executemany('INSERT INTO backup_content_choices VALUES(?,?,?)',[(t,s,m) for (t,s),m in choices.items()])
    db.executescript(expand)
    expected=reference(page_choices,choices)
    actual=[set(db.execute('SELECT * FROM '+t)) for t in outputs]
    for t,before,after in zip(outputs,expected,actual):
        assert before==after,(n,t,len(before),len(after),list(before-after)[:3],list(after-before)[:3]);checks+=1
    db.executescript('CREATE TEMP TABLE backup_block_refs(block_id INTEGER NOT NULL,field TEXT NOT NULL,target TEXT NOT NULL,PRIMARY KEY(block_id,field,target)) WITHOUT ROWID;')
    ref_rows={(i,f,str(v)) for i in range(1,20) for f,v in [('feed',rng.randrange(1,650)),('entry',rng.choice(entries)[0]),('pin',rng.choice(entries)[0])]}
    db.executemany('INSERT INTO backup_block_refs VALUES(?,?,?)',ref_rows)
    assert set(db.execute(refs))=={(i,f,v) for i,f,v in ref_rows if ((int(v),) not in actual[3] if f=='feed' else v not in dict(actual[-1]))};checks+=1
    db.executescript(';'.join('DROP TABLE '+t for t in [*outputs,'backup_page_choices','backup_content_choices','backup_group_sets','backup_block_refs']))
print(f'PASS: {checks} exact SQL backup selection / dependency comparisons; SQLite {sqlite3.sqlite_version}.')
