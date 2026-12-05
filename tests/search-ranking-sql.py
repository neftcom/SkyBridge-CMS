#!/usr/bin/env python3
"""Execute the actual ranking relation and compare independent order/URL rules."""
import json
from pathlib import Path
import random
import re
import sqlite3

root = Path(__file__).resolve().parents[1]
raw = (root / 'system/core/search-ranking.php').read_text(encoding='utf-8')
ddl, upsert = re.findall(r"<<<'SQL'\n(.*?)\nSQL\);", raw, re.S)
orders = dict(re.findall(r"'(relevance|newest|oldest|title|evidence)'=>'([^']+)'",raw))
assert set(orders)=={'relevance','newest','oldest','title','evidence'}
rng=random.Random(609)
# An empty filename is SQLite's connection-owned temporary database.
db=sqlite3.connect('')
db.executescript(ddl)
expected={}
for i in range(30000):
    job=rng.randrange(1,6);url='/'+rng.choice(['а','z','é'])+str(rng.randrange(1000))
    score=rng.randrange(1,20);hits=rng.randrange(1,5);modified=rng.choice([0,1,100,200,300,400])
    title=rng.choice(['ab','аб','é','ä','0','z','я'])+str(rng.randrange(10))
    item={'url':url,'title':title,'score':score,'hits':hits,'modified':modified,'seq':i}
    db.execute(upsert,(job,url,score,hits,modified,title,json.dumps(item,ensure_ascii=False)))
    key=job,url
    if key not in expected or expected[key]['score']<score: expected[key]=item
checks=0
for job in range(1,7):
    rows=[v for (j,_),v in expected.items() if j==job]
    assert db.execute('SELECT count(*) FROM ranked WHERE job_id=?',(job,)).fetchone()==(len(rows),);checks+=1
    for sort,order in orders.items():
        def key(row):
            pre={'relevance':(), 'newest':(row['modified']==0,-row['modified']), 'oldest':(row['modified']==0,row['modified']), 'title':(row['title'].encode(),), 'evidence':(-row['score'],-row['hits'])}[sort]
            return pre+(-row['score'],row['url'].encode())
        want=sorted(rows,key=key)
        sql='SELECT payload FROM ranked WHERE job_id=? ORDER BY '+order
        assert [json.loads(v) for v, in db.execute(sql,(job,))]==want;checks+=1
        for size in (1,12,48,96):
            pages=max(1,(len(want)+size-1)//size)
            for requested in (1,2,7,pages,pages+10):
                offset=(min(requested,pages)-1)*size
                result=[json.loads(v) for v, in db.execute(sql+' LIMIT ? OFFSET ?',(job,size,offset))]
                assert result==want[offset:offset+size];checks+=1
print(f'PASS: {checks} exact SQL ranking, deduplication, order and pagination checks; {len(expected)} distinct results from 30000 rows.')
