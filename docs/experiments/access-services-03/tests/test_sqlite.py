#!/usr/bin/env python3
"""Isolated SQL contract test, not a CMS/PDO or PostgreSQL qualification."""
from pathlib import Path
import hashlib, sqlite3, tempfile, threading
root=Path(__file__).resolve().parents[1]
old=(root/'tests/schema69-fixture.sql').read_bytes()
assert hashlib.sha1(f'blob {len(old)}\0'.encode()+old).hexdigest()=='1a346c70879d45ebe5c7aeb931212488fc088a04', 'source fixture mismatch'
base=(root/'schema/paid-entitlements-sqlite.sql').read_text()
migration=(root/'schema/000070-sqlite.sql').read_text()
checks=0
def ck(ok,label):
    global checks
    assert ok,label
    checks+=1

def rejected(fn,label):
    try: fn()
    except sqlite3.IntegrityError: ck(True,label)
    else: raise AssertionError('accepted: '+label)

def make(ddl):
    db=sqlite3.connect(':memory:',isolation_level=None)
    db.execute('PRAGMA foreign_keys=ON')
    db.execute('PRAGMA trusted_schema=OFF')
    db.executescript('CREATE TABLE core_accounts(id INTEGER PRIMARY KEY AUTOINCREMENT); INSERT INTO core_accounts VALUES(1),(2),(3);'+ddl)
    return db

def id(n):return f'{n:032x}'
def digest(n):return f'{n:064x}'
def payment(db,n,actor=1,units=2):
    db.execute('''INSERT INTO core_paid_entitlements(entitlement_id,receipt_sha256,account_id,origin,service_id,tariff_revision,quote_sha256,resource_kind,resource_id,access_mode,starts_at,issued_at,units_total,units_left)
       VALUES(?,?,?,'https://example.test',?,1,?,'module.interpretation','general','metered',100,100,?,?)''',(id(n),digest(n),actor,id(99),digest(n+100),units,units))

def use(db,req,grant,t):db.execute('INSERT INTO core_paid_uses VALUES(?,?,?)',(id(req),id(grant),t))
def trial(db,n,**kw):
    values=dict(entitlement_id=id(n),account_id=1,origin='https://example.test',service_id=id(99),resource_kind='module.interpretation',resource_id='general',access_mode='metered',starts_at=100,issued_at=100,expires_at=200,units_total=2,units_left=2,grant_source='trial',trial_issuer_id=3,trial_receipt_sha256=digest(n))
    values.update(kw)
    db.execute('INSERT INTO core_paid_entitlements('+','.join(values)+') VALUES('+','.join('?'*len(values))+')',tuple(values.values()))

def balance(db,n):return db.execute('SELECT units_left FROM core_paid_entitlements WHERE entitlement_id=?',(id(n),)).fetchone()[0]
def inventory(db):return db.execute("SELECT name,type,sql FROM sqlite_schema WHERE name LIKE 'core_paid_%' AND sql IS NOT NULL ORDER BY name").fetchall()
def content(db):return (db.execute('SELECT * FROM core_paid_entitlements ORDER BY entitlement_id').fetchall(),db.execute('SELECT * FROM core_paid_uses ORDER BY request_key').fetchall())

db=make(old.decode())
payment(db,1);use(db,101,1,101)
payment(db,2,units=1);use(db,102,2,102)
payment(db,3);use(db,103,3,103)
db.execute('UPDATE core_paid_entitlements SET revoked_at=104,revoke_reason=\'refund\',revoke_receipt_sha256=? WHERE entitlement_id=?',(digest(999),id(3)))
payment(db,4,actor=2);use(db,104,4,104);db.execute('DELETE FROM core_accounts WHERE id=2')
prior=content(db);schema=inventory(db)
db.executescript('BEGIN;\n'+migration+'\nROLLBACK;')
ck(content(db)==prior and inventory(db)==schema,'rollback retains exact v69 data and schema')
db.executescript('BEGIN;\n'+migration+'\nCOMMIT;')
fresh=make(base)
ck(inventory(db)==inventory(fresh),'fresh and upgraded schema definitions identical')
after=content(db)
ck([r[:18] for r in after[0]]==prior[0],'all paid rows and balances unchanged')
ck(all(r[18:]==('payment',None,None) for r in after[0]),'all prior rows classified as payment')
ck(after[1]==prior[1],'historic uses preserved without double debit')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys remain valid')
ck(db.execute('PRAGMA foreign_keys').fetchone()==(1,),'FK enforcement stays enabled')
rejected(lambda:use(db,105,2,105),'exhausted migrated entitlement')
rejected(lambda:use(db,106,3,105),'revoked migrated entitlement')
rejected(lambda:use(db,107,4,105),'deleted account remains detached')
rejected(lambda:use(db,101,1,105),'duplicate request identity')
ck(balance(db,1)==1,'replay never consumes again')
payment(db,5);ck(balance(db,5)==2,'legacy paid insert remains valid')
trial(db,10);ck(balance(db,10)==2,'metered trial issued')
trial(db,11,access_mode='timed',units_total=0,units_left=0);ck(balance(db,11)==0,'timed trial issued')
trial(db,12,expires_at=None);ck(balance(db,12)==2,'usage-only trial issued')
for n,changes in enumerate([{'receipt_sha256':digest(1)}, {'tariff_revision':1}, {'quote_sha256':digest(123)}, {'trial_receipt_sha256':None}, {'trial_issuer_id':None}, {'trial_issuer_id':0}, {'access_mode':'unlimited','units_total':0,'units_left':0,'expires_at':None}, {'expires_at':100}, {'grant_source':'payment'}, {'trial_receipt_sha256':digest(10)}, {'revoked_at':105,'revoke_reason':'refund','revoke_receipt_sha256':digest(200)}],20):
    rejected(lambda n=n,changes=changes:trial(db,n,**changes),'invalid trial provenance '+str(n))
