#!/usr/bin/env python3
"""Stage an exact-source unsigned folder candidate after native/browser qualification.

The caller supplies the qualified source commit. The script never signs,
pushes, changes the installed site or updates the trusted release channel.
"""
import argparse
import hashlib
import json
from pathlib import Path
import re
import runpy
import shutil
import subprocess
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[2]
pkg = runpy.run_path(str(ROOT / 'system/cli/package-site.py'))
folder = runpy.run_path(str(ROOT / 'docs/tools/folder-package.py'))
host = runpy.run_path(str(ROOT / 'docs/tools/candidate-host.py'))
MANIFEST = ROOT / pkg['MANIFEST']


def require(ok, label):
    if not ok:
        raise ValueError(label)


def git(*args):
    return subprocess.check_output(['git', '-C', str(ROOT), *args])


def compact(value):
    return json.dumps(value, ensure_ascii=False, separators=(',', ':')).encode('utf-8')


def build(expected, build_id, changes, artifact):
    require(re.fullmatch(r'[0-9a-f]{40}', expected) and git('rev-parse', 'HEAD').decode().strip() == expected,
            'Source checkout differs from qualified commit')
    require(not git('status', '--porcelain', '--untracked-files=all'), 'Expected clean qualified source')
    pkg['verify_tree'](ROOT, check_install=True)
    version, actual_build = pkg['IDENTITY']['release_identity']((ROOT / 'VERSION').read_bytes())
    require(str(actual_build) == build_id, 'Unexpected candidate build')
    downloads = ROOT / 'downloads'
    old_path = downloads / 'candidate.json'
    old_raw = old_path.read_bytes()
    old = host['offer_record'](json.loads(old_raw))
    require(pkg['IDENTITY']['build_key'](old['build']) < pkg['IDENTITY']['build_key'](actual_build),
            'Candidate must be newer than the existing reviewed baseline')
    require(0 < len(changes.encode('utf-8')) <= 8192, 'Invalid candidate description')
    name = f'SkyBridge-CMS-{version}.{actual_build}-folder.zip'
    require(not (downloads/name).exists(), 'Candidate filename already exists')
    checksum = f'SkyBridge-CMS-{actual_build}-folder.sha256'
    archive_offer = f'candidate.{actual_build}.json'
    previous_offer = f'candidate.{old["build"]}.json'
    artifact = artifact.resolve()
    require(not artifact.is_relative_to(ROOT) and not artifact.exists(), 'Choose a new private artifact directory outside checkout')
    signed = {n: (downloads/n).read_bytes() for n in ('channel.json','channel.json.sig','SHA256SUMS','release.pub','agent.pub')}
    with tempfile.TemporaryDirectory(prefix='cms-qualified-candidate-') as tmp:
        temp = Path(tmp)
        first = temp/name
        second = temp/'repeat.zip'
        folder['build'](first, include_candidate_baseline=True)
        folder['build'](second, include_candidate_baseline=True)
        raw = first.read_bytes()
        require(raw == second.read_bytes(), 'Folder build not reproducible')
        digest = hashlib.sha256(raw).hexdigest()
        offer = host['offer_record']({'build': actual_build,'version': version,'file': name,
            'bytes': len(raw),'sha256': digest,'changes': changes,'status': 'candidate','source_commit': expected})
        require(host['extract_folder'](first,digest,temp/'payload.zip',offer)==(version,actual_build),
                'Independent folder intake verification failed')
        with zipfile.ZipFile(first) as outer:
            meta = json.loads(outer.read('release.json'))
        require(meta['base']==meta['target']==69,'Intermediate candidate must retain schema 69')
        records = pkg['manifest_records'](MANIFEST.read_bytes())
        baseline = folder['candidate_baseline'](ROOT, records, 69,69,version,actual_build)
        require(all(h in meta['prior'].get(n,[]) for n,h in baseline.items()), 'Reviewed baseline omitted')
        artifact.mkdir(mode=0o700,parents=True)
        for dest, value in [(name,raw),(checksum,(digest+'  '+name+'\n').encode()),
                            ('candidate.json',compact(offer)+b'\n')]:
            (artifact/dest).write_bytes(value)
    previous = downloads/previous_offer
    if previous.exists():
        require(json.loads(previous.read_bytes())==json.loads(old_raw), 'Archived baseline offer differs')
    else:
        previous.write_bytes(old_raw)
    for n in (name,checksum,'candidate.json'):
        shutil.copyfile(artifact/n,downloads/n)
    (downloads/archive_offer).write_bytes((artifact/'candidate.json').read_bytes())
    readme = downloads/'README.md'
    guide = readme.read_text(encoding='utf-8')
    start = guide.index('## Development candidate\n')
    end = guide.index('\n## Central update catalogue',start)
    guide = guide[:start]+(
        f'## Development candidate\n\n[Build {actual_build}]({name}), [SHA-256]({checksum}) and '
        f'[candidate.json](candidate.json) are a qualified, unsigned folder-update candidate for schema 69, '
        f'built from exact source commit {expected}. The previous [build {old["build"]}]({old["file"]}) '
        f'and its [archived offer]({previous_offer}) remain available as the reviewed baseline. '
        'The signed channel is unchanged. Independent operator approval, exact baseline checks and '
        'restaging browser assets are required; this is not an authorized automatic update.\n'
    )+guide[end:]
    readme.write_text(guide,encoding='utf-8')
    paths = ['downloads/'+n for n in (name,checksum,'candidate.json',archive_offer,previous_offer,'README.md')]
    manifest = json.loads(MANIFEST.read_bytes())
    by_path = {r['path']:r for r in manifest['files']}
    for path in paths:
        raw = (ROOT/path).read_bytes()
        by_path[path] = {'path':path,'bytes':len(raw),
            'git_blob_sha1':hashlib.sha1(f'blob {len(raw)}\0'.encode('ascii')+raw).hexdigest()}
    manifest['files'] = [by_path[p] for p in sorted(by_path)]
    manifest['inventory_sha256'] = hashlib.sha256(compact(manifest['files'])).hexdigest()
    manifest['local_candidate'] = (f'Qualified unsigned folder candidate {actual_build}; source {expected}; '
        'schema 69, reproducible exact reviewed baseline and independent intake verification. Signed channel unchanged.')
    MANIFEST.write_bytes(json.dumps(manifest,ensure_ascii=False,indent=2).encode()+b'\n')
    require(all((downloads/n).read_bytes()==v for n,v in signed.items()), 'Signed publication changed')
    pkg['verify_tree'](ROOT,check_install=True)
    subprocess.run(['git','-C',str(ROOT),'add','--',*paths,pkg['MANIFEST']],check=True)
    allowed=set(paths)|{pkg['MANIFEST']}
    changed=set(git('diff','--cached','--name-only').decode().splitlines())
    require(changed and changed<=allowed and not git('diff','--name-only'),'Unexpected staged publication paths')
    print(f'QUALIFIED_UNSIGNED_CANDIDATE={name} SHA256={digest} BYTES={offer["bytes"]} SOURCE={expected}')


if __name__ == '__main__':
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument('--expected-source',required=True)
    p.add_argument('--build',required=True)
    p.add_argument('--changes',required=True)
    p.add_argument('--artifact',type=Path,required=True)
    a=p.parse_args()
    build(a.expected_source,a.build,a.changes,a.artifact)
