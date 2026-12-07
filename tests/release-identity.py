#!/usr/bin/env python3
"""The PHP runtime and Python tooling must agree on the two-line identity."""
import json
from pathlib import Path
import runpy
import subprocess
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[1]
C = runpy.run_path(str(ROOT/'system/cli/update-agent-contract.py'))
php = sys.argv[1] if len(sys.argv)>1 else 'php'
parser = ROOT/'system/core/release-identity.php'
n = 0


def ck(ok, label):
    global n
    assert ok, label
    n += 1


def rejected(fn):
    try:
        fn()
    except ValueError:
        ck(True, 'rejected')
    else:
        raise AssertionError('Invalid identity accepted')


def phpcall(raw):
    result = subprocess.run([php,'-r',
        'require $argv[1];try {echo json_encode(cms_release_identity_parse(stream_get_contents(STDIN)),JSON_THROW_ON_ERROR);}catch(RuntimeException $e){exit(42);}',
        str(parser)],input=raw,capture_output=True)
    if result.returncode==42:
        return None
    if result.returncode!=0:
        raise RuntimeError(result.stderr.decode(errors='replace'))
    value=json.loads(result.stdout)
    return value['version'],value['build']


valid = [(b'0.2a.3-dev\n2026120706\n',('0.2a.3-dev',2026120706)),
         (b'1.2b.3\r\n2028022901\r\n',('1.2b.3',2028022901)),
         (b'2.0.0\n2026120799',('2.0.0',2026120799)),
         (b'0.2a.3-dev\n20261207105\n',('0.2a.3-dev',20261207105)),
         (b'0.2a.3-dev\n20261208001\n',('0.2a.3-dev',20261208001))]
for raw, expected in valid:
    ck(C['release_identity'](raw)==expected,'Python exact fields')
    ck(phpcall(raw)==expected,'PHP exact fields')
for raw in [b'',b'0.2a.3-dev\n',b'2026120706\n0.2a.3-dev\n',
            b'0.2a.3-dev 2026120706\n',b'0.2a.3-dev\n2026120706\n\n',
            b'0.2a.3-dev\n2026120706\n2026120707\n',b'\xef\xbb\xbf0.2a.3-dev\n2026120706\n',
            b'0.2a.3-dev\n2026023001\n',b'0.2a.3-dev\n2026022901\n',b'0.2a.3-dev\n2026120700\n',
            b'0.2a.3-dev\n20261207000\n',b'0.2a.3-dev\n202612071000\n',b'0.2a.3-dev\n2026130101\n',b'0.2a.3-dev\n0000010101\n',
            b'0.2a.3-dev\n2026120706 \n',b'0.2a.3-dev\n+2026120706\n',b'0.2a.3-dev\r2026120706\n',
            b'../version\n2026120706\n',b'0.2a.3-dev\n20261207xx\n',b'0.2a.3-dev\n2026120706\x00',
            b'1'*257+b'.2.3\n2026120706\n']:
    rejected(lambda:C['release_identity'](raw))
    ck(phpcall(raw) is None,'PHP rejects malformed identity')
ck(C['archived_release_identity'](b'0.1b.24-dev\n',b'2026120310\n')==('0.1b.24-dev',2026120310),'explicit historic archive')
ck(C['archived_release_identity'](valid[0][0])==valid[0][1],'unified historic archive')
rejected(lambda:C['archived_release_identity'](valid[0][0],b'2026120705\n'))
rejected(lambda:C['archived_release_identity'](b'0.1b.24-dev\n'))
with tempfile.TemporaryDirectory() as work:
    root=Path(work)
    code='require $argv[1];try {echo json_encode(cms_release_identity($argv[2]),JSON_THROW_ON_ERROR);}catch(RuntimeException $e){exit(42);}'
    def load():
        return subprocess.run([php,'-r',code,str(parser),str(root)],capture_output=True)
    ck(load().returncode==42,'missing root identity')
    (root/'system').mkdir()
    (root/'system/build-id.txt').write_text('2026120705\n')
    (root/'VERSION').write_bytes(b'0.2a.3-dev\n')
    ck(load().returncode==42,'no current fallback to split metadata')
    (root/'VERSION').write_bytes(valid[0][0])
    result=load()
    ck(result.returncode==0 and json.loads(result.stdout)=={'version':valid[0][1][0],'build':valid[0][1][1]},'read corresponding lines only')
    (root/'VERSION').rename(root/'other')
    (root/'VERSION').symlink_to(root/'other')
    ck(load().returncode==42,'linked identity rejected')
raw=(ROOT/'VERSION').read_bytes()
ck(C['release_identity'](raw)==phpcall(raw),'installed candidate identity agreement')
ck(not (ROOT/'system/build-id.txt').exists() and not (ROOT/'system/build-id.txt').is_symlink(),'retired file absent')
print(f'PASS: {n} PHP/Python two-line identity, calendar, historical and file-boundary checks.')
