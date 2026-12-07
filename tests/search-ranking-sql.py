#!/usr/bin/env python3
"""Compare actual PHP external ranking with independent SQLite and Python rules."""
import json
from pathlib import Path
import random
import sqlite3
import subprocess

root = Path(__file__).resolve().parents[1]
orders = {'relevance':'score DESC,url ASC','newest':'(modified=0) ASC,modified DESC,score DESC,url ASC',
          'oldest':'(modified=0) ASC,modified ASC,score DESC,url ASC','title':'title_fold ASC,score DESC,url ASC',
          'evidence':'score DESC,hits DESC,url ASC'}
rng=random.Random(609)
db=sqlite3.connect('')
db.executescript('''CREATE TABLE ranked(job_id INTEGER NOT NULL,url TEXT COLLATE BINARY NOT NULL,
 score INTEGER NOT NULL,hits INTEGER NOT NULL,modified INTEGER NOT NULL,title_fold TEXT COLLATE BINARY NOT NULL,
 payload TEXT NOT NULL,PRIMARY KEY(job_id,url)) STRICT, WITHOUT ROWID;''')
upsert='''INSERT INTO ranked VALUES(?,?,?,?,?,?,?) ON CONFLICT(job_id,url) DO UPDATE SET
score=excluded.score,hits=excluded.hits,modified=excluded.modified,title_fold=excluded.title_fold,payload=excluded.payload
WHERE ranked.score<excluded.score'''
proc=subprocess.Popen(['php','-d','memory_limit=32M',str(root/'tests/search-ranking-fixture.php')],stdin=subprocess.PIPE,stdout=subprocess.PIPE,text=True,encoding='utf-8')
def send(message):
    proc.stdin.write(json.dumps(message,ensure_ascii=False)+'\n')
def read(message):
    send(message);proc.stdin.flush();return json.loads(proc.stdout.readline())
expected={}
try:
    for i in range(30000):
        job=rng.randrange(1,6);url='/'+rng.choice(['а','z','é'])+str(rng.randrange(1000))
        score=rng.randrange(1,20);hits=rng.randrange(1,5);modified=rng.choice([0,1,100,200,300,400])
        title=rng.choice(['ab','аб','é','ä','0','z','я'])+str(rng.randrange(10))
        item={'url':url,'title':title,'score':score,'hits':hits,'modified':modified,'seq':i}
        if i%137==0:item['excerpt']='𐐀 text\n'*900
        db.execute(upsert,(job,url,score,hits,modified,title,json.dumps(item,ensure_ascii=False)))
        send(['add',job,item,title]);key=job,url
        if key not in expected or expected[key]['score']<score: expected[key]=item
    checks=0
    for job in range(1,7):
        rows=[v for (j,_),v in expected.items() if j==job]
        for sort,order in orders.items():
            def key(row):
                pre={'relevance':(), 'newest':(row['modified']==0,-row['modified']), 'oldest':(row['modified']==0,row['modified']), 'title':(row['title'].encode(),), 'evidence':(-row['score'],-row['hits'])}[sort]
                return pre+(-row['score'],row['url'].encode())
            want=sorted(rows,key=key)
            sql='SELECT payload FROM ranked WHERE job_id=? ORDER BY '+order
            assert [json.loads(v) for v, in db.execute(sql,(job,))]==want;checks+=1
            assert read(['all',job,sort])==want;checks+=1
            for size in (1,12,48,96):
                pages=max(1,(len(want)+size-1)//size)
                for requested in (1,2,7,pages,pages+10):
                    number=min(requested,pages);offset=(number-1)*size
                    assert read(['page',job,sort,requested,size])=={'items':want[offset:offset+size],'total':len(want),'pages':pages,'number':number};checks+=1
    assert read(['sealed']) is True;checks+=1
    proc.stdin.close();assert proc.wait(timeout=20)==0
finally:
    if proc.poll() is None:proc.kill();proc.wait()
print(f'PASS: {checks} exact PHP/SQL ranking, deduplication, order and pagination checks; {len(expected)} distinct results from 30000 rows.')
