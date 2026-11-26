"""Validate the shipped migration, stable IDs and file byte identity (no PHP extensions needed)."""
import hashlib
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
manifest = json.loads((ROOT/'docs/news-media-migration.json').read_text())
aliases = json.loads((ROOT/'data/modules/newstape/media-aliases.json').read_text())['aliases']
rows = dict((line.split('^')[0], line.split('^')) for line in (ROOT/'data/modules/newstape/list.dat').read_text().splitlines() if line)
assert len(manifest['records']) == 18 and len(aliases) == 18
for record in manifest['records']:
    old, new = record['old'], record['new']
    owner = hashlib.sha256(('legacy:'+record['id']).encode()).hexdigest()
    assert owner == record['owner'] == rows[record['id']][14]
    assert new in rows[record['id']][record['column']] and aliases[old] == new
    file = ROOT/'data/media'/new
    body = file.read_bytes()
    assert len(body) == record['bytes']
    digest = hashlib.sha1(b'blob '+str(len(body)).encode()+b'\0'+body).hexdigest()
    assert digest == record['blob_sha'], new
    assert not (ROOT/'data/media'/old).exists(), old
    for directory in ('pages','modules','navigation','config','history','users'):
        for p in (ROOT/'data'/directory).rglob('*'):
            if p.is_file() and p.suffix in ('.dat','.json','.txt') and p.name!='media-aliases.json':
                # Authored article HTML is immutable source. Legacy same-site links
                # in it are resolved through media-aliases.json at render time.
                if p.parent == ROOT/'data/modules/newstape' and p.name.startswith('txt-'):
                    continue
                assert Path(old).name not in p.read_text(encoding='utf-8'), (old,p)
print('OK: 18 migrated PDF blobs, links and stable owner IDs.')
