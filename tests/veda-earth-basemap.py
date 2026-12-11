#!/usr/bin/env python3
"""Verify the exact public-domain local Earth texture, without network."""
import hashlib
import json
import math
from pathlib import Path
import sys
import xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parents[1]
SOURCE=ROOT/'docs/veda/data/ne_110m_land.geojson'
TARGET=ROOT/'templates/admin/assets/position/earth-land.svg'
PIN='04811d72fff2701ec67587e30ad8942675b511e3'

def quant(value,offset,invert=False):
    return math.floor((offset-value if invert else value+offset)*1000+.5)

def build():
    raw=SOURCE.read_bytes()
    assert hashlib.sha1(f'blob {len(raw)}\0'.encode()+raw).hexdigest()==PIN
    doc=json.loads(raw)
    assert doc['name']=='ne_110m_land' and len(doc['features'])==127
    assert doc['crs']['properties']['name']=='urn:ogc:def:crs:OGC:1.3:CRS84'
    rows=['<svg xmlns="http://www.w3.org/2000/svg" width="2048" height="1024" viewBox="0 0 360000 180000">',
          '  <title>Natural Earth 1:110m land and geographic grid (WGS84)</title>',
          '  <desc>Generalized coastline overview, not elevation, political boundaries or navigational data. Public-domain Natural Earth v5.1.2.</desc>',
          '  <rect width="360000" height="180000" fill="#719eb4"/>',
          '  <g fill="#a5b88a" fill-rule="evenodd" stroke="#547c70" stroke-width="85" stroke-linejoin="round">']
    for feature in doc['features']:
        geometry=feature['geometry']
        assert geometry['type']=='Polygon'
        path=[]
        for ring in geometry['coordinates']:
            assert len(ring)>=4 and ring[0]==ring[-1]
            for i,(lon,lat) in enumerate(ring):
                assert math.isfinite(lon) and math.isfinite(lat) and abs(lon)<=180 and abs(lat)<=90
                path.append(('M' if i==0 else 'L')+str(quant(lon,180))+' '+str(quant(lat,90,True)))
            path.append('Z')
        rows.append('    <path d="'+''.join(path)+'"/>')
    rows+=['  </g>','  <g fill="none" stroke="#274c59" stroke-opacity=".24" stroke-width="65">']
    rows+=['    <path d="M'+str(i*30000)+' 0V180000"/>' for i in range(1,12)]
    rows+=['    <path d="M0 '+str(i*30000)+'H360000"/>' for i in range(1,6)]
    rows+=['  </g>','  <path d="M0 90000H360000 M180000 0V180000" fill="none" stroke="#294f5e" stroke-opacity=".58" stroke-width="110"/>','</svg>','']
    return '\n'.join(rows).encode()

if __name__=='__main__':
    data=build()
    assert len(data)<250000
    ET.fromstring(data)
    loader=(ROOT/'templates/admin/assets/position/earth-basemap.js').read_text(encoding='utf-8')
    assert f'const BYTES={len(data)};' in loader
    assert hashlib.sha256(data).hexdigest() in loader, 'Browser vector pin differs'
    if sys.argv[1:]==['--write']:
        TARGET.write_bytes(data)
    elif sys.argv[1:]:
        raise SystemExit('Use --write only for explicit regeneration')
    assert TARGET.read_bytes()==data, 'Derived geographic texture differs'
    assert TARGET.relative_to(ROOT).as_posix() in {r['path'] for r in json.loads((ROOT/'docs/release-manifest.json').read_bytes())['files']}
    print('VEDA_EARTH_BASEMAP=PASS polygons=127; exact local map and graticule')
