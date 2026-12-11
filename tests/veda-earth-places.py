#!/usr/bin/env python3
"""Verify the shipped geographic overview against the original pinned source."""
import hashlib
import json
from pathlib import Path
import math

ROOT=Path(__file__).resolve().parents[1]
src=(ROOT/'docs/veda/data/ne_110m_populated_places.geojson').read_bytes()
assert hashlib.sha1(f'blob {len(src)}\0'.encode()+src).hexdigest()=='7e6a4ef960d752f810a1365b73d4283b8eb6f0b9'
doc=json.loads(src)
assert doc['name']=='ne_110m_populated_places' and len(doc['features'])==243
assert doc['crs']['properties']['name']=='urn:ogc:def:crs:OGC:1.3:CRS84'
places=[]
for f in doc['features']:
    p=f['properties']
    assert f['geometry']['type']=='Point'
    lon,lat=f['geometry']['coordinates']
    assert math.isfinite(lon) and math.isfinite(lat) and abs(lon)<=180 and abs(lat)<=90
    names={l:p[k].strip() for l,k in [('source','NAME'),('en','NAME_EN'),('ru','NAME_RU'),('de','NAME_DE'),('fr','NAME_FR'),('it','NAME_IT')]}
    aliases=list(dict.fromkeys(n.strip() for k in ('NAMEASCII','NAMEPAR','NAMEALT') if isinstance(p[k],str) for n in p[k].split('|') if n.strip()))
    places.append(dict(id=p['NE_ID'],latitude=f'{lat:.6f}',longitude=f'{lon:.6f}',rank=p['SCALERANK'],region=p['ADM0NAME'].strip(),names=names,aliases=aliases))
asset='templates/admin/assets/position/earth-places.json'
raw=(ROOT/asset).read_bytes()
assert json.loads(raw)==dict(format=1,source='Natural Earth 5.1.2 · 1:110m',crs='OGC:CRS84',places=sorted(places,key=lambda p:p['id']))
loader=(ROOT/'templates/admin/assets/position/earth-places.js').read_text(encoding='utf-8')
assert f'const BYTES={len(raw)};' in loader and hashlib.sha256(raw).hexdigest() in loader
assert asset in {r['path'] for r in json.loads((ROOT/'docs/release-manifest.json').read_bytes())['files']}
print('VEDA_EARTH_PLACES=PASS places=243; exact source and browser catalogue')
