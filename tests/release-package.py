"""Verify ZIP and tree inventory checks without any production files."""
import hashlib
import importlib.util
import json
from pathlib import Path
import sys
import subprocess
import tempfile
import zipfile

sys.dont_write_bytecode = True
root = Path(__file__).resolve().parents[1]
spec = importlib.util.spec_from_file_location('package', root / 'system/cli/package-site.py')
pkg = importlib.util.module_from_spec(spec)
spec.loader.exec_module(pkg)
checks = 0


def check(ok):
    global checks
    assert ok
    checks += 1


def reject(fn):
    try:
        fn()
    except (ValueError, zipfile.BadZipFile):
        check(True)
    else:
        raise AssertionError('Unsafe package accepted')


with tempfile.TemporaryDirectory() as tmp:
    base = Path(tmp)
    tree = base / 'site'
    tree.mkdir()
    payload = {p: p.encode() for p in pkg.REQUIRED} | {'data/media/report.pdf': b'fixture'}
    payload.update({'docs/readme.md': b'notes', 'tests/check.php': b'check', '.gitignore': b'/cache',
                    'data/temp/.gitkeep': b'', 'data/private/.gitkeep': b''})
    records = [{'path': p, 'bytes': len(b), 'git_blob_sha1': hashlib.sha1(f'blob {len(b)}\0'.encode()+b).hexdigest()}
               for p, b in sorted(payload.items())]
    raw = json.dumps({'schema':'sps.release.manifest','version':1,'files':records}).encode()
    payload[pkg.MANIFEST] = raw
    for name, body in payload.items():
        path = tree / name
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_bytes(body)
    expected = (len(payload), sum(map(len,payload.values())))
    check(pkg.verify_tree(tree) == expected)
    (tree/'.git').mkdir()
    check(pkg.verify_tree(tree) == expected)
    extra = tree/'unexpected.txt'; extra.write_text('extra')
    reject(lambda: pkg.verify_tree(tree)); extra.unlink()
    report = tree/'data/media/report.pdf'; report.unlink()
    reject(lambda: pkg.verify_tree(tree)); report.write_bytes(b'changed')
    reject(lambda: pkg.verify_tree(tree)); report.unlink()
    report.symlink_to(tree/'index.php')
    reject(lambda: pkg.verify_tree(tree)); report.unlink(); report.write_bytes(b'fixture')
    symlink_dir = tree/'other'; symlink_dir.symlink_to(tree/'data',target_is_directory=True)
    reject(lambda: pkg.verify_tree(tree)); symlink_dir.unlink()
    archive = base/'source.zip'
    def make_zip(overrides=None, extra=None):
        with zipfile.ZipFile(archive,'w') as z:
            for name, body in (payload | (overrides or {})).items():
                z.writestr('site/'+name,body)
            for name, body in (extra or {}).items():
                z.writestr(name,body)
    make_zip(); check(pkg.verify(archive)==expected)
    flat = base/'flat.zip'
    with zipfile.ZipFile(flat,'w') as z:
        check(pkg.verify(archive,z)==expected)
    check(pkg.verify(flat)==expected)
    install = base/'install.zip'
    source_records = pkg.manifest_records(raw)
    wanted = {p: b for p, b in payload.items() if p.split('/',1)[0] not in ('docs','tests') and p != '.gitignore'}
    with zipfile.ZipFile(install,'w') as z:
        checked, _ = pkg.verified_zip(archive,z,install=True)
    check(checked==source_records)
    check(pkg.verify_install(install,checked)==(len(wanted),sum(map(len,wanted.values()))))
    with zipfile.ZipFile(install) as z:
        check(set(z.namelist())==set(wanted))
        check(all(z.read(p)==b for p,b in wanted.items()))
    # Output is flat and cannot be mistaken for a full development archive.
    reject(lambda:pkg.verify(install))
    with zipfile.ZipFile(install,'a') as z:
        z.writestr('docs/unexpected.md','extra')
    reject(lambda:pkg.verify_install(install,source_records))
    with zipfile.ZipFile(install,'w') as z:
        for p,b in wanted.items():
            z.writestr(p,b'broken!' if p=='data/media/report.pdf' else b)
    reject(lambda:pkg.verify_install(install,source_records))
    install.unlink()
    command = [sys.executable,str(root/'system/cli/package-site.py'),str(archive),'--install','--output',str(install)]
    make_zip({'tests/check.php':b'wrong'})
    failed = subprocess.run(command,capture_output=True)
    check(failed.returncode!=0 and not install.exists() and not list(base.glob('.sps-*.zip')))
    make_zip(); check(subprocess.run(command,capture_output=True).returncode==0)
    check(pkg.verify_install(install,source_records)==(len(wanted),sum(map(len,wanted.values()))))
    before = install.read_bytes()
    check(subprocess.run(command,capture_output=True).returncode!=0 and install.read_bytes()==before)
    check(subprocess.run(command[:-2],capture_output=True).returncode!=0)
    make_zip({'data/media/report.pdf': b'changed'});reject(lambda:pkg.verify(archive))
    make_zip(extra={'../escape.txt':b'x'});reject(lambda:pkg.verify(archive))
    make_zip(extra={'site/unexpected.txt':b'x'});reject(lambda:pkg.verify(archive))
    make_zip(extra={'site/index.php/':b''});reject(lambda:pkg.verify(archive))
    make_zip(extra={'foreign/':b''});reject(lambda:pkg.verify(archive))
    bad = json.loads(raw);bad['files'].append(records[0]);reject(lambda:pkg.manifest_records(json.dumps(bad).encode()))
    bad = json.loads(raw);bad['files'].append({'path':'index.php/child','bytes':0,'git_blob_sha1':'0'*40});reject(lambda:pkg.manifest_records(json.dumps(bad).encode()))
    bad = json.loads(raw);bad['files'][0]['bytes']=True;reject(lambda:pkg.manifest_records(json.dumps(bad).encode()))
    check(not (base/'escape.txt').exists())
    # Oversized intermediate runtime installs are explicit, not release output.
    import random
    payload['modules/oversize.php'] = random.Random(19).randbytes(pkg.INSTALL_LIMIT+1)
    records = [{'path':p, 'bytes':len(b), 'git_blob_sha1':hashlib.sha1(f'blob {len(b)}\0'.encode()+b).hexdigest()}
               for p,b in sorted(payload.items()) if p != pkg.MANIFEST]
    payload[pkg.MANIFEST] = json.dumps({'schema':'sps.release.manifest','version':1,'files':records}).encode()
    make_zip()
    oversized = pkg.manifest_records(payload[pkg.MANIFEST])
    install.unlink()
    failed = subprocess.run(command,capture_output=True)
    check(failed.returncode!=0 and not install.exists() and not list(base.glob('.sps-*.zip')))
    development = subprocess.run(command+['--development'],capture_output=True)
    check(development.returncode==0 and b'NOT A RELEASE' in development.stdout)
    count,size = pkg.verify_install(install,oversized,enforce_budget=False)
    check(count>0 and size>pkg.INSTALL_LIMIT and install.stat().st_size>pkg.INSTALL_LIMIT)
    reject(lambda:pkg.verify_install(install,oversized))
    install.unlink()
    make_zip({'tests/check.php':b'wrong'})
    failed = subprocess.run(command+['--development'],capture_output=True)
    check(failed.returncode!=0 and not install.exists() and not list(base.glob('.sps-*.zip')))
    check(subprocess.run([sys.executable,str(root/'system/cli/package-site.py'),str(archive),'--development'],capture_output=True).returncode!=0)
print(f'PASS: {checks} release ZIP/tree integrity and unsafe-member checks.')
