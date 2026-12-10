#!/usr/bin/env python3
"""Verify the actual candidate update plan against its exact earlier package.

Published candidate bytes are reproduced in their immutable qualified source,
not by bringing retired archives back into current downloads.
"""
import hashlib
import io
import json
from pathlib import Path
import re
import runpy
import subprocess
import tarfile
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
tool = runpy.run_path(str(ROOT/'docs/tools/folder-package.py'))
pkg = tool['pkg']
version, build = pkg['IDENTITY']['release_identity']((ROOT/'VERSION').read_bytes())
current = json.loads((ROOT/'downloads/candidate.json').read_bytes())
with tempfile.TemporaryDirectory(prefix='cms-candidate-plan-') as name:
    temp = Path(name).resolve()
    source = ROOT
    if current['build'] == build:
        revision = current['source_commit']
        assert re.fullmatch(r'[0-9a-f]{40}', revision)
        assert subprocess.check_output(['git','-C',str(ROOT),'rev-parse','--verify',revision+'^{commit}'],
                                       text=True).strip() == revision
        source = temp/'qualified-source'
        source.mkdir()
        tar = temp/'source.tar'
        with tar.open('xb') as stream:
            subprocess.run(['git','-C',str(ROOT),'archive','--format=tar',revision],stdout=stream,check=True)
        with tarfile.open(tar) as archive:
            archive.extractall(source,filter='data')
        tool = runpy.run_path(str(source/'docs/tools/folder-package.py'))
        pkg = tool['pkg']
    records = pkg['manifest_records']((source/pkg['MANIFEST']).read_bytes())
    pkg['verify_tree'](source,check_install=True)
    assert pkg['IDENTITY']['release_identity']((source/'VERSION').read_bytes()) == (version,build)
    previous = json.loads((source/'downloads/candidate.json').read_bytes())
    with zipfile.ZipFile(source/'downloads'/previous['file']) as outer:
        old_meta = json.loads(outer.read('release.json'))
        old_payload = outer.read('release.zip')
    base,target = old_meta['base'],old_meta['target']
    assert tool['candidate_baseline'](source,records,base,target,version,build) == old_meta['files']
    package = temp/'candidate.zip'
    tool['build'](package,True)
    if current['build'] == build:
        assert hashlib.sha256(package.read_bytes()).hexdigest() == current['sha256']
        published = ROOT/'downloads'/current['file']
        assert published.read_bytes() == package.read_bytes()
    with zipfile.ZipFile(package) as outer:
        assert set(pkg['archive_members'](outer)) == {'.htaccess','folder.php','index.php','release.json','release.zip','template.php'}
        assert outer.testzip() is None
        meta = json.loads(outer.read('release.json'))
        payload = outer.read('release.zip')
        assert hashlib.sha256(payload).hexdigest() == meta['zip']
        outer.extractall(temp/'installer')
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        assert archive.testzip() is None
        assert pkg['IDENTITY']['release_identity'](archive.read('VERSION')) == (version,build)
        assert {n:hashlib.sha256(archive.read(n)).hexdigest() for n in archive.namelist()} == meta['files']
    assert all(sha in meta['prior'][p] for p,sha in old_meta['files'].items())
    site = temp/'site'
    site.mkdir()
    with zipfile.ZipFile(io.BytesIO(old_payload)) as archive:
        for member in pkg['archive_members'](archive):
            if not member.startswith('update/'):
                path = site/member
                path.parent.mkdir(parents=True,exist_ok=True)
                path.write_bytes(archive.read(member))
    plan_php = '''define("SPS_FOLDER_PACKAGE",hash_file("sha256",$argv[1]."/release.json"));require $argv[1]."/folder.php";
    try {echo json_encode(folder_plan($argv[2],folder_files(),[]),JSON_THROW_ON_ERROR);}catch(DomainException $e){fwrite(STDERR,$e->getMessage());exit(17);}'''
    command = ['php','-r',plan_php,str(temp/'installer'),str(site)]
    checked = subprocess.run(command,check=True,capture_output=True,text=True)
    plan = json.loads(checked.stdout)
    assert plan['VERSION']['new'] == meta['files']['VERSION']
    changed = site/'VERSION'
    original = changed.read_bytes()
    changed.write_bytes(original+b'changed')
    blocked = subprocess.run(command,capture_output=True,text=True)
    assert blocked.returncode == 17 and blocked.stderr == 'VERSION'
    changed.write_bytes(original)
    again = subprocess.run(command,check=True,capture_output=True,text=True)
    assert json.loads(again.stdout) == plan
    print(f'FOLDER_CANDIDATE_PLAN=PASS previous={previous["build"]} target={build} changes={len(plan)} tampered_file=REFUSED')
