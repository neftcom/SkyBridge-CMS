#!/usr/bin/env python3
"""Offline review of a published folder and effective FPM admission.
The actual root operator, service restart and live site are never invoked.
"""
import hashlib
from candidate_fixture import candidate_fixture
import io
import json
from pathlib import Path
import runpy
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
gate=runpy.run_path(str(ROOT/'docs/tools/verify-published-folder.py'))
fpm=runpy.run_path(str(ROOT/'docs/tools/verify-fpm-admission.py'))['verify']
builder=gate['builder']
digest=gate['digest']
checks=0


def ck(value):
    global checks
    assert value
    checks+=1


def reject(fn):
    try:
        fn()
    except ValueError:
        ck(True)
    else:
        raise AssertionError('Invalid reviewed candidate accepted')


def pack(entries,compression):
    with io.BytesIO() as data:
        with zipfile.ZipFile(data,'w',compression=compression) as z:
            for name,value in entries.items():
                z.writestr(name,value)
        return data.getvalue()


def alter(entries,*,payload=False,prior=False,launcher=False):
    """Make self-consistent alternate transports, or a differently reviewed source."""
    entries=dict(entries)
    meta=json.loads(entries['release.json'])
    old=hashlib.sha256(entries['release.json']).hexdigest().encode()
    with zipfile.ZipFile(io.BytesIO(entries['release.zip'])) as z:
        inner={name:z.read(name) for name in z.namelist()}
    if payload:
        name='README.md'
        inner[name]+=b'\nDifferent source\n'
        meta['files'][name]=hashlib.sha256(inner[name]).hexdigest()
    entries['release.zip']=pack(inner,zipfile.ZIP_STORED)
    meta['zip']=hashlib.sha256(entries['release.zip']).hexdigest()
    if prior:
        meta['prior']={}
    entries['release.json']=json.dumps(meta,sort_keys=True,separators=(',',':')).encode()
    new=hashlib.sha256(entries['release.json']).hexdigest().encode()
    entries['index.php']=entries['index.php'].replace(old,new,1)
    if launcher:
        entries['folder.php']+=b'\nDifferent launcher\n'
    return pack(entries,zipfile.ZIP_DEFLATED)


with tempfile.TemporaryDirectory(prefix='cms-published-folder-test-') as name:
    work=Path(name).resolve()
    current=builder['pkg']['IDENTITY']['release_identity']((ROOT/'VERSION').read_bytes())
    key=builder['pkg']['IDENTITY']['build_key']
    pinned=work/'verified.zip'
    contract=json.loads((ROOT/'system/core/schema-contract.json').read_text())
    # A retired development folder below the first supported baseline must
    # not be downloaded or admitted merely to exercise current source review.
    retired=json.loads((ROOT/'docs/retired-folder-baseline.json').read_bytes())
    obsolete=not (ROOT/'downloads/candidate.json').is_file() and not (
        contract['base']<=retired['target']<=contract['target'])
    if obsolete:
        old=retired['offer']
        original=work/'candidate.zip'
        builder['build'](original)
        identity=current
        reject(lambda:builder['build'](work/'obsolete.zip',include_candidate_baseline=True))
        ck(not (work/'obsolete.zip').exists())
        reject(lambda:gate['review'](original,digest(original),old['sha256'],pinned))
        ck(not pinned.exists())
    else:
        old,previous_folder=candidate_fixture(ROOT,work)
    if obsolete:
        pass  # Compare current clean folder below; no historical upgrade.
    elif contract['base']<contract['target']:
        migration=work/'migration.zip'
        builder['build'](migration,include_candidate_baseline=True)
        reject(lambda:gate['review'](migration,digest(migration),old['sha256'],work/'wrong-type.zip'))
        ck(not (work/'wrong-type.zip').exists())
        original=previous_folder
        identity=(old['version'],old['build'])
        ck(digest(original)==old['sha256'])
    elif key(old['build'])<key(current[1]):
        original=work/'candidate.zip'
        builder['build'](original,include_candidate_baseline=True)
        identity=current
        ck(gate['review'](original,digest(original),old['sha256'],pinned)==identity)
        ck(original.read_bytes()==pinned.read_bytes())
        reject(lambda:gate['review'](original,digest(original),old['sha256'],pinned))
    else:
        # A publication commit already advertises the current build. It
        # must not rebuild a candidate using itself as its earlier baseline.
        original=previous_folder
        identity=(old['version'],old['build'])
        ck(digest(original)==old['sha256'])
    reject(lambda:gate['review'](original,'0'*64,old['sha256'],work/'bad-pin.zip'))
    reject(lambda:gate['review'](original,digest(original),'0'*64,work/'bad-baseline.zip'))
    ck(not (work/'bad-pin.zip').exists() and not (work/'bad-baseline.zip').exists())
    with zipfile.ZipFile(original) as z:
        entries={name:z.read(name) for name in z.namelist()}
    def compare(data,index):
        file=work/f'variant-{index}.zip'
        file.write_bytes(data)
        stage=work/f'review-{index}';stage.mkdir()
        return gate['compare'](file,digest(file),original,stage)
    ck(compare(alter(entries),1)==identity)
    reject(lambda:compare(alter(entries,payload=True),2))
    reject(lambda:compare(alter(entries,prior=True),3))
    reject(lambda:compare(alter(entries,launcher=True),4))

build='20261210014'
def notices(*entries):
    return [f'[10-Dec-2026 15:28:50] NOTICE: {x}\n' for x in entries]
valid=notices('[global]','error_log = /tmp/fpm.log','[other]',
    'env[CMS_VISUALIZER_CANDIDATE] = 20261210012','[cms]',
    'env[SECRET] = not-for-output','env[CMS_VISUALIZER_CANDIDATE] = '+build,
    'configuration file test is successful')
fpm(valid,build);ck(True)
for data in (
    notices('[other]','env[CMS_VISUALIZER_CANDIDATE] = '+build),
    notices('[cms]','env[CMS_VISUALIZER_CANDIDATE] = 20261210012'),
    notices('[cms]','env[CMS_VISUALIZER_CANDIDATE] = '+build,'[cms]'),
    notices('[cms]','env[CMS_VISUALIZER_CANDIDATE] = '+build,'env[CMS_VISUALIZER_CANDIDATE] = '+build),
    ['[cms]\n','env[CMS_VISUALIZER_CANDIDATE] = '+build+'\n'],
):
    reject(lambda data=data:fpm(data,build))
reject(lambda:fpm(valid,'*'))
prepare=runpy.run_path(str(ROOT/'docs/tools/prepare-fpm-admission.py'))['render']
before=('[global]\nerror_log = /tmp/fpm.log\n[other]\n'
        'env[CMS_VISUALIZER_CANDIDATE] = 20261210012\n[cms]\n'
        'user = fixture\n; keep comment\n'
        'env[CMS_VISUALIZER_CANDIDATE] = 20261210012\n'
        'env[SECRET] = not-for-output\n[after]\nuser = other\n')
after=prepare(before,build)
ck(after==before.replace('[cms]\n','[cms]\nenv[CMS_VISUALIZER_CANDIDATE] = '+build+'\n',1)
    .replace('user = fixture\n; keep comment\nenv[CMS_VISUALIZER_CANDIDATE] = 20261210012\n','user = fixture\n; keep comment\n',1))
ck(prepare(after,build)==after)
for invalid in ('[other]\nuser=x\n','[cms]\n[cms]\n'):
    reject(lambda invalid=invalid:prepare(invalid,build))
reject(lambda:prepare(before,'*'))
print(f'PUBLISHED_VISUALIZER_UPDATE=PASS checks={checks}')
