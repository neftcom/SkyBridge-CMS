#!/usr/bin/env python3
"""Exercise clean installation preparation, exact identity and corruption refusal."""
import hashlib
from pathlib import Path
import subprocess
import sys
import tempfile
import zipfile

ROOT=Path(__file__).resolve().parents[1]
TOOL=ROOT/'docs/tools/clean-site-candidate.py'
SHA=subprocess.check_output(['git','-C',str(ROOT),'rev-parse','HEAD'],text=True).strip()


def run(*args,ok=True):
    p=subprocess.run([sys.executable,'-B',str(TOOL),*map(str,args)],
                     cwd=ROOT,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=300)
    assert (p.returncode==0)==ok,(args,p.returncode,p.stdout,p.stderr)
    return p


def check(dest,ok=True):
    return run('--sha',SHA,'--check',dest,ok=ok)


def hashfile(path):
    with path.open('rb') as f:return hashlib.file_digest(f,'sha256').hexdigest()


with tempfile.TemporaryDirectory(prefix='cms-clean-test-') as name:
    work=Path(name).resolve()
    first,second,failed=work/'first',work/'second',work/'failed'
    run('--sha',SHA,'--output',first)
    run('--sha',SHA,'--output',second)
    assert hashfile(first/'install.zip')==hashfile(second/'install.zip')
    assert (first/'clean-install.json').read_bytes()==(second/'clean-install.json').read_bytes()
    check(first)
    with zipfile.ZipFile(first/'install.zip') as archive:
        members=set(archive.namelist())
        assert 'modules/veda/module.json' in members and 'templates/veda/template.json' in members
        assert 'data/private/core/site.sqlite3' not in members
        assert not any(n.startswith(('docs/','tests/','downloads/','vendor/cesiumjs/',
                                     'vendor/threejs/','vendor/echarts/','modules/veda/assets/','vendor/spatial-renderers/assets/'))
                       for n in members)
    run('--sha','0'*40,'--check',first,ok=False)
    original=(first/'clean-install.json').read_bytes()
    run('--sha',SHA,'--output',first,ok=False)
    assert (first/'clean-install.json').read_bytes()==original
    site=first/'site'
    target=site/'VERSION'
    old=target.read_bytes()
    target.write_bytes(old+b'\n')
    check(first,False)
    target.write_bytes(old)
    target.unlink()
    check(first,False)
    target.write_bytes(old)
    old_db=site/'data/private/core/site.sqlite3'
    old_db.parent.mkdir()
    old_db.write_bytes(b'old installation must never be imported')
    check(first,False)
    old_db.unlink()
    old_db.parent.rmdir()
    outside=work/'external'
    outside.write_bytes(b'private')
    link=site/'data/private/foreign'
    link.symlink_to(outside)
    check(first,False)
    link.unlink()
    assert outside.read_bytes()==b'private'
    receipt=first/'clean-install.json'
    receipt.write_bytes(original.replace(b'prepared-not-qualified',b'qualified'))
    check(first,False)
    receipt.write_bytes(original)
    archive=first/'install.zip'
    data=archive.read_bytes()
    archive.write_bytes(data+b'extra')
    check(first,False)
    archive.write_bytes(data)
    run('--sha',SHA,'--output',failed,'--provider-source',work/'absent',ok=False)
    assert not failed.exists()
    check(first)
    check(second)
subprocess.run(['bash','-n',str(ROOT/'docs/tools/replace-clean-site.sh')],check=True)
print('CLEAN_INSTALL_PREPARATION=PASS; independent deterministic archives, integrity and refusal scenarios')
