#!/usr/bin/env python3
"""Print a reviewable patch for the exact v69 core. Does not edit a checkout."""
import argparse, difflib, hashlib
from pathlib import Path
p=argparse.ArgumentParser();p.add_argument('checkout',type=Path);args=p.parse_args()
path='system/core/paid-entitlements.php'
raw=(args.checkout/path).read_bytes()
assert hashlib.sha1(f'blob {len(raw)}\0'.encode()+raw).hexdigest()=='280e178056f53f712015dd9cda25e926032b005e','source changed: review integration again'
old=raw.decode()
a='ORDER BY CASE WHEN units_total>0 THEN 1 ELSE 0 END,CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END,expires_at,entitlement_id LIMIT 1'
b="ORDER BY CASE WHEN units_total>0 THEN 1 ELSE 0 END,CASE WHEN grant_source=\\'trial\\' THEN 0 ELSE 1 END,CASE WHEN expires_at IS NULL THEN 1 ELSE 0 END,expires_at,entitlement_id LIMIT 1"
c="    $row=cms_query($db,'SELECT * FROM core_paid_entitlements WHERE entitlement_id=?',[$id])->fetch();\n"
d=c+"    if($row&&$row['grant_source']==='trial'&&$reason!=='administrative') throw new DomainException('Trial revocation requires administrative authority.');\n"
assert old.count(a)==old.count(c)==1,'source marker mismatch'
new=old.replace(a,b).replace(c,d)
print(''.join(difflib.unified_diff(old.splitlines(keepends=True),new.splitlines(keepends=True),fromfile='a/'+path,tofile='b/'+path)),end='')
