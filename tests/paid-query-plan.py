#!/usr/bin/env python3
"""Compare the actual optimized PHP SQL with the previous policy lookup.

Use the real current paid/trial SQL. No production rows or schema changes.
"""
from pathlib import Path
import json
import sqlite3
import subprocess

ROOT=Path(__file__).resolve().parents[1]
php=r'''require $argv[1].'/service-trial-store.php';
[$sql,$args]=cms_trial_candidate_query([1,'https://fixture.test','unused','unused','unused'],100);
$old="SELECT * FROM core_service_trials p WHERE p.origin=? AND p.revoked_at IS NULL
 AND p.issued_at<=? AND p.starts_at<=? AND (p.expires_at IS NULL OR p.expires_at>?)
 AND (p.live_account_id=? OR p.live_group_id IN (SELECT m.group_id FROM (".cms_access_memberships_sql('site','?').") m))
 ORDER BY CASE WHEN p.units_total>0 THEN 1 ELSE 0 END,CASE WHEN p.expires_at IS NULL THEN 1 ELSE 0 END,p.expires_at,p.grant_id";
echo json_encode([$sql,$args,$old,['https://fixture.test',100,100,100,1,1]],JSON_THROW_ON_ERROR);'''
sql,args,old,old_args=json.loads(subprocess.check_output(
    ['php','-r',php,str(ROOT/'system/core')],text=True))
db=sqlite3.connect(':memory:')
db.row_factory=sqlite3.Row
db.executescript('''PRAGMA foreign_keys=ON;
CREATE TABLE core_accounts(id INTEGER PRIMARY KEY);
INSERT INTO core_accounts VALUES (1),(2);
CREATE TABLE core_group_records(kind TEXT,group_id TEXT,state TEXT,
 site_group_id TEXT GENERATED ALWAYS AS(CASE WHEN kind='site' THEN group_id END) STORED UNIQUE,
 PRIMARY KEY(kind,group_id));
CREATE TABLE core_group_memberships(kind TEXT,group_id TEXT,account_id INTEGER,state TEXT,
 PRIMARY KEY(kind,group_id,account_id),FOREIGN KEY(kind,group_id) REFERENCES core_group_records(kind,group_id));
INSERT INTO core_group_records(kind,group_id,state) VALUES ('site','ours','active'),('site','others','active'),('site','archived','archived');
INSERT INTO core_group_memberships VALUES ('site','ours',1,'active'),('site','archived',1,'active'),('site','others',2,'active');''')
db.executescript((ROOT/'system/core/paid-entitlements.sql').read_text())
origin='https://fixture.test'
service='a'*32
scope=json.dumps([{'service_id':service,'resource':{'kind':'module.fixture','id':'one'}}],separators=(',',':'))
def policy(i,account=None,group=None,*,starts=1,expires=None,units=2):
    key=f'{i:032x}'
    db.execute('''INSERT INTO core_service_trials(grant_id,terms_sha256,revision,issuer_account_id,origin,principal,
      principal_account_id,site_group_id,live_account_id,live_group_id,scope_json,starts_at,expires_at,units_total,issued_at)
      VALUES(?,?,1,2,?,?,?,?,?,?,?,?,?,?,1)''',
      (key,f'{i:064x}',origin,'account' if account else 'site_group',account or 0,group or '',account,group,
       scope,starts,expires,units))
    return key

for i in range(1,10001):
    policy(i,account=2) if i%2 else policy(i,group='others')
first=policy(10001,account=1,expires=120,units=0)
second=policy(10002,group='ours',units=2)
third=policy(10003,account=1,units=2)
policy(10004,group='archived')
policy(10005,account=1,starts=200)
policy(10006,account=1,expires=90)
# Materialize an existing group allowance, then consume once through the
# current native trigger; the candidate projection must preserve balance.
ent=f'{20001:032x}'
# Materialization checks principal, expiry and units; use validates scope.
db.execute("""INSERT INTO core_paid_entitlements(entitlement_id,account_id,origin,access_mode,starts_at,issued_at,
 units_total,units_left,grant_source,trial_grant_id,trial_subject_id)
 VALUES(?,1,?,'metered',1,1,2,2,'trial',?,1)""",(ent,origin,second))
db.execute("""INSERT INTO core_paid_uses(request_key,entitlement_id,used_at,service_id,resource_kind,resource_id)
 VALUES(?,?,2,?,'module.fixture','one')""",(f'{20002:032x}',ent,service))
assert db.execute('SELECT units_left FROM core_paid_entitlements WHERE entitlement_id=?',(ent,)).fetchone()[0]==1
db.commit()
db.execute('ANALYZE')
def measure(query,params):
    steps=0
    def tick():
        nonlocal steps
        steps+=1
        return 0
    db.set_progress_handler(tick,1)
    try: rows=db.execute(query,params).fetchall()
    finally: db.set_progress_handler(None,0)
    return rows,steps
before,old_steps=measure(old,old_args)
after,new_steps=measure(sql,args)
assert [r['grant_id'] for r in before]==[first,second,third]
assert [{k:r[k] for k in before[0].keys()} for r in after]==[dict(r) for r in before]
allowance_steps=0
for p,r in zip(before,after):
    found,steps=measure("SELECT * FROM core_paid_entitlements WHERE grant_source='trial' AND trial_grant_id=? AND trial_subject_id=1",(p['grant_id'],))
    allowance_steps+=steps
    allowance=found[0] if found else None
    assert r['allowance_id']==(allowance['entitlement_id'] if allowance else None)
    if allowance:
        for field in ('account_id','origin','starts_at','expires_at','units_total','units_left','revoked_at'):
            assert r['allowance_'+field]==allowance[field],field
plan=[r[3] for r in db.execute('EXPLAIN QUERY PLAN '+sql,args)]
assert any('SEARCH' in x and 'core_service_trial_account' in x for x in plan),plan
assert any('SEARCH' in x and 'core_service_trial_group' in x for x in plan),plan
assert len(after)==3
# Recheck changed live membership and expired time before any permission use.
db.execute("UPDATE core_group_memberships SET state='invited' WHERE group_id='ours'")
assert [r['grant_id'] for r in db.execute(sql,args)]==[first,third]
print(f'PAID_QUERY_PLAN=PASS policies=10006 matched=3 old_policy_plus_allowance_vm={old_steps+allowance_steps} joined_vm={new_steps} old_statements={1+len(before)} new_statements=1 sqlite={sqlite3.sqlite_version}')
