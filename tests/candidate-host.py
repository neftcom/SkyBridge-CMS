#!/usr/bin/env python3
"""Review the pinned folder and reject changed bytes and mismatched identities."""
import json
from pathlib import Path
import runpy
import tempfile
ROOT=Path(__file__).resolve().parents[1]
G=runpy.run_path(str(ROOT/'docs/tools/candidate-host.py'))
offer=json.loads((ROOT/'downloads/candidate.json').read_bytes())
folder=ROOT/'downloads'/offer['file']
with tempfile.TemporaryDirectory() as name:
    path=Path(name)
    assert G['extract_folder'](folder,offer['sha256'],path/'good.zip',offer)==(offer['version'],offer['build'])
    for pin,record in [('0'*64,offer),(offer['sha256'],dict(offer,build=offer['build']+1))]:
        try:
            G['extract_folder'](folder,pin,path/'bad.zip',record)
        except ValueError:
            (path/'bad.zip').unlink(missing_ok=True)
        else:
            raise AssertionError('Invalid candidate accepted')
    assert G['offer_record'](offer)=={k:offer[k] for k in ('build','version','file','bytes','sha256','changes','status','source_commit')}
    try:
        G['offer_record'](dict(offer,file='../unsafe.zip'))
    except ValueError:
        pass
    else:
        raise AssertionError('Invalid filename accepted')
print('PASS: independently pinned folder and exact identity.')

# Local code updates can use a folder that retains an older migration base
# only when both the range and the embedded contract match the installed one.
import hashlib
import io
import zipfile
schema=b'{"base":69,"target":70}'
with tempfile.TemporaryDirectory() as name:
    path=Path(name)
    payload=io.BytesIO()
    files={'VERSION':b'0.2a.3-dev\n20261211057\n','system/core/schema-contract.json':schema}
    with zipfile.ZipFile(payload,'w') as archive:
        for member,data in files.items():
            archive.writestr(member,data)
    def sha(data):
        return hashlib.sha256(data).hexdigest()
    meta=dict(zip=sha(payload.getvalue()),base=69,target=70,version='0.2a.3-dev',
              files={k:sha(v) for k,v in files.items()})
    bundle=path/'test.zip'
    with zipfile.ZipFile(bundle,'w') as archive:
        for member in G['MEMBERS']:
            archive.writestr(member,payload.getvalue() if member=='release.zip' else
                             json.dumps(meta) if member=='release.json' else b'fixture')
    pin=G['DIGEST'](bundle)
    assert G['extract_folder'](bundle,pin,path/'current.zip',installed_contract=schema)==('0.2a.3-dev',20261211057)
    for i,contract in enumerate((None,b'{"base":68,"target":70}',schema+b' ')):
        try:
            G['extract_folder'](bundle,pin,path/f'rejected-{i}.zip',installed_contract=contract)
        except ValueError:
            pass
        else:
            raise AssertionError('Unverified schema contract accepted')
print('PASS: enrolled channel isolation and exact local installed schema contract.')
