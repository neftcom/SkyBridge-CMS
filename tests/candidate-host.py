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