rejected(lambda:db.execute("UPDATE core_paid_entitlements SET grant_source='payment' WHERE entitlement_id=?",(id(10),)),'immutable source')
rejected(lambda:db.execute('UPDATE core_paid_entitlements SET trial_issuer_id=1 WHERE entitlement_id=?',(id(10),)),'immutable issuer')
rejected(lambda:db.execute('UPDATE core_paid_entitlements SET trial_receipt_sha256=? WHERE entitlement_id=?',(digest(123),id(10))),'immutable approval')
rejected(lambda:db.execute("UPDATE core_paid_entitlements SET account_id=3 WHERE entitlement_id=?",(id(10),)),'immutable recipient')
rejected(lambda:use(db,108,10,99),'before issuance')
rejected(lambda:use(db,108,10,200),'exclusive expiry')
db.execute('BEGIN');use(db,108,10,110);ck(balance(db,10)==1,'atomic debit');db.execute('ROLLBACK')
ck(balance(db,10)==2 and db.execute('SELECT count(*) FROM core_paid_uses WHERE request_key=?',(id(108),)).fetchone()==(0,),'rollback restores receipt and balance')
use(db,108,10,110);use(db,109,10,111);ck(balance(db,10)==0,'meter exhausted')
rejected(lambda:use(db,110,10,112),'cannot exceed trial allowance')
rejected(lambda:db.execute('UPDATE core_paid_entitlements SET units_left=1 WHERE entitlement_id=?',(id(10),)),'no balance credits')
use(db,111,11,150);ck(balance(db,11)==0,'timed trial never debits')
rejected(lambda:use(db,112,11,200),'expired trial')
rejected(lambda:db.execute('UPDATE core_paid_entitlements SET revoked_at=160,revoke_reason=\'refund\',revoke_receipt_sha256=? WHERE entitlement_id=?',(digest(200),id(11))),'no refund of non-payment grant')
db.execute('UPDATE core_paid_entitlements SET revoked_at=160,revoke_reason=\'administrative\',revoke_receipt_sha256=? WHERE entitlement_id=?',(digest(201),id(11)))
rejected(lambda:use(db,112,11,161),'immediate revocation')
rejected(lambda:db.execute('UPDATE core_paid_entitlements SET revoked_at=NULL,revoke_reason=NULL,revoke_receipt_sha256=NULL WHERE entitlement_id=?',(id(11),)),'terminal revocation')
db.execute('DELETE FROM core_accounts WHERE id=1')
rejected(lambda:use(db,112,12,170),'deleted account cannot use trial')
rejected(lambda:db.execute('UPDATE core_paid_entitlements SET account_id=3 WHERE entitlement_id=?',(id(12),)),'no reassignment after deletion')
ck(db.execute('PRAGMA integrity_check').fetchone()==('ok',),'database integrity')
ck(db.execute('PRAGMA foreign_key_check').fetchall()==[],'foreign keys after trial use')
with tempfile.TemporaryDirectory() as tmp:
    copy=sqlite3.connect(str(Path(tmp)/'snapshot.sqlite3'))
    db.backup(copy)
    ck(content(db)==content(copy),'full backup preserves payment and trial provenance, balances and receipts')
    ck(copy.execute('PRAGMA integrity_check').fetchone()==('ok',),'backup integrity')
    copy.close()
# Two independent writers contend for the last unit in a file-backed SQLite DB.
with tempfile.TemporaryDirectory() as tmp:
    path=str(Path(tmp)/'concurrent.sqlite3')
    ref=make(base);trial(ref,90,units_total=1,units_left=1)
    store=sqlite3.connect(path);ref.backup(store);store.close();ref.close()
    barrier=threading.Barrier(2);out=[]
    def spend(n):
        c=sqlite3.connect(path,timeout=5,isolation_level=None)
        c.execute('PRAGMA foreign_keys=ON');c.execute('PRAGMA trusted_schema=OFF')
        barrier.wait()
        try:
            c.execute('BEGIN IMMEDIATE');use(c,n,90,110);c.execute('COMMIT');out.append('committed')
        except sqlite3.IntegrityError:
            c.execute('ROLLBACK');out.append('rejected')
        finally:c.close()
    workers=[threading.Thread(target=spend,args=(n,)) for n in (901,902)]
    for t in workers:t.start()
    for t in workers:t.join()
    store=sqlite3.connect(path)
    ck(sorted(out)==['committed','rejected'],'two competing writers cannot spend the last unit twice')
    ck(balance(store,90)==0 and store.execute('SELECT count(*) FROM core_paid_uses').fetchone()==(1,),'exactly one committed receipt')
    store.close()
print(f'SQLITE_TRIAL_DRAFT=PASS checks={checks} sqlite={sqlite3.sqlite_version}')
