#!/usr/bin/env python3
"""Verify the actual candidate update plan against the exact earlier package."""
import hashlib
import io
import json
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile
import zipfile

ROOT = Path(__file__).resolve().parents[1]
tool = runpy.run_path(str(ROOT/'docs/tools/folder-package.py'))
pkg = tool['pkg']
records = pkg['manifest_records']((ROOT/pkg['MANIFEST']).read_bytes())
version, build = pkg['IDENTITY']['release_identity']((ROOT/'VERSION').read_bytes())
offer_path = 'downloads/candidate.20261209005.json'
previous = json.loads((ROOT/offer_path).read_bytes())
with zipfile.ZipFile(ROOT/'downloads'/previous['file']) as outer:
    old_meta = json.loads(outer.read('release.json'))
    old_payload = outer.read('release.zip')
base, target = old_meta['base'], old_meta['target']
assert tool['candidate_baseline'](ROOT, records, base, target, version, build, offer_path) == old_meta['files']
with tempfile.TemporaryDirectory(prefix='cms-candidate-plan-') as name:
    temp = Path(name).resolve()
    package = temp/'candidate.zip'
    tool['build'](package, True, offer_path)
    # The published candidate is the same exact package when testing this build.
    current = json.loads((ROOT/'downloads/candidate.json').read_bytes())
    if current['build'] == build:
        assert hashlib.sha256(package.read_bytes()).hexdigest() == current['sha256']
    with zipfile.ZipFile(package) as outer:
        assert set(pkg['archive_members'](outer)) == {'.htaccess','folder.php','index.php','release.json','release.zip','template.php'}
        assert outer.testzip() is None
        meta = json.loads(outer.read('release.json'))
        payload = outer.read('release.zip')
        assert hashlib.sha256(payload).hexdigest() == meta['zip']
        outer.extractall(temp/'installer')
    with zipfile.ZipFile(io.BytesIO(payload)) as archive:
        assert archive.testzip() is None
        assert pkg['IDENTITY']['release_identity'](archive.read('VERSION')) == (version, build)
        assert {n:hashlib.sha256(archive.read(n)).hexdigest() for n in archive.namelist()} == meta['files']
    assert all(sha in meta['prior'][p] for p,sha in old_meta['files'].items())
    site = temp/'site';site.mkdir()
    with zipfile.ZipFile(io.BytesIO(old_payload)) as archive:
        for member in pkg['archive_members'](archive):
            if not member.startswith('update/'):
                path = site/member;path.parent.mkdir(parents=True,exist_ok=True);path.write_bytes(archive.read(member))
    # Use the actual PHP folder_plan code (no ZipArchive/DB required here).
    plan_php = '''define("SPS_FOLDER_PACKAGE",hash_file("sha256",$argv[1]."/release.json"));require $argv[1]."/folder.php";
    try {echo json_encode(folder_plan($argv[2],folder_files(),[]),JSON_THROW_ON_ERROR);}catch(DomainException $e){fwrite(STDERR,$e->getMessage());exit(17);}'''
    command = ['php','-r',plan_php,str(temp/'installer'),str(site)]
    checked = subprocess.run(command,check=True,capture_output=True,text=True)
    plan = json.loads(checked.stdout)
    assert plan['VERSION']['new'] == meta['files']['VERSION']
    changed = site/'VERSION';original = changed.read_bytes();changed.write_bytes(original+b'changed')
    blocked = subprocess.run(command,capture_output=True,text=True)
    assert blocked.returncode == 17 and blocked.stderr == 'VERSION'
    changed.write_bytes(original)
    again = subprocess.run(command,check=True,capture_output=True,text=True)
    assert json.loads(again.stdout) == plan
    # No live update is run. Existing site baseline still takes precedence.
    print(f'FOLDER_CANDIDATE_PLAN=PASS previous={previous["build"]} target={build} changes={len(plan)} tampered_file=REFUSED')
